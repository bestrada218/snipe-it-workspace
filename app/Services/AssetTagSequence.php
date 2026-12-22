<?php

namespace App\Services;

use App\Models\Accessory;
use App\Models\Actionlog;
use App\Models\Asset;
use App\Models\AssetTagSite;
use App\Models\Component;
use App\Models\Consumable;
use App\Models\License;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The KKK part of an asset tag. There are two formats. An installation can move
 * from the first to the second, but not back; items may keep an old tag:
 *
 * - XX-KKK-PP[-TTT] ("global"): one numbering for the whole inventory.
 * - XX-LL-PP-KKK ("location"): one numbering per type at each location.
 *
 * Each number in use is reserved in asset_tag_sequences together with its
 * scope: '' for the global numbering, otherwise 'XX-LL-PP'. The unique index
 * on both rejects a second record with the same number, in any module.
 */
final class AssetTagSequence
{
    /**
     * @var array<class-string<Model>, string>
     */
    public const MODULE_TABLES = [
        Asset::class => 'assets',
        Accessory::class => 'accessories',
        Consumable::class => 'consumables',
        Component::class => 'components',
        License::class => 'licenses',
    ];

    /** Common TTT suffixes from the tag guide. */
    public const SUFFIXES = ['W11', 'MAC', 'LNX'];

    public const FORMAT_GLOBAL = 'global';

    public const FORMAT_LOCATION = 'location';

    private const GLOBAL_PATTERN = '/^([A-Z0-9]{2})-(\d{3})-([A-Z0-9]{2})(?:-([A-Z0-9]{3}))?$/D';

    /** LL is always letters, so it can never be read as a KKK number. */
    private const LOCATION_PATTERN = '/^([A-Z]{2})-([A-Z]+)-([A-Z0-9]{2})-(\d{3,4})$/D';

    /**
     * "place" is XX-LL, empty in the previous format.
     *
     * @return array{scope: string, place: string, prefix: string, site: ?string, sequence: int, type: string, suffix: ?string}|null
     */
    public static function parse(?string $tag): ?array
    {
        $tag = strtoupper(trim((string) $tag));

        if (preg_match(self::GLOBAL_PATTERN, $tag, $parts)) {
            return ['scope' => '', 'place' => '', 'prefix' => $parts[1], 'site' => null, 'sequence' => (int) $parts[2], 'type' => $parts[3], 'suffix' => $parts[4] ?? null];
        }

        if (preg_match(self::LOCATION_PATTERN, $tag, $parts)) {
            $place = $parts[1].'-'.$parts[2];

            return ['scope' => $place.'-'.$parts[3], 'place' => $place, 'prefix' => $parts[1], 'site' => $parts[2], 'sequence' => (int) $parts[4], 'type' => $parts[3], 'suffix' => null];
        }

        return null;
    }

    /**
     * @param  array{prefix: string, site: ?string, sequence: int, type: string, suffix: ?string, scope?: string}  $parts
     */
    public static function format(array $parts): string
    {
        $sequence = sprintf('%03d', $parts['sequence']);

        return $parts['site'] !== null
            ? implode('-', [$parts['prefix'], $parts['site'], $parts['type'], $sequence])
            : implode('-', array_filter([$parts['prefix'], $sequence, $parts['type'], $parts['suffix']], fn (?string $part) => $part !== null));
    }

    /**
     * A short text for several tags: consecutive ones become "first – last".
     *
     * @param  iterable<string>  $tags
     */
    public static function summarize(iterable $tags, int $limit = 8): string
    {
        $runs = [];
        foreach ($tags as $tag) {
            $last = array_key_last($runs);
            $previous = $last === null ? null : self::parse($runs[$last][1]);
            if ($previous !== null && self::withSequence($runs[$last][1], $previous['sequence'] + 1) === $tag) {
                $runs[$last][1] = $tag;
            } else {
                $runs[] = [$tag, $tag];
            }
        }
        $text = implode(', ', array_map(fn (array $run) => implode(' – ', array_unique($run)), array_slice($runs, 0, $limit)));

        return count($runs) > $limit ? $text.'…' : $text;
    }

