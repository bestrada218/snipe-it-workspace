<?php

namespace App\Services;

use App\Models\Location;
use App\Models\LocationGroupScope;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The XX (state) and LL (location) codes of XX-LL-PP-KKK tags. They are the
 * tag_code of the locations: the outermost location with a code is the state,
 * and the ones with a code inside it are its locations. They are set in the form
 * of each location.
 */
final class AssetTagCodes
{
    /** Two letters, as in a postal state code. */
    public const STATE_PATTERN = '/^[A-Z]{2}$/D';

    /** Any number of letters. Two are suggested, not required. */
    public const SITE_PATTERN = '/^[A-Z]+$/D';

    private static bool $saving = false;

    /**
     * @return Collection<int, Location>
     */
    public static function locations(): Collection
    {
        return Location::withoutGlobalScopes()->whereNull('deleted_at')->orderBy('name')
            ->get(['id', 'name', 'parent_id', 'company_id', 'currency', 'is_storage', 'tag_code', 'tag_code_active', 'deleted_at'])->keyBy('id');
    }

    /**
     * The state a location is in, or null when no location around it has a code.
     *
     * @param  Collection<int, Location>  $locations
     */
    private static function stateOf(Location $location, Collection $locations): ?Location
    {
        $state = null;
        $visited = [$location->id => true];
        $around = $locations->get($location->parent_id);
        while ($around !== null && ! isset($visited[$around->id])) {
            $visited[$around->id] = true;
            $state = $around->tag_code !== null ? $around : $state;
            $around = $locations->get($around->parent_id);
        }

        return $state;
    }

    /**
     * Locations that number their own tags, inactive ones included.
     *
     * @param  Collection<int, Location>|null  $locations
     * @return Collection<int, AssetTagSite>
     */
    public static function sites(?Collection $locations = null): Collection
    {
        $locations ??= self::locations();

        return $locations->filter(fn (Location $location) => $location->tag_code !== null)
            ->map(fn (Location $location) => ($state = self::stateOf($location, $locations)) ? new AssetTagSite($location, $state) : null)
            ->filter();
    }

    /**
     * XX or XX-LL of each location with a code.
     *
     * @return array<int, string>
     */
    public static function prefixes(): array
    {
        $locations = self::locations();

        return array_replace(
            $locations->whereNotNull('tag_code')->map(fn (Location $location) => $location->tag_code)->all(),
            self::sites($locations)->map(fn (AssetTagSite $site) => $site->prefix())->all(),
        );
    }

    /**
     * Sites the current person can create items for: active, in an active
     * state, and inside their location group when they have one.
     *
     * @return Collection<int, AssetTagSite>
     */
    public static function offered(): Collection
    {
        $allowed = LocationGroupScope::allowedIds(LocationGroupScope::currentUser());

        return self::sites()
            ->filter(fn (AssetTagSite $site) => $site->active && ($allowed === null || in_array($site->id, $allowed, true)))
            ->sortBy(fn (AssetTagSite $site) => $site->stateName.' '.$site->name(), SORT_NATURAL | SORT_FLAG_CASE)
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
            'state' => $site->stateCode,
            'state_name' => $site->stateName,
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
            ->groupBy(fn ($total, string $scope) => Str::beforeLast($scope, '-'), true)
            ->map(fn (Collection $totals) => (int) $totals->sum())->all();
    }

