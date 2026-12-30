<?php

namespace App\Http\Requests;

use App\Helpers\Helper;
use App\Http\Requests\Traits\MayContainCustomFields;
use App\Models\Asset;
use App\Models\AssetModel;
use App\Models\Setting;
use App\Rules\UniqueUndeleted;
use App\Services\AssetTagSequence;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Str;

class CreateMultipleAssetRequest extends ImageUploadRequest // should I extend from StoreAssetRequest? FIXME OR TODO OR THINKME
{
    use MayContainCustomFields;

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true; // TODO - should I do the auth check here?
    }

    protected function prepareForValidation()
    {
        parent::prepareForValidation();
        $this->prepareRows();

        if ($this->filled('purchase_cost') && ! is_float($this->input('purchase_cost')) && preg_match('/^[\d.,]+$/', (string) $this->input('purchase_cost'))) {
            $this->merge(['purchase_cost' => Helper::ParseCurrency($this->input('purchase_cost'))]);
        }

        if (Setting::getSettings()->full_multiple_companies_support == '1' && ! $this->user()->isSuperUser()) {
            // Default the new asset's company to the first company the actor is
            // pivoted to. The pivot is the source of truth for membership; the
            // legacy users.company_id scalar is no longer consulted for scoping.
            $primaryCompanyId = $this->user()->companies()
                ->orderBy('companies.id')
                ->value('companies.id');
            if ($primaryCompanyId) {
                $this->mergeIfMissing(['company_id' => (int) $primaryCompanyId]);
            }
        }
    }

    /**
     * Rows removed in the form leave gaps in the keys, but the tags are saved
     * by position. Builder-made tags are only previews, so they get their
     * final numbers here, before the uniqueness check.
     */
    private function prepareRows(): void
    {
        $tags = $this->input('asset_tags');
        if (! is_array($tags) || $tags === [] || array_filter($tags, 'is_array') !== []) {
            return;
        }

        $serials = $this->input('serials');
        $rows = [];
        $rowSerials = [];
        foreach (array_keys($tags) as $position => $key) {
            $rows[$position + 1] = $tags[$key];
            if (is_array($serials) && array_key_exists($key, $serials)) {
                $rowSerials[$position + 1] = $serials[$key];
            }
        }

        if (AssetTagSequence::assignsFreeNumber()) {
            $preview = $rows[1];
            $rows = AssetTagSequence::numberBatch($rows);
            if (AssetTagSequence::extract($preview) !== AssetTagSequence::extract($rows[1])) {
                $this->attributes->set('renumbered_from', AssetTagSequence::extract($preview));
            }
        }

        $this->merge(['asset_tags' => $rows]);
        if (is_array($serials)) {
            $this->merge(['serials' => $rowSerials]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        // grab the rules for serials and asset_tags, and tweak them into an array context for multi-create usage
        $modelRules = (new Asset)->getRules();
        unset($modelRules['serial']);

        $asset_tag_rules = $modelRules['asset_tag'];
        unset($modelRules['asset_tag']);
        // now we replace the 'not_array' rule with 'distinct'
        array_splice($asset_tag_rules, array_search('not_array', $asset_tag_rules), 1, 'distinct');
        // and replace the 'unique_undeleted' rule with the Rule object
        foreach ($asset_tag_rules as $i => $asset_tag_rule) {
            if (Str::startsWith($asset_tag_rule, 'unique_undeleted')) {
                $asset_tag_rules[$i] = new UniqueUndeleted('assets', 'asset_tag');
            }
        }

        $serials_unique = Setting::getSettings()['unique_serial'];
        $serials_required = AssetModel::find($this?->model_id)?->require_serial;

        $serial_rules = ['string'];
        if ($serials_unique) {
            //            $serial_rules[] = 'unique_undeleted:assets,serial';
            $serial_rules[] = new UniqueUndeleted('assets', 'serial');
            $serial_rules[] = 'distinct';
        }
        if ($serials_required) {
            // First, so that an empty serial says it is required.
            array_unshift($serial_rules, 'required');
        } else {
            $serial_rules[] = 'nullable';
        }

        return array_merge($modelRules, [
            'serials.*' => $serial_rules,
            'asset_tags.*' => $asset_tag_rules,
        ]);
    }
}
