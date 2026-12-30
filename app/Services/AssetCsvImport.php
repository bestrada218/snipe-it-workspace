<?php

namespace App\Services;

use App\Models\Asset;
use App\Models\AssetModel;
use App\Models\Category;
use App\Models\Company;
use App\Models\Manufacturer;
use App\Models\Statuslabel;
use App\Models\Supplier;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use League\Csv\EscapeFormula;
use League\Csv\Exception as CsvException;
use League\Csv\Reader;
use League\Csv\Writer;

/**
 * Adds assets from a CSV made with the downloadable template. It only ever
 * adds: a row whose tag or serial already exists, or repeats in the file, is
 * left out and reported, and nothing in the inventory is changed.
 *
 * Every value is checked before anything is written, and the rows are written
 * in one transaction: any failure, or any sign that an existing asset was
 * touched, undoes all of it.
 */
final class AssetCsvImport
{
    public const MAX_ROWS = 1000;

    /** Columns in template order. True means required. */
    public const COLUMNS = [
        'state' => true,
        'location' => true,
        'type' => true,
        'model' => true,
        'asset_tag' => false,
        'serial' => false,
        'manufacturer' => false,
        'status' => false,
        'operating_system' => false,
        'name' => false,
        'notes' => false,
        'supplier' => false,
        'order_number' => false,
        'purchase_date' => false,
        'purchase_cost' => false,
        'warranty_months' => false,
    ];

    public const ADD = 'add';

    public const DUPLICATE = 'duplicate';

    public const ERROR = 'error';

    public static function template(): string
    {
        $csv = Writer::createFromString();
        $csv->insertOne(array_map(fn (string $column) => self::heading($column), array_keys(self::COLUMNS)));

        // Excel only reads accents correctly with the byte order mark.
        return "\xEF\xBB\xBF".$csv->toString();
    }

    private static function heading(string $column): string
    {
        return trans('asset-csv.columns.'.$column).' ('.trans(self::COLUMNS[$column] ? 'asset-csv.required' : 'asset-csv.optional').')';
    }

    /**
     * Rows of the file keyed by its line number. Headings are recognised in
     * either language, with or without the "(required)" part.
     *
     * @return array<int, array<string, string>>
     */
    public static function parse(string $content): array
    {
        // Spreadsheets, images or programs renamed to .csv.
        if (str_contains($content, "\0") || preg_match('/^(PK\x03\x04|\xD0\xCF\x11\xE0|%PDF|MZ|\x7FELF|<\?php|<!DOCTYPE|<html)/i', ltrim($content, "\xEF\xBB\xBF \r\n"))) {
            throw ValidationException::withMessages(['file' => trans('asset-csv.not_a_csv')]);
        }

        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content);
        if (! mb_check_encoding($content, 'UTF-8')) {
            $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
        }

        $firstLine = strtok($content, "\r\n") ?: '';
        $delimiter = collect([',', ';', "\t"])->sortByDesc(fn (string $mark) => substr_count($firstLine, $mark))->first();
        // A quote that is opened and never closed swallows the rows after it.
        if (preg_match('/(?:^|[\r\n'.preg_quote($delimiter, '/').'])"(?:[^"]|"")*+$/', $content)) {
            throw ValidationException::withMessages(['file' => trans('asset-csv.unclosed_quote')]);
        }
        try {
            $reader = Reader::createFromString($content);
            $reader->setDelimiter($delimiter);
            // Keyed by position in the file, so blank lines do not shift the row numbers.
            $records = iterator_to_array($reader->getRecords());
        } catch (CsvException) {
            throw ValidationException::withMessages(['file' => trans('asset-csv.not_a_csv')]);
        }

