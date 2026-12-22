<?php

namespace App\Services;

use App\Models\Accessory;
use App\Models\Asset;
use App\Models\AssetTagSite;
use App\Models\Component;
use App\Models\Consumable;
use App\Models\License;
use App\Models\Location;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Moves XX-KKK-PP[-TTT] tags to XX-LL-PP-KKK, for every module at once.
 *
 * Items are grouped by location and old prefix, and the administrator says
 * which location code each group takes. The plan is computed again when it is
 * run, and refused if it differs from the one that was approved. Deleted
 * records keep their old tag.
 */
final class AssetTagMigration
{
    /** CA-014-LP becomes CA-NC-LP-014. */
    public const KEEP = 'keep';

    /** CA-014-LP becomes CA-NC-LP-001, in the order of the old numbers. */
    public const RESTART = 'restart';

    /**
     * Items still using the old format.
     *
     * @return Collection<int, array{class: string, id: int, tag: string, parts: array<string, mixed>, location_id: ?int, name: ?string, os: ?string}>
     */
    private static function items(bool $lock = false): Collection
    {
        $items = collect();
        foreach (AssetTagSequence::MODULE_TABLES as $class => $table) {
            $location = match ($class) {
                // Fixed assets belong where they are installed; the rest,
                // to their default location.
                Asset::class => 'CASE WHEN assigned_type = ? AND assigned_to IS NOT NULL THEN assigned_to ELSE COALESCE(rtd_location_id, location_id) END',
                License::class => 'NULL',
                Accessory::class, Consumable::class, Component::class => 'location_id',
            };

            DB::table($table)->whereNull('deleted_at')->where('asset_tag', 'like', '__-___-__%')->orderBy('id')
                ->select(['id', 'asset_tag', 'name'])
                ->selectRaw($location.' AS tag_location_id', $class === Asset::class ? [Location::class] : [])
                ->when($class === Asset::class, fn ($query) => $query->addSelect('operating_system')
                    ->selectSub(DB::table('models')->select('name')->whereColumn('models.id', 'assets.model_id'), 'model_name'))
                ->when($lock, fn ($query) => $query->lockForUpdate())
                ->get()
                ->each(function (object $row) use ($items, $class): void {
                    $parts = AssetTagSequence::parse($row->asset_tag);
                    if ($parts !== null && $parts['scope'] === '') {
                        $items->push([
                            'class' => $class,
                            'id' => (int) $row->id,
                            'tag' => $row->asset_tag,
                            'parts' => $parts,
                            'location_id' => $row->tag_location_id === null ? null : (int) $row->tag_location_id,
                            'name' => $row->name ?: ($row->model_name ?? null),
                            'os' => $row->operating_system ?? null,
                        ]);
                    }
                });
        }

        return $items;
    }

    /**
     * The suggestion ends once new items use tags per location, or when an
     * administrator hides it. The migration page itself is always available.
     */
    public static function isSuggested(): bool
    {
        return ! AssetTagSequence::usesLocations() && (bool) Setting::getSettings()?->tag_migration_suggested;
    }

    /** How many items still have a tag in the previous format. */
    public static function pendingCount(): int
    {
        return self::items()->count();
    }

    /**
     * @param  array{location_id: ?int, parts: array<string, mixed>}  $item
     */
    private static function groupKey(array $item): string
    {
        return ($item['location_id'] ?? 0).':'.$item['parts']['prefix'];
    }

    /**
     * What has to be assigned to a location code, with a suggestion.
     *
     * @return list<array{key: string, location: ?string, prefix: string, count: int, example: string, suggested: ?int}>
     */
    public static function groups(): array
    {
        $sites = AssetTagCodes::offered();
        $locations = Location::withoutGlobalScopes()->get(['id', 'name', 'parent_id'])->keyBy('id');

        return self::items()->groupBy(fn (array $item) => self::groupKey($item))
            ->map(function (Collection $items, string $key) use ($sites, $locations): array {
                $first = $items->first();

                return [
                    'key' => $key,
                    'location' => $locations->get($first['location_id'])?->name,
                    'prefix' => $first['parts']['prefix'],
                    'count' => $items->count(),
                    'example' => $first['tag'],
                    'suggested' => self::suggest($first['location_id'], $first['parts']['prefix'], $sites, $locations)?->id,
                ];
            })
            ->sortBy(fn (array $group) => ($group['location'] ?? '~').$group['prefix'], SORT_NATURAL | SORT_FLAG_CASE)
            ->values()->all();
    }

    /**
     * The code of the item's location or of the closest parent that has one.
     *
     * @param  Collection<int, AssetTagSite>  $sites
     * @param  Collection<int, Location>  $locations
     */
    private static function suggest(?int $locationId, string $prefix, Collection $sites, Collection $locations): ?AssetTagSite
    {
        $visited = [];
        while ($locationId !== null && ! isset($visited[$locationId])) {
            $visited[$locationId] = true;
            $here = $sites->where('location_id', $locationId);
            if ($here->isNotEmpty()) {
                return $here->first(fn (AssetTagSite $site) => $site->state->code === $prefix) ?? $here->first();
            }
            $locationId = $locations->get($locationId)?->parent_id;
        }

        $inState = $sites->filter(fn (AssetTagSite $site) => $site->state->code === $prefix);

        return $inState->count() === 1 ? $inState->first() : null;
    }