    public static function extract(?string $tag): ?int
    {
        return self::parse($tag)['sequence'] ?? null;
    }

    public static function usesLocations(): bool
    {
        return Setting::getSettings()?->asset_tag_format === self::FORMAT_LOCATION;
    }

    /**
     * Whether the create forms can offer the tag builder: a free global
     * number, or at least one location with a code.
     */
    public static function builderAvailable(): bool
    {
        return self::usesLocations() ? AssetTagCodes::offered()->isNotEmpty() : self::next() !== null;
    }

    public static function next(string $scope = ''): ?string
    {
        // Deleted and archived records keep their number, so it is never reused.
        $highest = (int) DB::table('asset_tag_sequences')->where('scope', $scope)->max('sequence');

        return $highest < self::limit($scope) ? sprintf('%03d', $highest + 1) : null;
    }

    private static function limit(string $scope): int
    {
        return $scope === '' ? 999 : 9999;
    }

    /**
     * XX location prefixes already used in tags, for the tag builder.
     *
     * @return list<string>
     */
    public static function knownPrefixes(): array
    {
        $prefixes = collect();
        foreach (self::MODULE_TABLES as $table) {
            $prefixes = $prefixes->merge(DB::table($table)->where('asset_tag', 'like', '__-___-__%')
                ->selectRaw('DISTINCT UPPER(LEFT(asset_tag, 2)) AS prefix')->pluck('prefix'));
        }

        return $prefixes->filter(fn ($prefix) => preg_match('/^[A-Z0-9]{2}$/', (string) $prefix))->unique()->sort()->values()->all();
    }

    public static function hint(): string
    {
        $next = self::next();

        return $next === null
            ? trans('asset-tags.sequence_exhausted')
            : trans('asset-tags.next_sequence', ['sequence' => $next]);
    }

    /**
     * Saving hook: stop before writing when another record holds the number.
     */
    public static function assertAvailable(Model $model): void
    {
        $parts = self::parse($model->asset_tag);
        if ($parts === null) {
            return;
        }

        // Moving to per-location tags is permanent. Items that still have an
        // old tag can be saved, but no item can get one.
        if ($parts['scope'] === '' && $model->isDirty('asset_tag') && self::usesLocations()) {
            throw ValidationException::withMessages(['asset_tag' => trans('asset-tags.old_format_rejected')]);
        }

        // Tags from the builder: a known type (Settings > Asset Tags > Tag
        // types), with a suffix only on the types that allow one, and a
        // location that is still offered.
        if (self::assignsFreeNumber() && $model->isDirty('asset_tag')) {
            if (! in_array($parts['type'], AssetTagTypes::codes(), true)) {
                throw ValidationException::withMessages([
                    'asset_tag' => trans('asset-tag-types.unknown_code', ['code' => $parts['type']]),
                ]);
            }
            if ($parts['site'] !== null && ! AssetTagCodes::offered()->contains(fn (AssetTagSite $site) => $site->prefix() === $parts['place'])) {
                throw ValidationException::withMessages([
                    'asset_tag' => trans('asset-tag-codes.unknown_site', ['code' => $parts['place']]),
                ]);
            }
            if ($parts['suffix'] !== null && ! in_array($parts['type'], AssetTagTypes::suffixCodes(), true)) {
                throw ValidationException::withMessages([
                    'asset_tag' => trans('asset-tags.suffix_only_computers', ['codes' => implode(', ', AssetTagTypes::suffixCodes())]),
                ]);
            }
        }

        $holder = self::holder($parts['scope'], $parts['sequence']);
        if ($holder && ! self::isHeldBy($holder, $model)) {
            // A tag built with the tag builder only previews the next number;
            // if someone saved first, the new record takes the next free one.
            if (! $model->exists && self::takeNextFree($model)) {
                return;
            }
            self::taken($parts, $holder);
        }
    }

