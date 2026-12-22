<?php

namespace App\Services;

use App\Models\AssetTagSite;
use App\Models\AssetTagState;
use App\Models\Location;
use App\Models\LocationGroupScope;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The XX (state) and LL (location) codes of XX-LL-PP-KKK tags, managed in
 * Settings > Asset Tags > States and locations.
 */
final class AssetTagCodes
{
    /** Two letters, as in a postal state code. */
    public const STATE_PATTERN = '/^[A-Z]{2}$/D';

    /** Any number of letters. Two are suggested, not required. */
    public const SITE_PATTERN = '/^[A-Z]+$/D';

    /**
     * Sites the current person can create items for: active, in an active
     * state, and inside their location group when they have one.
     *
     * @return Collection<int, AssetTagSite>
     */
    public static function offered(): Collection
    {
        $allowed = LocationGroupScope::allowedIds(LocationGroupScope::currentUser());

        return AssetTagSite::with(['state', 'location'])
            ->where('active', true)
            ->whereHas('state', fn ($state) => $state->where('active', true))
            ->when($allowed !== null, fn ($sites) => $sites->whereIn('location_id', $allowed))
            ->get()
            ->filter(fn (AssetTagSite $site) => $site->location !== null && $site->location->deleted_at === null)
            ->sortBy(fn (AssetTagSite $site) => $site->state->name.' '.$site->name(), SORT_NATURAL | SORT_FLAG_CASE)
            ->values();
    }

    /**
     * The same sites as the tag builder needs them, with the next number of
     * each type. Types that are not listed start at 001.
     *
     * @return list<array{id: int, state: string, state_name: string, code: string, name: string, location_id: int, next: object}>
     */
    public static function builderSites(): array
    {
        $next = [];
        $highest = DB::table('asset_tag_sequences')->where('scope', '!=', '')
            ->groupBy('scope')->selectRaw('scope, MAX(sequence) AS highest')->pluck('highest', 'scope');
        foreach ($highest as $scope => $sequence) {
            $next[Str::beforeLast($scope, '-')][Str::afterLast($scope, '-')] = sprintf('%03d', $sequence + 1);
        }

        return self::offered()->map(fn (AssetTagSite $site) => [
            'id' => $site->id,
            'state' => $site->state->code,
            'state_name' => $site->state->name,
            'code' => $site->code,
            'name' => $site->name(),
            'location_id' => $site->location_id,
            'next' => (object) ($next[$site->prefix()] ?? []),
        ])->all();
    }

    /**
     * How many records (deleted ones included) hold a number of each XX-LL.
     *
     * @return array<string, int>
     */
    public static function usage(): array
    {
        return DB::table('asset_tag_sequences')->where('scope', '!=', '')
            ->groupBy('scope')->selectRaw('scope, COUNT(*) AS total')->pluck('total', 'scope')
            ->groupBy(fn ($total, string $scope) => Str::beforeLast($scope, '-'))
            ->map(fn (Collection $totals) => (int) $totals->sum())->all();
    }