        $headings = self::headings();
        $headingKey = array_key_first($records);
        $columns = array_map(fn (?string $heading) => $headings[self::normalize(preg_replace('/\(.*\)\s*$/', '', (string) $heading))] ?? null, $records[$headingKey] ?? []);
        unset($records[$headingKey]);
        $repeated = array_diff_assoc(array_filter($columns), array_unique(array_filter($columns)));
        if ($repeated !== []) {
            throw ValidationException::withMessages(['file' => trans('asset-csv.repeated_columns', [
                'columns' => implode(', ', array_map(fn (string $column) => trans('asset-csv.columns.'.$column), array_unique($repeated))),
            ])]);
        }
        $missing = array_diff(array_keys(array_filter(self::COLUMNS)), $columns);
        if ($missing !== []) {
            throw ValidationException::withMessages(['file' => trans('asset-csv.missing_columns', [
                'columns' => implode(', ', array_map(fn (string $column) => trans('asset-csv.columns.'.$column), $missing)),
            ])]);
        }

        $rows = [];
        foreach ($records as $index => $record) {
            $row = array_fill_keys(array_keys(self::COLUMNS), '');
            foreach ($columns as $position => $column) {
                if ($column !== null) {
                    $row[$column] = trim((string) ($record[$position] ?? ''));
                }
            }
            if (implode('', $row) !== '') {
                $rows[$index + 1] = $row;
            }
        }

        if ($rows === []) {
            throw ValidationException::withMessages(['file' => trans('asset-csv.empty_file')]);
        }
        if (count($rows) > self::MAX_ROWS) {
            throw ValidationException::withMessages(['file' => trans('asset-csv.too_many', ['max' => self::MAX_ROWS])]);
        }