    private static function holder(string $scope, int $sequence): ?object
    {
        return DB::table('asset_tag_sequences')->where('scope', $scope)->where('sequence', $sequence)->first();
    }

    /**
     * Whether this request comes from a form whose tag was built with the tag
     * builder. Only then may a new record's number be changed on save; API
     * calls and imports keep their tag and get an error instead.
     */
    public static function assignsFreeNumber(): bool
    {
        return request()->boolean('asset_tag_from_builder');
    }

    /**
     * Gives a new builder-made tag the next free number, keeping XX, PP and
     * TTT. Returns false when that is not allowed or no number is left.
     */
    public static function takeNextFree(Model $model): bool
    {
        $previous = self::parse($model->asset_tag);
        $next = $previous === null ? null : self::next($previous['scope']);
        if ($previous === null || $next === null || ! self::assignsFreeNumber()) {
            return false;
        }

        $model->asset_tag = self::withSequence($model->asset_tag, (int) $next);
        session()->flash('warning', trans('asset-tags.sequence_reassigned', [
            'previous' => sprintf('%03d', $previous['sequence']),
            'tag' => $model->asset_tag,
        ]));

        return true;
    }

    /**
     * Numbers the rows of the create form one after another, starting with the
     * first tag. If any of those numbers was saved in the meantime, the whole
     * batch moves to the next free ones, so it is never split or rejected.
     *
     * @param  array<int, ?string>  $tags
     * @return array<int, ?string>
     */
    public static function numberBatch(array $tags): array
    {
        $first = (string) reset($tags);
        $parts = self::parse($first);
        if ($parts === null) {
            return $tags;
        }

        ['scope' => $scope, 'sequence' => $start] = $parts;
        $last = $start + count($tags) - 1;
        if (DB::table('asset_tag_sequences')->where('scope', $scope)->whereBetween('sequence', [$start, $last])->exists()) {
            $start = (int) (self::next($scope) ?? self::limit($scope) + 1);
            $last = $start + count($tags) - 1;
        }
        if ($last > self::limit($scope)) {
            throw ValidationException::withMessages(['asset_tags.1' => trans('asset-tags.sequence_exhausted')]);
        }

        foreach (array_keys($tags) as $position => $key) {
            $tags[$key] = self::withSequence($first, $start + $position);
        }

        return $tags;
    }

    public static function withSequence(string $tag, int $sequence): string
    {
        $parts = self::parse($tag);

        return $parts === null ? $tag : self::format(['sequence' => $sequence] + $parts);
    }

    /**
     * Saved hook: record (or move) this record's reservation.
     */
    public static function reserve(Model $model): void
    {
        $parts = self::parse($model->asset_tag);
        $key = ['item_type' => $model::class, 'item_id' => $model->getKey()];

        if ($parts === null) {
            DB::table('asset_tag_sequences')->where($key)->delete();

            return;
        }

        try {
            DB::table('asset_tag_sequences')->updateOrInsert($key, ['scope' => $parts['scope'], 'sequence' => $parts['sequence'], 'updated_at' => now(), 'created_at' => now()]);
        } catch (UniqueConstraintViolationException) {
            // Someone else claimed the number between the check and the write.
            self::taken($parts, self::holder($parts['scope'], $parts['sequence']));
        }
    }

