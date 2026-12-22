<?php

namespace App\Http\Controllers\Assets;

use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Services\AssetCsvImport;
use App\Services\AssetTagCodes;
use App\Services\AssetTagTypes;
use Illuminate\Contracts\View\View;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Add assets from a CSV: download the template, upload it, check what will
 * happen and confirm.
 */
class AssetCsvController extends Controller
{
    private const FOLDER = 'private_uploads/asset-csv';

    public function create(): View
    {
        $this->authorize('create', Asset::class);

        return view('hardware.csv', ['sites' => AssetTagCodes::offered(), 'types' => AssetTagTypes::all()]);
    }

    public function template(): StreamedResponse
    {
        $this->authorize('create', Asset::class);

        return $this->csv(AssetCsvImport::template(), trans('asset-csv.template_name'));
    }

    public function upload(Request $request): RedirectResponse
    {
        $this->authorize('create', Asset::class);
        $request->validate(['file' => ['required', 'file', 'max:4096', 'extensions:csv,txt', 'mimetypes:text/plain,text/csv,application/csv,application/vnd.ms-excel']]);

        $content = (string) file_get_contents($request->file('file')->getRealPath());
        AssetCsvImport::parse($content);

        // Uploads nobody confirmed.
        foreach (Storage::files(self::FOLDER) as $old) {
            if (Storage::lastModified($old) < now()->subDay()->getTimestamp()) {
                Storage::delete($old);
            }
        }

        $token = (string) Str::uuid();
        Storage::put($this->path($request, $token), $content);

        return redirect()->route('hardware.csv.preview', $token);
    }

    public function preview(Request $request, string $token): View|RedirectResponse
    {
        $this->authorize('create', Asset::class);
        $content = $this->read($request, $token);
        if ($content === null) {
            return redirect()->route('hardware.csv.create')->with('error', trans('asset-csv.expired'));
        }

        $results = collect(AssetCsvImport::analyze(AssetCsvImport::parse($content)));

        return view('hardware.csv-preview', [
            'token' => $token,
            'results' => $results,
            'counts' => $results->countBy('result'),
            'creates' => $results->pluck('creates')->flatten()->unique()->values(),
        ]);
    }

    public function leftOut(Request $request, string $token): StreamedResponse
    {
        $this->authorize('create', Asset::class);
        $content = $this->read($request, $token);
        abort_if($content === null, 404);

        return $this->csv(AssetCsvImport::leftOut(AssetCsvImport::analyze(AssetCsvImport::parse($content))), trans('asset-csv.left_out_name'));
    }

    public function store(Request $request, string $token): RedirectResponse
    {
        $this->authorize('create', Asset::class);
        $content = $this->read($request, $token);
        if ($content === null) {
            return redirect()->route('hardware.csv.create')->with('error', trans('asset-csv.expired'));
        }
        set_time_limit(300);

        // One import at a time, so two files cannot race for the same rows.
        $lock = Cache::lock('asset-csv-import', 300);
        if (! $lock->get()) {
            return redirect()->route('hardware.csv.preview', $token)->with('error', trans('asset-csv.busy'));
        }

        // Taken first, so pressing the button twice cannot add the rows twice.
        Storage::delete($this->path($request, $token));
        try {
            $result = AssetCsvImport::run(AssetCsvImport::parse($content), $request->user());
        } catch (ValidationException $error) {
            Storage::put($this->path($request, $token), $content);

            return redirect()->route('hardware.csv.preview', $token)->with('error', collect($error->errors())->flatten()->first());
        } catch (QueryException $error) {
            // The database refused a row; the transaction undid everything.
            report($error);
            Storage::put($this->path($request, $token), $content);

            return redirect()->route('hardware.csv.preview', $token)->with('error', trans('asset-csv.undone'));
        } finally {
            $lock->release();
        }

        $response = redirect()->route('hardware.index')->with('forget_table_search', true)->with('success', trans_choice('asset-csv.added', $result['added'], ['count' => $result['added'], 'tags' => $result['tags']]));

        return $result['left_out'] === 0 ? $response : $response->with('warning', trans_choice('asset-csv.left_out', $result['left_out'], ['count' => $result['left_out']]));
    }

    /** Each upload belongs to the person who made it. */
    private function path(Request $request, string $token): string
    {
        abort_unless(Str::isUuid($token), 404);

        return self::FOLDER.'/'.$request->user()->id.'-'.$token.'.csv';
    }

    private function read(Request $request, string $token): ?string
    {
        $path = $this->path($request, $token);

        return Storage::exists($path) ? Storage::get($path) : null;
    }

    private function csv(string $content, string $name): StreamedResponse
    {
        return response()->streamDownload(fn () => print ($content), $name.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
