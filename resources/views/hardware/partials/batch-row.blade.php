<div class="batch-row" data-batch-row>
    <div>
        <label for="rows-{{ $index }}-quantity">{{ trans('asset-batch.quantity') }}</label>
        <input class="form-control" type="number" min="1" max="{{ \App\Services\FixedAssetBatch::MAX_ITEMS }}" step="1" inputmode="numeric" data-quantity
            id="rows-{{ $index }}-quantity" name="rows[{{ $index }}][quantity]" value="{{ $row['quantity'] ?? '' }}">
        <x-form.error name="rows.{{ $index }}.quantity" />
    </div>
    <div>
        <label for="rows-{{ $index }}-type">{{ trans('asset-batch.type') }}</label>
        <select class="form-control" data-type id="rows-{{ $index }}-type" name="rows[{{ $index }}][type]">
            <option value="">{{ trans('asset-batch.choose_type') }}</option>
            @foreach ($types as $type)
                <option value="{{ $type['code'] }}" @selected(($row['type'] ?? '') === $type['code'])>{{ $type['code'] }} · {{ $type['name'] }}</option>
            @endforeach
        </select>
        <x-form.error name="rows.{{ $index }}.type" />
    </div>
    <button type="button" class="btn btn-default" data-remove-batch-row aria-label="{{ trans('asset-batch.remove_row') }}" title="{{ trans('asset-batch.remove_row') }}"><x-icon type="x" /></button>
</div>