    /**
     * @param  array<string, int|string|null>  $assignments  group key => site id; groups without one keep their tags
     * @return array{changes: list<array{class: class-string, id: int, old: string, new: string, name: ?string, note: string, values: array<string, mixed>}>, skipped: int, fingerprint: string}
     */
    public static function plan(array $assignments, string $numbering, bool $lock = false): array
    {
        $sites = AssetTagCodes::offered()->keyBy('id');
        $items = self::items($lock);
        $bySite = $items
            ->groupBy(fn (array $item) => (int) ($assignments[self::groupKey($item)] ?? 0))
            ->filter(fn (Collection $group, int $siteId) => $sites->has($siteId))
            ->sortKeys();

        $changes = [];
        // Each type has its own numbers at each location.
        $byNumbering = $bySite->flatMap(fn (Collection $group, int $siteId) => $group
            ->groupBy(fn (array $item) => $item['parts']['type'])->sortKeys()
            ->map(fn (Collection $items, string $type) => [$sites->get($siteId), $type, $items])->values());
        foreach ($byNumbering as [$site, $type, $group]) {
            $taken = DB::table('asset_tag_sequences')->where('scope', $site->scope($type))->pluck('sequence')
                ->mapWithKeys(fn ($sequence) => [(int) $sequence => true])->all();
            $highest = $taken === [] ? 0 : max(array_keys($taken));

            $group = $group->sortBy([fn (array $a, array $b) => [$a['parts']['sequence'], $a['class'], $a['id']] <=> [$b['parts']['sequence'], $b['class'], $b['id']]])->values();
            if ($numbering === self::KEEP) {
                $highest = max($highest, (int) $group->max(fn (array $item) => $item['parts']['sequence']));
            }

            foreach ($group as $item) {
                $sequence = $numbering === self::KEEP && ! isset($taken[$item['parts']['sequence']])
                    ? $item['parts']['sequence']
                    : ++$highest;
                $taken[$sequence] = true;

                $values = [];
                if ($item['class'] === Asset::class && $item['parts']['suffix'] !== null && blank($item['os'])) {
                    $values['operating_system'] = self::operatingSystem($item['parts']['suffix']);
                }

                $changes[] = [
                    'class' => $item['class'],
                    'id' => $item['id'],
                    'old' => $item['tag'],
                    'new' => AssetTagSequence::format([
                        'prefix' => $site->state->code,
                        'site' => $site->code,
                        'sequence' => $sequence,
                        'type' => $item['parts']['type'],
                        'suffix' => null,
                    ]),
                    'name' => $item['name'],
                    'note' => trans('asset-tag-migration.history_note'),
                    'values' => $values,
                ];
            }
        }

        return [
            'changes' => $changes,
            'skipped' => $items->count() - count($changes),
            'fingerprint' => hash('sha256', json_encode(array_map(fn (array $change) => [$change['class'], $change['id'], $change['old'], $change['new']], $changes))),
        ];
    }

    /**
     * Runs an approved plan and switches new items to per-location tags.
     *
     * @param  array<string, int|string|null>  $assignments
     * @return int|null Number of changed tags, or null when the inventory changed since the preview
     */
    public static function run(array $assignments, string $numbering, string $fingerprint, ?User $actor): ?int
    {
        return DB::transaction(function () use ($assignments, $numbering, $fingerprint, $actor): ?int {
            $plan = self::plan($assignments, $numbering, true);
            if (! hash_equals($plan['fingerprint'], $fingerprint)) {
                return null;
            }

            AssetTagSequence::retag($plan['changes'], $actor);

            $setting = Setting::getSettings();
            $setting->asset_tag_format = AssetTagSequence::FORMAT_LOCATION;
            $setting->save();

            return count($plan['changes']);
        });
    }

    public static function operatingSystem(string $suffix): string
    {
        return ['W11' => 'Windows 11', 'MAC' => 'macOS', 'LNX' => 'Linux'][$suffix] ?? $suffix;
    }

    /**
     * Assets whose printed label shows an old tag, per site, in batches the
     * label page can take.
     *
     * @return list<array{place: string, ids: list<int>}>
     */
    public static function labelBatches(): array
    {
        return Asset::whereIn('id', DB::table('asset_tag_aliases')->where('item_type', Asset::class)->select('item_id'))
            ->orderBy('asset_tag')->get(['id', 'asset_tag'])
            ->groupBy(fn (Asset $asset) => AssetTagSequence::parse($asset->asset_tag)['place'] ?? '')
            ->flatMap(fn (Collection $assets, string $place) => $assets->pluck('id')->chunk(300)
                ->map(fn (Collection $ids) => ['place' => $place, 'ids' => $ids->values()->all()]))
            ->values()->all();
    }
}
