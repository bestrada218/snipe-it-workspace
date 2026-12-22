@extends('layouts/default')

@section('title', trans('asset-tags.title'))

@php
    $perLocation = \App\Services\AssetTagSequence::usesLocations();
    $suggested = \App\Services\AssetTagMigration::isSuggested();
    // Without the suggestion, an installation only needs the format it uses.
    $showNew = $perLocation || $suggested;
    $sites = \App\Services\AssetTagCodes::offered();
@endphp

@section('content')
    <x-container>
        @if ($showNew)
            <x-box :header="trans('asset-tags.format')">
                <p><code class="tag-format">XX-LL-PP-KKK</code></p>
                @include('guide.asset-tag-parts', ['parts' => trans('asset-tags.location_parts')])
                <h3 class="tag-codes-heading">{{ trans('asset-tags.examples') }}</h3>
                <dl class="tag-examples">
                    <dt><code>CA-NC-LP-001</code></dt>
                    <dd>{{ trans('asset-tags.location_example') }}</dd>
                    <dt><code>CA-NC-AP-001</code></dt>
                    <dd>{{ trans('asset-tags.location_example_same_number') }}</dd>
                </dl>
                <p class="callout callout-info">{{ trans('asset-tags.location_moves') }}</p>
            </x-box>
        @else
            @include('guide.asset-tag-previous-format', ['title' => trans('asset-tags.format')])
        @endif

        @if ($suggested)
            <x-box :header="trans('asset-tags.steps_title')" id="migration">
                @can('superuser')
                    @include('settings.partials.tag-migration-steps')
                @else
                    <p>{{ trans('asset-tags.ask_admin') }}</p>
                @endcan
            </x-box>
        @endif

        <x-box :header="trans('asset-tags.codes_title')">
            @if ($showNew)
                <h3 class="tag-codes-heading">{{ trans('asset-tags.codes_sites') }}</h3>
                @forelse ($sites as $site)
                    <span class="csv-code"><code>{{ $site->prefix() }}</code> {{ $site->name() }}</span>
                @empty
                    <p class="cell-empty">{{ trans('asset-tags.codes_none') }}
                        @can('superuser')
                            <a href="{{ route('settings.asset_tag_codes.index') }}">{{ trans('asset-tags.step_codes_action') }}</a>
                        @endcan
                    </p>
                @endforelse
            @endif
            <h3 class="tag-codes-heading">{{ trans('asset-tags.codes_types') }}</h3>
            @foreach (\App\Services\AssetTagTypes::all() as $type)
                <span class="csv-code"><code>{{ $type['code'] }}</code> {{ $type['name'] }}</span>
            @endforeach
        </x-box>

        {{-- After the move, only while some items still have an old tag. --}}
        @if ($suggested || ($perLocation && \App\Services\AssetTagMigration::pendingCount() > 0))
            @include('guide.asset-tag-previous-format', ['title' => trans('asset-tags.old_format'), 'intro' => trans('asset-tags.old_format_help')])
        @endif
    </x-container>
@stop
