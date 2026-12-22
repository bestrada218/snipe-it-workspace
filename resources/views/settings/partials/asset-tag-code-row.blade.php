{{-- One state or location of Settings > Asset Tags > States and locations. --}}
@php
    $field = fn (string $name) => $list.'['.$index.']['.$name.']';
    $isSite = $list === 'sites';
    $id = $row['id'] ?? null;
    $active = filter_var($row['active'] ?? false, FILTER_VALIDATE_BOOLEAN);
@endphp
<tr data-row="{{ $id ?? 'new-'.$index }}" @if ($isSite && $id) data-saved="{{ $savedScopes[$id] ?? '' }}" data-count="{{ $count }}" @endif>
    @if ($isSite)
        <td>
            <select class="form-control" name="{{ $field('state') }}" data-state data-selected="{{ $row['state'] ?? '' }}" aria-label="{{ trans('asset-tag-codes.state') }}" @required($id)>
                <option value="">{{ trans('asset-tag-codes.choose_state') }}</option>
            </select>
            <x-form.error name="sites.{{ $index }}.state" />
        </td>
    @endif
    <td>
        <input type="hidden" name="{{ $field('id') }}" value="{{ $id }}">
        <input type="text" class="form-control" name="{{ $field('name') }}" value="{{ $row['name'] ?? '' }}" data-name maxlength="{{ $isSite ? 255 : 60 }}"
            @if ($isSite) list="known-locations" @endif autocomplete="off" @required($id)
            aria-label="{{ trans('asset-tag-codes.'.($isSite ? 'site_name' : 'state_name')) }}" placeholder="{{ trans('asset-tag-codes.'.($isSite ? 'site_name_placeholder' : 'state_name_placeholder')) }}">
        <x-form.error name="{{ $list }}.{{ $index }}.name" />
    </td>
    <td>
        <input type="text" class="form-control {{ $isSite ? '' : 'tag-types-code' }}" name="{{ $field('code') }}" value="{{ $row['code'] ?? '' }}" data-code autocomplete="off" @required($id)
            aria-label="{{ trans('asset-tag-codes.code') }}" placeholder="{{ trans('asset-tag-codes.'.($isSite ? 'site_code_placeholder' : 'state_code_placeholder')) }}">
        <x-form.error name="{{ $list }}.{{ $index }}.code" />
    </td>
    @if ($isSite)
        <td><code data-example>—</code></td>
        <td>{{ trans_choice('asset-tag-codes.in_use_tags', $count, ['count' => $count]) }}</td>
    @endif
    <td class="text-center">
        <input type="hidden" name="{{ $field('active') }}" value="0">
        <input type="checkbox" name="{{ $field('active') }}" value="1" @checked($active) aria-label="{{ trans('asset-tag-codes.active') }}">
    </td>
    <td class="text-center">
        @if (! $id)
            <button type="button" class="btn btn-default btn-sm" data-discard-code aria-label="{{ trans('asset-tag-codes.discard') }}" title="{{ trans('asset-tag-codes.discard') }}">
                <x-icon type="x" />
            </button>
        @elseif ($count === 0 && ! $locked)
            <input type="hidden" name="{{ $field('remove') }}" value="0">
            <input type="checkbox" name="{{ $field('remove') }}" value="1" data-remove @checked(filter_var($row['remove'] ?? false, FILTER_VALIDATE_BOOLEAN)) aria-label="{{ trans('asset-tag-codes.remove') }}">
        @else
            <span class="text-muted" title="{{ $locked ? trans('asset-tag-codes.state_has_sites', ['code' => $row['code'] ?? '']) : trans('asset-tag-codes.in_use', ['code' => $savedScopes[$id] ?? '', 'count' => $count]) }}">—</span>
        @endif
        <x-form.error name="{{ $list }}.{{ $index }}.remove" />
    </td>
</tr>
