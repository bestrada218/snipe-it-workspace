<?php

namespace App\Http\Controllers\Assets;

use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Services\AssetTagCodes;
use App\Services\AssetTagSequence;
use App\Services\AssetTagSite;
use App\Services\AssetTagTypes;
use App\Services\FixedAssetBatch;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Add several fixed assets at a location now and complete them later.
 */
class FixedAssetBatchController extends Controller
{
    public function create(): View
    {
        $this->authorizeBatch();
        $allowed = FixedAssetBatch::sites()->pluck('id')->all();

        return view('hardware.batch', [
            'sites' => array_values(array_filter(AssetTagCodes::builderSites(), fn (array $site) => in_array($site['id'], $allowed, true))),
            'types' => AssetTagTypes::all(),
            'globalNext' => AssetTagSequence::usesLocations() ? null : AssetTagSequence::next(),
            'perLocation' => AssetTagSequence::usesLocations(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorizeBatch();

        $rows = collect((array) $request->input('rows', []))
            ->filter(fn ($row) => is_array($row) && (filled($row['quantity'] ?? null) || filled($row['type'] ?? null)))
            ->values()->all();
        $request->merge(['rows' => $rows]);
        $data = $request->validate([
            'form_id' => ['nullable', 'uuid'],
            'site_id' => ['required', 'integer'],
            'rows' => ['required', 'array', 'min:1'],
            'rows.*.quantity' => ['required', 'integer', 'min:1', 'max:'.FixedAssetBatch::MAX_ITEMS],
            'rows.*.type' => ['required', Rule::in(AssetTagTypes::codes())],
        ], [
            'rows.required' => trans('asset-batch.one_row'),
            'site_id.required' => trans('asset-batch.choose_site'),
        ], [
            'rows.*.quantity' => trans('asset-batch.quantity'),
            'rows.*.type' => trans('asset-batch.type'),
        ]);

        $site = FixedAssetBatch::sites()->first(fn (AssetTagSite $site) => $site->id === (int) $data['site_id'])
            ?? throw ValidationException::withMessages(['site_id' => trans('asset-batch.choose_site')]);
        if (array_sum(array_column($data['rows'], 'quantity')) > FixedAssetBatch::MAX_ITEMS) {
            throw ValidationException::withMessages(['rows' => trans('asset-batch.too_many', ['max' => FixedAssetBatch::MAX_ITEMS])]);
        }

        // Sending the same form again, after a lost connection for example,
        // does not add the items twice.
        $sent = 'asset-batch:'.$request->user()->id.':'.($data['form_id'] ?? Str::uuid());
        $list = redirect()->route('hardware.index', ['pending_details' => 1, 'locations' => [$site->location_id]])->with('forget_table_search', true);
        if (! Cache::add($sent, true, now()->addDay())) {
            return $list->with('warning', trans('asset-batch.already_added'));
        }

        try {
            $created = FixedAssetBatch::create($site, array_map(fn (array $row) => ['quantity' => (int) $row['quantity'], 'type' => $row['type']], $data['rows']), $request->user());
        } catch (Throwable $error) {
            Cache::forget($sent);
            throw $error;
        }

        return $list
            ->with('success', trans_choice('asset-batch.created', $created->count(), [
                'count' => $created->count(),
                'location' => $site->name(),
                'tags' => AssetTagSequence::summarize($created->pluck('asset_tag')),
            ]));
    }

    /** What a pending item needs with the model chosen in its form. */
    public function requiredDetails(Request $request, Asset $asset): JsonResponse
    {
        $this->authorize('update', $asset);

        return response()->json(FixedAssetBatch::requiredDetails($request->integer('model_id')));
    }

    private function authorizeBatch(): void
    {
        $this->authorize('create', Asset::class);
        $this->authorize('checkout', Asset::class);
    }
}