        return $rows;
    }

    /**
     * @return array<string, string>
     */
    private static function headings(): array
    {
        $headings = [];
        foreach (array_keys(self::COLUMNS) as $column) {
            foreach (['en-US', 'es-CO'] as $locale) {
                $headings[self::normalize(trans('asset-csv.columns.'.$column, [], $locale))] = $column;
            }
        }

        return $headings;
    }

    private static function normalize(?string $text): string
    {
        // Accents are ignored; symbols such as emoji still tell names apart.
        $plain = preg_replace_callback('/[\p{L}\p{M}]/u', fn (array $letter) => Str::ascii($letter[0]), (string) $text);

        return Str::lower(Str::squish($plain ?? (string) $text));
    }

    /**
     * What would happen with each row, without saving anything.
     *
     * @param  array<int, array<string, string>>  $rows
     * @return list<array{line: int, result: string, reasons: list<string>, creates: list<string>, tag: ?string, row: array<string, string>, data: array<string, mixed>}>
     */
    public static function analyze(array $rows): array
    {
        $lookup = self::lookup();
        $next = [];
        $seen = ['tag' => [], 'serial' => []];
        $results = [];

        foreach ($rows as $line => $row) {
            $errors = [];
            $creates = [];
            $data = [];

            $site = self::findSite($lookup['sites'], $row['state'], $row['location']);
            if ($row['state'] === '' || $row['location'] === '') {
                $errors[] = trans('asset-csv.errors.site_required');
            } elseif (! $site) {
                $errors[] = trans('asset-csv.errors.site_unknown', ['state' => $row['state'], 'location' => $row['location']]);
            }

            $type = $lookup['types']->first(fn (array $type) => in_array(self::normalize($row['type']), [self::normalize($type['code']), self::normalize($type['name'])], true));
            if (! $type) {
                $errors[] = $row['type'] === '' ? trans('asset-csv.errors.type_required') : trans('asset-csv.errors.type_unknown', ['type' => $row['type']]);
            }

            $model = $lookup['models']->get(self::normalize($row['model']));
            if ($row['model'] === '') {
                $errors[] = trans('asset-csv.errors.model_required');
            } elseif ($model) {
                $data['model_id'] = $model->id;
                if ($model->require_serial && $row['serial'] === '') {
                    $errors[] = trans('asset-csv.errors.serial_required', ['model' => $model->name]);
                }
            } elseif (Gate::denies('create', AssetModel::class)) {
                $errors[] = trans('asset-csv.errors.model_unknown', ['model' => $row['model']]);
            } elseif ($row['manufacturer'] === '') {
                $errors[] = trans('asset-csv.errors.manufacturer_required', ['model' => $row['model']]);
            } else {
                $creates[] = trans('asset-csv.new_model', ['name' => $row['model']]);
            }

            if (! $model && $row['manufacturer'] !== '' && ! $lookup['manufacturers']->has(self::normalize($row['manufacturer']))) {
                Gate::allows('create', Manufacturer::class)
                    ? $creates[] = trans('asset-csv.new_manufacturer', ['name' => $row['manufacturer']])
                    : $errors[] = trans('asset-csv.errors.manufacturer_unknown', ['name' => $row['manufacturer']]);
            }
            if ($row['supplier'] !== '' && ! $lookup['suppliers']->has(self::normalize($row['supplier']))) {
                Gate::allows('create', Supplier::class)
                    ? $creates[] = trans('asset-csv.new_supplier', ['name' => $row['supplier']])
                    : $errors[] = trans('asset-csv.errors.supplier_unknown', ['name' => $row['supplier']]);
            }

            $data['status_id'] = $row['status'] === '' ? $lookup['ready'] : $lookup['statuses']->get(self::normalize($row['status']));
            if ($data['status_id'] === null) {
                $errors[] = trans('asset-csv.errors.status_unknown', ['status' => $row['status']]);
            }

            $data['purchase_date'] = self::date($row['purchase_date'], $errors);
            $data['purchase_cost'] = self::money($row['purchase_cost'], $errors);
            $data['warranty_months'] = null;
            if ($row['warranty_months'] !== '') {
                ctype_digit($row['warranty_months']) && (int) $row['warranty_months'] <= 240
                    ? $data['warranty_months'] = (int) $row['warranty_months']
                    : $errors[] = trans('asset-csv.errors.warranty');
            }
            foreach (['name' => 255, 'model' => 255, 'manufacturer' => 255, 'supplier' => 255, 'serial' => 191, 'order_number' => 191, 'operating_system' => 60, 'asset_tag' => 255, 'notes' => 16000] as $column => $limit) {
                if (mb_strlen($row[$column]) > $limit) {
                    $errors[] = trans('asset-csv.errors.too_long', ['column' => trans('asset-csv.columns.'.$column), 'max' => $limit]);
                }
            }

            foreach ($row as $column => $value) {
                // A spreadsheet would run these when the list is exported.
                if (preg_match('/^[=@]|^[+-](?![\d.,]+$)/', $value)) {
                    $errors[] = trans('asset-csv.errors.formula', ['column' => trans('asset-csv.columns.'.$column)]);
                }
                if (preg_match($column === 'notes' ? '/[^\P{C}\r\n\t]/u' : '/\p{C}/u', $value) || ($column !== 'notes' && preg_match('/[<>]/', $value))) {
                    $errors[] = trans('asset-csv.errors.characters', ['column' => trans('asset-csv.columns.'.$column)]);
                }
            }

            // Repeated rows are left out, never used to update what exists.
            $duplicates = [];
            $serial = Str::lower($row['serial']);
            if ($serial !== '') {
                if ($holder = $lookup['serials']->get($serial)) {
                    // Its tag is only for those who can see that asset.
                    $duplicates[] = Asset::where('asset_tag', $holder)->exists()
                        ? trans('asset-csv.duplicate_serial', ['serial' => $row['serial'], 'tag' => $holder])
                        : trans('asset-csv.duplicate_serial_elsewhere', ['serial' => $row['serial']]);
                } elseif (isset($seen['serial'][$serial])) {
                    $duplicates[] = trans('asset-csv.repeated_serial', ['serial' => $row['serial'], 'line' => $seen['serial'][$serial]]);
                }
            }

            $tag = strtoupper($row['asset_tag']) ?: null;
            if ($tag !== null) {
                $parts = AssetTagSequence::parse($tag);
                if (isset($seen['tag'][$tag])) {
                    $duplicates[] = trans('asset-csv.repeated_tag', ['tag' => $tag, 'line' => $seen['tag'][$tag]]);
                } elseif ($lookup['tags']->has($tag) || ($parts !== null && isset($lookup['numbers'][$parts['scope'].'#'.$parts['sequence']]))) {
                    $duplicates[] = trans('asset-csv.duplicate_tag', ['tag' => $tag]);
                } elseif ($site && $parts !== null && $parts['site'] !== null && $parts['place'] !== $site->prefix()) {
                    $errors[] = trans('asset-csv.errors.tag_elsewhere', ['tag' => $tag, 'site' => $site->prefix()]);
                } elseif ($type && $parts !== null && $parts['type'] !== $type['code']) {
                    $errors[] = trans('asset-csv.errors.tag_other_type', ['tag' => $tag, 'type' => $type['code']]);
                } elseif ($parts !== null && $parts['scope'] === '' && AssetTagSequence::usesLocations()) {
                    $errors[] = trans('asset-tags.old_format_rejected');
                }
            }

            $result = $duplicates !== [] ? self::DUPLICATE : ($errors !== [] ? self::ERROR : self::ADD);
            if ($result === self::ADD) {
                if ($serial !== '') {
                    $seen['serial'][$serial] = $line;
                }
                if ($tag !== null) {
                    $seen['tag'][$tag] = $line;
                    if ($parts !== null) {
                        $lookup['numbers'][$parts['scope'].'#'.$parts['sequence']] = true;
                    }
                }
            }

            $results[] = [
                'line' => $line,
                'result' => $result,
                'reasons' => $duplicates !== [] ? $duplicates : $errors,
                'creates' => $result === self::ADD ? $creates : [],
                'tag' => $tag,
                'row' => $row,
                'data' => $data + ['site' => $site, 'type' => $type],
            ];
        }

        // Tags left empty take the numbers that remain, in file order.
        foreach ($results as &$item) {
            if ($item['result'] !== self::ADD || $item['tag'] !== null) {
                continue;
            }
            $site = $item['data']['site'];
            $perLocation = AssetTagSequence::usesLocations();
            $scope = $perLocation ? $site->scope($item['data']['type']['code']) : '';
            $next[$scope] ??= (int) (AssetTagSequence::next($scope) ?? 0);
            while ($next[$scope] > 0 && isset($lookup['numbers'][$scope.'#'.$next[$scope]])) {
                $next[$scope]++;
            }
            if ($next[$scope] === 0 || $next[$scope] > AssetTagSequence::limit($scope)) {
                $item['result'] = self::ERROR;
                $item['reasons'] = [trans('asset-tags.sequence_exhausted')];

                continue;
            }
            $item['tag'] = AssetTagSequence::format([
                'prefix' => $site->stateCode,
                'site' => $perLocation ? $site->code : null,
                'sequence' => $next[$scope]++,
                'type' => $item['data']['type']['code'],
                'suffix' => null,
            ]);
        }

        return $results;
    }

    /**
     * Adds the rows that can be added, all of them or none.
     *
     * @param  array<int, array<string, string>>  $rows
     * @return array{added: int, left_out: int, tags: string}
     */
    public static function run(array $rows, User $actor): array
    {
        for ($attempt = 1; ; $attempt++) {
            try {
                return DB::transaction(function () use ($rows, $actor): array {
                    $lastId = (int) DB::table('assets')->max('id');
                    $before = self::fingerprint($lastId);
                    $result = self::addAll(self::analyze($rows), $actor);

                    if (self::fingerprint($lastId) !== $before || DB::table('assets')->where('id', '>', $lastId)->count() !== $result['added']) {
                        Log::error('CSV import undone: it did not only add assets.', ['rows' => count($rows), 'user' => $actor->id]);
                        throw ValidationException::withMessages(['file' => trans('asset-csv.undone')]);
                    }

                    return $result;
                });
            } catch (ValidationException $error) {
                // A number was taken while this ran: look again and retry.
                if ($attempt >= 3 || ! array_key_exists('asset_tag', $error->errors())) {
                    throw $error;
                }
            }
        }
    }

    /**
     * State of the assets that were already there, to prove they did not change.
     */
    private static function fingerprint(int $lastId): string
    {
        $hash = hash_init('sha256');
        DB::table('assets')->where('id', '<=', $lastId)->select(['id', 'asset_tag', 'serial', 'model_id', 'status_id', 'assigned_to', 'location_id', 'updated_at', 'deleted_at'])
            ->orderBy('id')->chunkById(2000, function (Collection $assets) use ($hash): void {
                hash_update($hash, $assets->toJson());
            });

        return hash_final($hash);
    }

    /**
     * @param  list<array{line: int, result: string, reasons: list<string>, creates: list<string>, tag: ?string, row: array<string, string>, data: array<string, mixed>}>  $results
     * @return array{added: int, left_out: int, tags: string}
     */
    private static function addAll(array $results, User $actor): array
    {
        $tags = [];
        foreach ($results as $item) {
            if ($item['result'] !== self::ADD) {
                continue;
            }
            $row = $item['row'];
            $site = $item['data']['site'];

            $asset = new Asset;
            $asset->forceFill([
                'asset_tag' => $item['tag'],
                'model_id' => $item['data']['model_id'] ?? self::createModel($row, $item['data']['type']['name'], $actor)->id,
                'status_id' => $item['data']['status_id'],
                'serial' => $row['serial'] ?: null,
                'notes' => $row['notes'] ?: null,
                'operating_system' => $row['operating_system'] ?: null,
                'order_number' => $row['order_number'] ?: null,
                'supplier_id' => $row['supplier'] === '' ? null : self::named(Supplier::class, $row['supplier'], $actor),
                'purchase_date' => $item['data']['purchase_date'],
                'purchase_cost' => $item['data']['purchase_cost'],
                'warranty_months' => $item['data']['warranty_months'],
                'company_id' => $site->location->company_id ?? Company::getIdForCurrentUser(null),
                'rtd_location_id' => $site->location_id,
                'location_id' => $site->location_id,
                'requestable' => false,
                'created_by' => $actor->id,
            ]);
            // As in the form, an asset without its own name takes the model's.
            $asset->name = $row['name'] ?: AssetModel::find($asset->model_id)?->name;
            if (! $asset->save()) {
                throw ValidationException::withMessages(['file' => trans('asset-csv.row_failed', ['line' => $item['line'], 'reason' => implode(' ', $asset->getErrors()->all())])]);
            }
            $tags[] = $asset->asset_tag;
        }

        return ['added' => count($tags), 'left_out' => count($results) - count($tags), 'tags' => AssetTagSequence::summarize($tags)];
    }

    /**
     * @param  array<string, string>  $row
     */
    private static function createModel(array $row, string $type, User $actor): AssetModel
    {
        // An earlier row of the same file may have created it.
        $model = AssetModel::where('name', $row['model'])->where('is_placeholder', false)->first();
        if ($model) {
            return $model;
        }

        $category = Category::where('category_type', 'asset')->where('name', $type)->first();
        if (! $category) {
            $category = new Category;
            $category->forceFill(['name' => $type, 'category_type' => 'asset', 'created_by' => $actor->id]);
            self::saveOrFail($category);
        }

        $model = new AssetModel;
        $model->forceFill([
            'name' => $row['model'],
            'category_id' => $category->id,
            'manufacturer_id' => self::named(Manufacturer::class, $row['manufacturer'], $actor),
            'created_by' => $actor->id,
        ]);
        self::saveOrFail($model);

        return $model;
    }

    /**
     * @param  class-string<Manufacturer|Supplier>  $class
     */
    private static function named(string $class, string $name, User $actor): int
    {
        $name = Str::squish($name);
        $record = $class::where('name', $name)->first();
        if (! $record) {
            $record = new $class;
            $record->forceFill(['name' => $name, 'created_by' => $actor->id]);
            self::saveOrFail($record);
        }

        return $record->id;
    }

    private static function saveOrFail(Category|AssetModel|Manufacturer|Supplier $record): void
    {
        if (! $record->save()) {
            throw ValidationException::withMessages(['file' => $record->name.': '.implode(' ', $record->getErrors()->all())]);
        }
    }

    /**
     * The rows that are not added, with the reason, ready to fix and upload.
     *
     * @param  list<array{line: int, result: string, reasons: list<string>, creates: list<string>, tag: ?string, row: array<string, string>, data: array<string, mixed>}>  $results
     */
    public static function leftOut(array $results): string
    {
        $csv = Writer::createFromString();
        $csv->addFormatter((new EscapeFormula)->escapeRecord(...));
        $csv->insertOne([...array_map(fn (string $column) => self::heading($column), array_keys(self::COLUMNS)), trans('asset-csv.reason')]);
        foreach ($results as $item) {
            if ($item['result'] !== self::ADD) {
                $csv->insertOne([...array_values($item['row']), implode(' ', $item['reasons'])]);
            }
        }

        return "\xEF\xBB\xBF".$csv->toString();
    }

    /**
     * @return array<string, mixed>
     */
    private static function lookup(): array
    {
        $byName = fn (Collection $records) => $records->keyBy(fn ($record) => self::normalize($record->name));
        $numbers = [];
        foreach (DB::table('asset_tag_sequences')->get(['scope', 'sequence']) as $held) {
            $numbers[$held->scope.'#'.$held->sequence] = true;
        }
        $statuses = Statuslabel::where(fn ($labels) => $labels->whereNull('workflow_key')->orWhere('workflow_key', '!=', 'details'))->get(['id', 'name', 'workflow_key']);

        return [
            'sites' => AssetTagCodes::offered(),
            'types' => collect(AssetTagTypes::all()),
            'models' => $byName(AssetModel::where('is_placeholder', false)->orderByDesc('id')->get(['id', 'name', 'require_serial'])),
            'manufacturers' => $byName(Manufacturer::get(['id', 'name'])),
            'suppliers' => $byName(Supplier::get(['id', 'name'])),
            'statuses' => $byName($statuses)->map(fn (Statuslabel $status) => $status->id),
            'ready' => $statuses->firstWhere('workflow_key', 'ready')?->id ?? Statuslabel::idsFor('deployable')->first(),
            // Every existing item counts, also the ones this person cannot see.
            'serials' => DB::table('assets')->whereNull('deleted_at')->whereNotNull('serial')->where('serial', '!=', '')->pluck('asset_tag', 'serial')
                ->mapWithKeys(fn ($tag, $serial) => [Str::lower((string) $serial) => $tag]),
            'tags' => DB::table('assets')->pluck('id', 'asset_tag')->mapWithKeys(fn ($id, $tag) => [strtoupper((string) $tag) => $id]),
            'numbers' => $numbers,
        ];
    }

    /**
     * @param  Collection<int, AssetTagSite>  $sites
     */
    private static function findSite(Collection $sites, string $state, string $location): ?AssetTagSite
    {
        $state = self::normalize($state);
        $location = self::normalize($location);

        return $sites->first(fn (AssetTagSite $site) => in_array($state, [self::normalize($site->stateCode), self::normalize($site->stateName)], true)
            && in_array($location, [self::normalize($site->code), self::normalize($site->name())], true));
    }

    /**
     * @param  list<string>  $errors
     */
    private static function date(string $value, array &$errors): ?string
    {
        if ($value === '') {
            return null;
        }
        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $value, $parts) && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            return CarbonImmutable::createStrict((int) $parts[1], (int) $parts[2], (int) $parts[3])->toDateString();
        }
        // 03/04/2026 could be March or April, so it is not guessed.
        $errors[] = trans('asset-csv.errors.date', ['value' => $value]);

        return null;
    }

    /**
     * @param  list<string>  $errors
     */
    private static function money(string $value, array &$errors): ?float
    {
        $number = preg_replace('/^[^\d.,-]+|[^\d]+$/u', '', $value);
        if ($value === '') {
            return null;
        }
        // A negative amount, written "-100", "100-" or "(100)", is not a cost.
        if (preg_match('/[-(]/', $value) || strlen(preg_replace('/\D/', '', $number)) > 12) {
            $errors[] = trans('asset-csv.errors.cost', ['value' => $value]);

            return null;
        }
        if (preg_match('/^\d+([.,]\d{1,2})?$/', $number)) {
            return (float) str_replace(',', '.', $number);
        }
        if (preg_match('/^\d{1,3}(,\d{3})+(\.\d{1,2})?$/', $number)) {
            return (float) str_replace(',', '', $number);
        }
        if (preg_match('/^\d{1,3}(\.\d{3})+(,\d{1,2})?$/', $number)) {
            return (float) str_replace(['.', ','], ['', '.'], $number);
        }
        $errors[] = trans('asset-csv.errors.cost', ['value' => $value]);

        return null;
    }
}