    /**
     * Saves both lists. A changed code is applied to every tag that uses it.
     * Codes in use cannot be removed, only deactivated.
     *
     * @param  list<array{id: ?int, code: string, name: string, active: bool, remove: bool}>  $states
     * @param  list<array{id: ?int, state: string, code: string, name: string, active: bool, remove: bool}>  $sites  "state" is the code the state has in $states
     * @return int Number of tags that changed
     */
    public static function save(array $states, array $sites, ?User $actor): int
    {
        return DB::transaction(function () use ($states, $sites, $actor): int {
            $usage = self::usage();
            $savedStates = AssetTagState::lockForUpdate()->get()->keyBy('id');
            $savedSites = AssetTagSite::with('state')->lockForUpdate()->get()->keyBy('id');
            $prefixes = $savedSites->map(fn (AssetTagSite $site) => $site->prefix());

            foreach ($sites as $index => $row) {
                $site = $savedSites->get($row['id']);
                if ($row['remove'] && $site) {
                    $count = $usage[$prefixes[$site->id]] ?? 0;
                    if ($count > 0) {
                        throw ValidationException::withMessages(["sites.$index.remove" => trans('asset-tag-codes.in_use', ['code' => $prefixes[$site->id], 'count' => $count])]);
                    }
                    $site->delete();
                }
            }

            // Codes can trade places in one save, so they are parked first.
            foreach ($savedStates->only(array_filter(array_column($states, 'id'))) as $state) {
                DB::table('asset_tag_states')->where('id', $state->id)->update(['code' => sprintf('%02d', $state->id % 100)]);
            }
            foreach ($savedSites->only(array_filter(array_column($sites, 'id'))) as $site) {
                DB::table('asset_tag_sites')->where('id', $site->id)->update(['code' => '#'.$site->id]);
            }

            $stateIds = [];
            foreach ($states as $index => $row) {
                $state = $savedStates->get($row['id']);
                if ($row['remove']) {
                    if ($state && AssetTagSite::where('state_id', $state->id)->exists()) {
                        throw ValidationException::withMessages(["states.$index.remove" => trans('asset-tag-codes.state_has_sites', ['code' => $state->code])]);
                    }
                    $state?->delete();

                    continue;
                }

                $state ??= new AssetTagState;
                $state->fill(['name' => $row['name'], 'active' => $row['active']]);
                $state->code = $row['code'];
                $state->save();
                // Not dirty when unchanged, but the row was parked above.
                DB::table('asset_tag_states')->where('id', $state->id)->update(['code' => $row['code']]);
                $stateIds[$row['code']] = $state->id;
            }

            $renames = [];
            foreach ($sites as $index => $row) {
                if ($row['remove']) {
                    continue;
                }
                $stateId = $stateIds[$row['state']] ?? throw ValidationException::withMessages(["sites.$index.state" => trans('asset-tag-codes.choose_state')]);

                $site = $savedSites->get($row['id']) ?? new AssetTagSite;
                $site->fill([
                    'state_id' => $stateId,
                    'location_id' => self::locationFor($row['name'], $site, $index),
                    'active' => $row['active'],
                ]);
                $site->code = $row['code'];
                $site->save();
                DB::table('asset_tag_sites')->where('id', $site->id)->update(['code' => $row['code']]);

                $prefix = $row['state'].'-'.$row['code'];
                if (isset($prefixes[$site->id]) && $prefixes[$site->id] !== $prefix) {
                    $renames[$prefixes[$site->id]] = $prefix;
                }
            }

            return $renames === [] ? 0 : self::renameInTags($renames, $actor);
        });
    }

    /**
     * The name is the location's own name: an existing location is linked, a
     * new name on a saved row renames its location, and otherwise the
     * location is created.
     */
    private static function locationFor(string $name, AssetTagSite $site, int $index): int
    {
        $current = $site->exists ? Location::find($site->location_id) : null;
        if ($current && mb_strtolower($current->name) === mb_strtolower($name)) {
            return $current->id;
        }

        $match = Location::where('name', $name)->orderBy('id')->first();
        if ($match) {
            return $match->id;
        }

        $location = $current ?? new Location;
        $location->name = $name;
        if (! $location->save()) {
            throw ValidationException::withMessages(["sites.$index.name" => $location->getErrors()->all()]);
        }

        return $location->id;
    }

    /**
     * @param  array<string, string>  $renames  old XX-LL => new XX-LL
     */
    private static function renameInTags(array $renames, ?User $actor): int
    {
        $changes = [];
        foreach (AssetTagSequence::MODULE_TABLES as $class => $table) {
            $rows = DB::table($table)->where('asset_tag', 'like', '__-%-__-%')->lockForUpdate()->get(['id', 'asset_tag']);
            foreach ($rows as $row) {
                $parts = AssetTagSequence::parse($row->asset_tag);
                if ($parts === null || ! isset($renames[$parts['place']])) {
                    continue;
                }

                $new = $renames[$parts['place']];
                [$prefix, $code] = explode('-', $new);
                $changes[] = [
                    'class' => $class,
                    'id' => (int) $row->id,
                    'old' => $row->asset_tag,
                    'new' => AssetTagSequence::format(['prefix' => $prefix, 'site' => $code] + $parts),
                    'note' => trans('asset-tag-codes.history_note', ['old' => $parts['place'], 'new' => $new]),
                ];
            }
        }

        AssetTagSequence::retag($changes, $actor);

        return count($changes);
    }
}
