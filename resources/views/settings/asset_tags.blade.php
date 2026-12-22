@extends('layouts/default')

{{-- Page title --}}
@section('title')
    {{ trans('admin/settings/general.asset_tag_title') }}
    @parent
@stop

@php
    $perLocation = \App\Services\AssetTagSequence::usesLocations();
@endphp

{{-- Page content --}}
@section('content')

    <style>
        .checkbox label {
            padding-right: 40px;
        }
    </style>

    <x-container class="col-md-8 col-md-offset-2 col-lg-6 col-lg-offset-3">
        @if (\App\Services\AssetTagMigration::isSuggested())
            <x-box :header="trans('asset-tags.steps_title')">
                @include('settings.partials.tag-migration-steps')
            </x-box>
        @endif
        <x-form route="{{ route('settings.asset_tags.save') }}">
            <x-box>
                <x-slot:header>
                    <x-icon type="asset-tags"/> {{ trans('general.asset_tags') }}
                </x-slot:header>

                @if ($perLocation)
                    <x-form.row :label="trans('asset-tag-codes.format')" name="asset_tag_format_in_use" :help_text="trans('asset-tag-codes.format_is_permanent')">
                        <x-slot:input>
                            <p class="form-control-static"><code class="tag-format">XX-LL-PP-KKK</code></p>
                        </x-slot:input>
                    </x-form.row>
                @else
                    <x-form.row
                        :label="trans('asset-tag-codes.format')"
                        name="asset_tag_format"
                        :help_text="trans('asset-tag-codes.format_help')"
                    >
                        <x-slot:input>
                            <select class="form-control" name="asset_tag_format" id="asset_tag_format">
                                @foreach (['global', 'location'] as $format)
                                    <option value="{{ $format }}" @selected(old('asset_tag_format', $setting->asset_tag_format) === $format)>{{ trans('asset-tag-codes.format_'.$format) }}</option>
                                @endforeach
                            </select>
                        </x-slot:input>
                    </x-form.row>
                    <div class="form-group" id="format-permanent" @if (old('asset_tag_format') !== 'location') hidden @endif>
                        <div class="col-md-8 col-md-offset-3">
                            <p class="callout callout-warning">{{ trans('asset-tag-codes.format_warning') }}</p>
                            <label class="tag-migration-option">
                                <input type="checkbox" name="confirm_permanent" value="1">
                                <span>{{ trans('asset-tag-migration.confirm_permanent') }}</span>
                            </label>
                        </div>
                    </div>

                    <input type="hidden" name="tag_migration_suggested" value="0">
                    <x-form.checkbox-row
                        name="tag_migration_suggested"
                        :label="trans('asset-tags.suggest_migration')"
                        :help_text="trans('asset-tags.suggest_migration_help')"
                        :item="$setting"
                    />
                @endif

                <x-form.checkbox-row
                    name="auto_increment_assets"
                    :label="trans('admin/settings/general.auto_increment_assets')"
                    :item="$setting"
                    data-toggle="disable-when-unchecked"
                    data-disable-target="#auto_increment_prefix"
                />

                <x-form.row
                    :label="trans('admin/settings/general.next_auto_tag_base')"
                    :item="$setting"
                    name="next_auto_tag_base"
                />

                <x-form.row
                    :label="trans('admin/settings/general.auto_increment_prefix')"
                    :item="$setting"
                    name="auto_increment_prefix"
                >
                    <x-slot:input>
                        <input
                            class="form-control"
                            id="auto_increment_prefix"
                            name="auto_increment_prefix"
                            type="text"
                            maxlength="100"
                            aria-label="auto_increment_prefix"
                            value="{{ old('auto_increment_prefix', $setting->auto_increment_prefix) }}"
                            @disabled(! old('auto_increment_assets', $setting->auto_increment_assets))
                        />
                    </x-slot:input>
                </x-form.row>

                <x-form.row
                    :label="trans('admin/settings/general.zerofill_count')"
                    :item="$setting"
                    name="zerofill_count"
                    type="number"
                    input_div_class="col-md-2"
                    min="1"
                    max="99999"
                />
                <div class="form-group">
                    <div class="col-md-9 col-md-offset-3">
                        <p><a href="{{ route('settings.asset_tag_codes.index') }}">{{ trans('asset-tag-codes.title') }} →</a></p>
                        <p><a href="{{ route('settings.asset_tag_types.index') }}">{{ trans('asset-tag-types.title') }} →</a></p>
                        @if (! $perLocation || \App\Services\AssetTagMigration::pendingCount() > 0)
                            <p><a href="{{ route('settings.asset_tag_migration.index') }}">{{ trans('asset-tag-migration.title') }} →</a></p>
                        @elseif (\App\Services\AssetTagMigration::labelBatches() !== [])
                            <p><a href="{{ route('settings.asset_tag_migration.index') }}">{{ trans('asset-tag-migration.labels_title') }} →</a></p>
                        @endif
                    </div>
                </div>
            </x-box>
        </x-form>
    </x-container>

@stop

@push('js')
    <script nonce="{{ csrf_token() }}">
        document.getElementById('asset_tag_format')?.addEventListener('change', event => {
            const warning = document.getElementById('format-permanent');
            warning.hidden = event.target.value !== 'location';
            warning.querySelector('input').required = ! warning.hidden;
        });
    </script>
@endpush
