<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use App\Services\AssetTagCodes;
use App\Services\AssetTagMigration;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

/**
 * Settings > Asset Tags > Move to tags per location: choose, preview, run.
 */
class AssetTagMigrationController extends Controller
{
    public function index(): View
    {
        return view('settings.asset_tag_migration', [
            'groups' => AssetTagMigration::groups(),
            'sites' => AssetTagCodes::offered(),
            'labelBatches' => AssetTagMigration::labelBatches(),
        ]);
    }

    public function preview(Request $request): View|RedirectResponse
    {
        [$assignments, $numbering] = $this->choices($request);
        $plan = AssetTagMigration::plan($assignments, $numbering);

        if ($plan['changes'] === []) {
            return redirect()->route('settings.asset_tag_migration.index')->withInput()
                ->with('error', trans('asset-tag-migration.nothing_chosen'));
        }

        return view('settings.asset_tag_migration_preview', [
            'plan' => $plan,
            'assignments' => $assignments,
            'numbering' => $numbering,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        [$assignments, $numbering] = $this->choices($request);
        $request->validate(['fingerprint' => ['required', 'string']]);
        if (! $request->boolean('confirm_permanent')) {
            return redirect()->route('settings.asset_tag_migration.index')->withInput()
                ->with('error', trans('asset-tag-migration.confirm_required'));
        }
        set_time_limit(0);

        $exit = Artisan::call('snipeit:backup', ['--filename' => 'before-asset-tag-migration-'.date('Y-m-d-H-i-s'), '--local-only' => true]);
        if ($exit !== 0) {
            Log::error('Asset tag migration stopped: the backup failed. '.Artisan::output());

            return redirect()->route('settings.asset_tag_migration.index')->with('error', trans('asset-tag-migration.backup_failed'));
        }

        $changed = AssetTagMigration::run($assignments, $numbering, $request->input('fingerprint'), $request->user());
        if ($changed === null) {
            return redirect()->route('settings.asset_tag_migration.index')->withInput()
                ->with('error', trans('asset-tag-migration.changed_meanwhile'));
        }

        return redirect()->route('settings.asset_tag_migration.index')
            ->with('success', trans_choice('asset-tag-migration.done', $changed, ['count' => $changed]));
    }

    /** Settings > Asset Tags can show the suggestion again. */
    public function hideSuggestion(): RedirectResponse
    {
        $setting = Setting::getSettings();
        $setting->tag_migration_suggested = false;
        $setting->save();

        return redirect()->back()->with('success', trans('asset-tags.suggestion_hidden'));
    }

    /**
     * @return array{0: array<string, int>, 1: string}
     */
    private function choices(Request $request): array
    {
        $request->validate([
            'numbering' => ['required', Rule::in([AssetTagMigration::KEEP, AssetTagMigration::RESTART])],
            'groups' => ['array'],
            'groups.*.key' => ['required', 'string'],
            'groups.*.site' => ['nullable', 'integer'],
        ]);

        $assignments = [];
        foreach ($request->input('groups', []) as $group) {
            if (! empty($group['site'])) {
                $assignments[$group['key']] = (int) $group['site'];
            }
        }

        return [$assignments, $request->input('numbering')];
    }
}