    /**
     * Changes many tags at once (a renamed code, or the move to per-location
     * tags) without loading the models. Every change keeps the old tag as an
     * alias and is written to the item's history. Works when tags swap
     * numbers or codes among themselves, and stops if another item already has
     * one of the new tags. Call it inside a transaction.
     *
     * @param  list<array{class: class-string<Model>, id: int, old: string, new: string, note: string, values?: array<string, mixed>}>  $changes
     */
    public static function retag(array $changes, ?User $actor): void
    {
        $now = now();

        foreach (array_chunk($changes, 500) as $chunk) {
            foreach (collect($chunk)->groupBy('class') as $class => $rows) {
                DB::table('asset_tag_sequences')->where('item_type', $class)->whereIn('item_id', $rows->pluck('id'))->delete();
            }
        }

        foreach (array_chunk($changes, 500) as $chunk) {
            $sequences = [];
            $aliases = [];
            foreach ($chunk as $change) {
                DB::table(self::MODULE_TABLES[$change['class']])->where('id', $change['id'])
                    ->update(['asset_tag' => $change['new'], 'updated_at' => $now] + ($change['values'] ?? []));

                $parts = self::parse($change['new']);
                if ($parts !== null && $parts['scope'] !== '' && $holder = self::holder($parts['scope'], $parts['sequence'])) {
                    self::taken($parts, $holder);
                }
                if ($parts !== null) {
                    $sequences[] = ['scope' => $parts['scope'], 'sequence' => $parts['sequence'], 'item_type' => $change['class'], 'item_id' => $change['id'], 'created_at' => $now, 'updated_at' => $now];
                }
                $aliases[] = ['item_type' => $change['class'], 'item_id' => $change['id'], 'tag' => $change['old'], 'created_at' => $now];

                $log = new Actionlog;
                $log->item_type = $change['class'];
                $log->item_id = $change['id'];
                $log->created_by = $actor?->id;
                $log->action_date = $now;
                $log->note = $change['note'];
                $log->log_meta = json_encode(['asset_tag' => ['old' => $change['old'], 'new' => $change['new']]]);
                $log->logaction('update');
            }

            // Repeated numbers from old data were never reserved twice.
            DB::table('asset_tag_sequences')->insertOrIgnore($sequences);
            DB::table('asset_tag_aliases')->insert($aliases);
        }
    }

    /**
     * Numbers used by more than one record, read from the module tables
     * themselves (deleted records included). Keyed by '017' or 'XX-LL-PP-017'.
     *
     * @return Collection<string, Collection<int, array{type: string, id: int, tag: string, deleted: bool}>>
     */
    public static function duplicates(): Collection
    {
        $all = collect();
        foreach (self::MODULE_TABLES as $class => $table) {
            DB::table($table)->whereNotNull('asset_tag')->orderBy('id')->get(['id', 'asset_tag', 'deleted_at'])
                ->each(function ($row) use ($all, $class) {
                    $parts = self::parse($row->asset_tag);
                    if ($parts !== null) {
                        $number = ltrim($parts['scope'].'-'.sprintf('%03d', $parts['sequence']), '-');
                        $all->push(['sequence' => $number, 'type' => class_basename($class), 'id' => (int) $row->id, 'tag' => $row->asset_tag, 'deleted' => $row->deleted_at !== null]);
                    }
                });
        }

        return $all->groupBy('sequence')->filter(fn (Collection $rows) => $rows->count() > 1)->sortKeys();
    }

    private static function isHeldBy(object $holder, Model $model): bool
    {
        return $model->exists && $holder->item_type === $model::class && (int) $holder->item_id === (int) $model->getKey();
    }

    /**
     * @param  array{scope: string, sequence: int}  $parts
     */
    private static function taken(array $parts, ?object $holder): never
    {
        $tag = null;
        if ($holder && isset(self::MODULE_TABLES[$holder->item_type])) {
            $tag = DB::table(self::MODULE_TABLES[$holder->item_type])->where('id', $holder->item_id)->value('asset_tag');
        }

        throw ValidationException::withMessages([
            'asset_tag' => trans($parts['scope'] === '' ? 'asset-tags.sequence_taken' : 'asset-tags.location_sequence_taken', [
                'sequence' => sprintf('%03d', $parts['sequence']),
                'tag' => $tag ?? ltrim($parts['scope'].'-'.sprintf('%03d', $parts['sequence']), '-'),
            ]),
        ]);
    }
}
