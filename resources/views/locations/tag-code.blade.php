{{-- What asset tags of this location start with. The name is not affected. --}}
@php
    $prefix = $item->id ? (\App\Services\AssetTagCodes::prefixes()[$item->id] ?? null) : null;
    $tagCount = $prefix ? \App\Services\AssetTagCodes::tagsUnder($item) : 0;
@endphp

@can('superuser')
    <x-form.row
        :label="trans('asset-tag-codes.code')"
        name="tag_code"
        input_div_class="col-md-3"
        help_class="col-md-7 col-md-offset-3"
        :help_text="trans('asset-tag-codes.code_help')"
    >
        <x-slot:input>
            <input type="text" class="form-control tag-code-input" id="tag_code" name="tag_code" value="{{ old('tag_code', $item->tag_code) }}" maxlength="100" autocomplete="off"
                data-count="{{ $tagCount }}" data-confirm="{{ trans_choice('asset-tag-codes.confirm_rename', $tagCount, ['count' => $tagCount]) }}">
        </x-slot:input>
    </x-form.row>
    @if ($prefix)
        <div class="col-md-7 col-md-offset-3">
            <p class="help-block">{{ trans('asset-tag-codes.current') }} <code>{{ $prefix }}</code> · {{ trans_choice('asset-tag-codes.in_use_tags', $tagCount, ['count' => $tagCount]) }}</p>
        </div>
        <input type="hidden" name="tag_code_active" value="0">
        <x-form.checkbox-row
            name="tag_code_active"
            :label="trans('asset-tag-codes.active')"
            :help_text="trans('asset-tag-codes.active_help')"
            :$item
        />
    @endif

    @push('js')
        <script nonce="{{ csrf_token() }}">
            (function () {
                const code = document.getElementById('tag_code');
                const parent = document.getElementById('parent_id_location_select');
                const saved = [code.defaultValue, parent.value];
                code.addEventListener('input', () => {
                    // Letters only; accents become the plain letter.
                    code.value = code.value.normalize('NFD').toUpperCase().replace(/[^A-Z]/g, '');
                });
                code.form.addEventListener('submit', event => {
                    const changed = code.value !== saved[0] || parent.value !== saved[1];
                    if (changed && Number(code.dataset.count) > 0 && !window.confirm(code.dataset.confirm)) {
                        event.preventDefault();
                        event.stopImmediatePropagation();
                    }
                }, true);
            })();
        </script>
    @endpush
@elseif ($prefix)
    <x-form.row :label="trans('asset-tag-codes.code')" name="tag_code_shown" :help_text="trans('asset-tag-codes.superuser_only')">
        <x-slot:input>
            <p class="form-control-static"><code>{{ $prefix }}</code></p>
        </x-slot:input>
    </x-form.row>
@endcan
