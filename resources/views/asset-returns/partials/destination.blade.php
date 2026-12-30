{{--
    Where a returned item goes: the partner (and whether it was there before)
    or a storage place. Expects $destination, $previously, $location, $partner,
    $ownWarehouseTree and $field, a closure that names each field.
--}}
<select class="form-control" name="{{ $field('destination') }}" data-return-destination aria-label="{{ trans('asset-returns.destination') }}">
    @foreach (\App\Models\AssetReturnItem::DESTINATIONS as $option)
        <option value="{{ $option }}" @selected($destination === $option)>{{ trans('asset-returns.destinations.'.$option, ['partner' => $partner]) }}</option>
    @endforeach
</select>
<div data-when="partner">
    <span class="return-question">{{ trans('asset-returns.previously_with_partner', ['partner' => $partner]) }}</span>
    @foreach (['1' => 'yes', '0' => 'no'] as $value => $text)
        <label><input type="radio" name="{{ $field('previously_with_partner') }}" value="{{ $value }}" @checked($previously !== null && (string) $previously === (string) $value)> {{ trans('asset-returns.'.$text) }}</label>
    @endforeach
</div>
<div data-when="storage">
    <x-input.warehouse-location-select :name="$field('location_id')" :tree="$ownWarehouseTree" :selected="$location" :aria-label="trans('asset-returns.storage_location')" />
    <span class="return-item-category">{{ trans('asset-returns.only_last_level') }}</span>
</div>
