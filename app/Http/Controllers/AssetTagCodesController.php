<?php

namespace App\Http\Controllers;

use App\Models\AssetTagSite;
use App\Models\AssetTagState;
use App\Models\Location;
use App\Services\AssetTagCodes;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Settings > Asset Tags > States and locations: the XX and LL codes offered
 * by the tag builder.
 */
class AssetTagCodesController extends Controller
{
    public function index(): View
    {
        return view('settings.asset_tag_codes', [
            'states' => AssetTagState::withCount('sites')->orderBy('name')->get(),
            'sites' => AssetTagSite::with(['state', 'location'])->get()->sortBy(fn (AssetTagSite $site) => $site->prefix())->values(),
            'usage' => AssetTagCodes::usage(),
            'locations' => Location::orderBy('name')->pluck('name')->unique()->values(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $states = $this->rows($request, 'states');
        $sites = $this->rows($request, 'sites');
        $request->merge(['states' => $states, 'sites' => $sites]);

        $request->validate([
            'states' => ['array'],
            'states.*.code' => ['exclude_if:states.*.remove,true', 'required', 'regex:'.AssetTagCodes::STATE_PATTERN],
            'states.*.name' => ['exclude_if:states.*.remove,true', 'required', 'string', 'max:60'],
            'sites' => ['array'],
            'sites.*.state' => ['exclude_if:sites.*.remove,true', 'required', 'string'],
            'sites.*.code' => ['exclude_if:sites.*.remove,true', 'required', 'max:100', 'regex:'.AssetTagCodes::SITE_PATTERN],
            'sites.*.name' => ['exclude_if:sites.*.remove,true', 'required', 'string', 'max:255'],
        ], [
            'states.*.code.regex' => trans('asset-tag-codes.state_code_rule'),
            'sites.*.code.regex' => trans('asset-tag-codes.site_code_rule'),
            'sites.*.state.required' => trans('asset-tag-codes.choose_state'),
        ], [
            'states.*.code' => trans('asset-tag-codes.code'),
            'states.*.name' => trans('asset-tag-codes.state_name'),
            'sites.*.code' => trans('asset-tag-codes.code'),
            'sites.*.name' => trans('asset-tag-codes.site_name'),
        ]);

        $this->rejectRepeated('states', $states, fn (array $row) => $row['code']);
        $this->rejectRepeated('sites', $sites, fn (array $row) => $row['state'].'-'.$row['code']);

        $changed = AssetTagCodes::save($states, $sites, $request->user());

        return redirect()->route('settings.asset_tag_codes.index')
            ->with('success', trans_choice('asset-tag-codes.saved', $changed, ['count' => $changed]));
    }

    /**
     * @return list<array{id: ?int, state: string, code: string, name: string, active: bool, remove: bool}>
     */
    private function rows(Request $request, string $list): array
    {
        return collect((array) $request->input($list, []))
            ->filter(fn ($row) => is_array($row))
            ->map(fn (array $row) => [
                'id' => ((int) ($row['id'] ?? 0)) ?: null,
                'state' => strtoupper(trim((string) ($row['state'] ?? ''))),
                'code' => strtoupper(trim((string) ($row['code'] ?? ''))),
                'name' => trim((string) ($row['name'] ?? '')),
                'active' => filter_var($row['active'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'remove' => filter_var($row['remove'] ?? false, FILTER_VALIDATE_BOOLEAN),
            ])
            // Rows added and left blank.
            ->reject(fn (array $row) => $row['id'] === null && $row['code'] === '' && $row['name'] === '')
            ->values()->all();
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function rejectRepeated(string $list, array $rows, callable $key): void
    {
        $seen = [];
        foreach ($rows as $index => $row) {
            if ($row['remove']) {
                continue;
            }
            $code = $key($row);
            if (isset($seen[$code])) {
                throw ValidationException::withMessages(["$list.$index.code" => trans('asset-tag-codes.repeated_code', ['code' => $code])]);
            }
            $seen[$code] = true;
        }
    }
}