    /**
     * Saving hook of locations. Moving one to another state changes the start
     * of its tags, so when tags use it that is only done with saveLocation(),
     * which updates them. A restored location cannot bring back a code that is
     * taken.
     */
    public static function guardMove(Location $location): void
    {
        if (self::$saving || ! $location->exists || ! $location->isDirty(['parent_id', 'deleted_at'])) {
            return;
        }

        $locations = self::locations();
        $before = self::sites($locations)->map(fn (AssetTagSite $site) => $site->prefix());
        $moved = $location->replicate()->forceFill(['id' => $location->id]);
        $moved->tag_code = $locations->get($location->id)->tag_code ?? $location->getRawOriginal('tag_code');
        $locations = $locations->put($location->id, $moved);
        $after = self::sites($locations);

        // The same rule saveLocation() applies: a code outside a state is two letters.
        foreach ($locations->whereNotNull('tag_code') as $id => $coded) {
            if (($before->has($id) || $id === $location->id) && ! $after->has($id) && ! preg_match(self::STATE_PATTERN, $coded->tag_code)) {
                throw ValidationException::withMessages(['parent_id' => trans('asset-tag-codes.state_code_rule', ['name' => $coded->name])]);
            }
        }

        $usage = self::usage();
        foreach ($before as $id => $prefix) {
            if (($usage[$prefix] ?? 0) > 0 && $after->get($id)?->prefix() !== $prefix) {
                throw ValidationException::withMessages(['parent_id' => trans('asset-tag-codes.superuser_moves', [
                    'name' => $locations->get($id)->name, 'code' => $prefix, 'count' => $usage[$prefix],
                ])]);
            }
        }
        self::rejectRepeated($locations, 'parent_id');
    }

    /**
     * Saves a location whose code or place may have changed. The tags that
     * start with its old code are updated, in every module. A code in use
     * cannot be removed, only deactivated.
     *
     * @return int|null Number of tags that changed, or null when the location is not valid
     */
    public static function saveLocation(Location $location, ?User $actor): ?int
    {
        self::$saving = true;

        try {
            return DB::transaction(function () use ($location, $actor): ?int {
                Location::withoutGlobalScopes()->lockForUpdate()->pluck('id');
                $before = self::sites();
                if (! $location->save()) {
                    return null;
                }

                $locations = self::locations();
                $after = self::sites($locations);
                foreach ($locations->whereNotNull('tag_code') as $id => $coded) {
                    if (! $after->has($id) && ! preg_match(self::STATE_PATTERN, $coded->tag_code)) {
                        throw ValidationException::withMessages(['tag_code' => trans('asset-tag-codes.state_code_rule', ['name' => $coded->name])]);
                    }
                }
                self::rejectRepeated($locations, 'tag_code');

                $usage = self::usage();
                $renames = [];
                foreach ($before as $id => $site) {
                    $old = $site->prefix();
                    $new = $after->get($id)?->prefix();
                    if ($new === $old || ($usage[$old] ?? 0) === 0) {
                        continue;
                    }
                    if ($new === null) {
                        throw ValidationException::withMessages(['tag_code' => trans('asset-tag-codes.in_use', ['code' => $old, 'count' => $usage[$old]])]);
                    }
                    $renames[$old] = $new;
                }

                return $renames === [] ? 0 : self::renameInTags($renames, $actor);
            });
        } finally {
            self::$saving = false;
        }
    }

    /**
     * Tags that start with the code of this location or of the ones inside it.
     */
    public static function tagsUnder(Location $location): int
    {
        $prefix = self::prefixes()[$location->id] ?? null;

        return $prefix === null ? 0 : array_sum(array_filter(
            self::usage(),
            fn (string $used) => $used === $prefix || str_starts_with($used, $prefix.'-'),
            ARRAY_FILTER_USE_KEY,
        ));
    }

    /**
     * @param  Collection<int, Location>  $locations
     */
    private static function rejectRepeated(Collection $locations, string $field): void
    {
        $sites = self::sites($locations);
        $seen = [];
        foreach ($locations->whereNotNull('tag_code') as $id => $location) {
            $prefix = $sites->get($id)?->prefix() ?? $location->tag_code;
            if (isset($seen[$prefix])) {
                throw ValidationException::withMessages([$field => trans('asset-tag-codes.repeated_code', ['code' => $prefix, 'names' => $seen[$prefix].', '.$location->name])]);
            }
            $seen[$prefix] = $location->name;
        }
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
