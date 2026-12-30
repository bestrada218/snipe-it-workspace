<?php

namespace App\Services;

use App\Models\Asset;
use App\Models\AssetModel;
use App\Models\Category;
use App\Models\Location;
use App\Models\Statuslabel;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Registers several fixed assets at a location knowing only their type. They
 * get their tags right away and stay "pending details" until someone gives
 * them a real model and what that model asks for.
 */
final class FixedAssetBatch
{
    public const MAX_ITEMS = 200;

    /**
     * Locations where something can be installed. A warehouse stores items, it
     * does not have them installed.
     *
     * @return Collection<int, AssetTagSite>
     */
    public static function sites(): Collection
    {
        return AssetTagCodes::offered()->reject(fn (AssetTagSite $site) => $site->location->is_storage)->values();
    }

    /**
     * All of them or none.
     *
     * @param  list<array{quantity: int, type: string}>  $rows
     * @return Collection<int, Asset>
     */
    public static function create(AssetTagSite $site, array $rows, User $actor): Collection
    {
        for ($attempt = 1; ; $attempt++) {
            try {
                return DB::transaction(fn (): Collection => self::createAll($site, $rows, $actor));
            } catch (ValidationException $error) {
                // Someone else registered items at the same location meanwhile:
                // start again with the numbers that are free now.
                if ($attempt >= 3 || ! array_key_exists('asset_tag', $error->errors())) {
                    throw $error;
                }
            }
        }
    }

    /**
     * @param  list<array{quantity: int, type: string}>  $rows
     * @return Collection<int, Asset>
     */
    private static function createAll(AssetTagSite $site, array $rows, User $actor): Collection
    {
        $perLocation = AssetTagSequence::usesLocations();
        $next = [];
        // Rows with the same type are numbered together.
        $quantities = [];
        foreach ($rows as $row) {
            $quantities[$row['type']] = ($quantities[$row['type']] ?? 0) + $row['quantity'];
        }
        $types = collect(AssetTagTypes::all())->pluck('name', 'code');
        $status = Statuslabel::where('workflow_key', 'details')->firstOrFail();
        $created = collect();

        foreach ($quantities as $type => $quantity) {
            $model = self::placeholderModel($types[$type]);
            $scope = $perLocation ? $site->scope($type) : '';
            $next[$scope] ??= (int) (AssetTagSequence::next($scope) ?? throw ValidationException::withMessages(['rows' => trans('asset-tags.sequence_exhausted')]));
            // The whole group has to fit, not only its first number.
            if ($next[$scope] + $quantity - 1 > AssetTagSequence::limit($scope)) {
                throw ValidationException::withMessages(['rows' => trans('asset-tags.sequence_exhausted')]);
            }
            for ($unit = 0; $unit < $quantity; $unit++) {
                $asset = new Asset;
                $asset->forceFill([
                    'name' => $types[$type],
                    'asset_tag' => AssetTagSequence::format([
                        'prefix' => $site->stateCode,
                        'site' => $perLocation ? $site->code : null,
                        'sequence' => $next[$scope]++,
                        'type' => $type,
                        'suffix' => null,
                    ]),
                    'model_id' => $model->id,
                    'status_id' => $status->id,
                    'company_id' => $site->location->company_id,
                    'rtd_location_id' => $site->location_id,
                    'location_id' => $site->location_id,
                    'assigned_to' => $site->location_id,
                    'assigned_type' => Location::class,
                    'last_checkout' => now(),
                    'details_pending' => true,
                    'requestable' => false,
                    'created_by' => $actor->id,
                ]);
                if (! $asset->save()) {
                    throw ValidationException::withMessages(['rows' => $asset->getErrors()->all()]);
                }
                $created->push($asset);
            }
        }

        return $created;
    }

    /**
     * One placeholder model per type, so the lists say what each item is.
     */
    private static function placeholderModel(string $type): AssetModel
    {
        $name = 'Pending details: '.$type;
        $model = AssetModel::where('is_placeholder', true)->where('name', $name)->first();
        if ($model) {
            return $model;
        }

        $category = Category::where('category_type', 'asset')->where('name', 'Pending details')->first();
        if (! $category) {
            $category = new Category;
            $category->forceFill(['name' => 'Pending details', 'category_type' => 'asset']);
            $category->save() ?: throw ValidationException::withMessages(['rows' => $category->getErrors()->all()]);
        }

        $model = new AssetModel;
        $model->forceFill(['name' => $name, 'category_id' => $category->id, 'is_placeholder' => true, 'requestable' => false]);
        $model->save() ?: throw ValidationException::withMessages(['rows' => $model->getErrors()->all()]);

        return $model;
    }

    /**
     * Saving hook: an item stops being pending once nothing required is
     * missing, wherever it was completed (its form, bulk edit or the API).
     */
    public static function settle(Asset $asset): void
    {
        if (! $asset->details_pending) {
            return;
        }

        // The type was only a name to go by until the model was known.
        $model = self::realModel($asset->model_id);
        $placeholder = $asset->isDirty('model_id') ? AssetModel::withTrashed()->find($asset->getOriginal('model_id')) : null;
        if ($model && $placeholder?->is_placeholder && 'Pending details: '.$asset->name === $placeholder->name) {
            $asset->name = $model->name;
        }

        if (self::missing($asset) !== []) {
            return;
        }

        $asset->details_pending = false;
        if ($asset->status_id === null || Statuslabel::whereKey($asset->status_id)->where('workflow_key', 'details')->exists()) {
            $asset->status_id = Statuslabel::where('workflow_key', 'ready')->value('id') ?? $asset->status_id;
        }
    }

    /**
     * What an item needs to be complete: its model and whatever that model
     * asks for. "input" is the name of the field in the form.
     *
     * @return list<array{attribute: string, input: string, label: string}>
     */
    public static function requiredDetails(int|string|null $modelId): array
    {
        $details = [['attribute' => 'model_id', 'input' => 'model_id', 'label' => trans('admin/hardware/form.model')]];
        $model = self::realModel($modelId);
        if ($model?->require_serial) {
            $details[] = ['attribute' => 'serial', 'input' => 'serials[1]', 'label' => trans('admin/hardware/form.serial')];
        }
        foreach ($model?->custom_fieldset->fields ?? [] as $field) {
            if ($field->pivot->required) {
                $details[] = ['attribute' => $field->db_column_name(), 'input' => $field->db_column_name(), 'label' => $field->name];
            }
        }

        return $details;
    }

    /**
     * @return list<array{attribute: string, input: string, label: string}>
     */
    public static function missing(Asset $asset): array
    {
        return array_values(array_filter(
            self::requiredDetails($asset->model_id),
            fn (array $detail) => $detail['attribute'] === 'model_id' ? self::realModel($asset->model_id) === null : blank($asset->getAttribute($detail['attribute'])),
        ));
    }

    public static function realModel(int|string|null $modelId): ?AssetModel
    {
        return $modelId ? AssetModel::where('is_placeholder', false)->find($modelId) : null;
    }
}
