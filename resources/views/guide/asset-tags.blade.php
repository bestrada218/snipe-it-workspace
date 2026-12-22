@extends('layouts/default')

@section('title', trans('asset-tags.title'))

@php
    $perLocation = \App\Services\AssetTagSequence::usesLocations();
    $sites = \App\Services\AssetTagCodes::offered();
@endphp

@section('content')
    <x-container>
        <x-box :header="trans('asset-tags.format')">
            <p><code class="tag-format">XX-LL-KKK-PP</code></p>
            @include('guide.asset-tag-parts', ['parts' => trans('asset-tags.location_parts')])
            <ul>
                <li><code>CA-NC-001-LP</code> — {{ trans('asset-tags.location_example') }}</li>
                <li><code>CA-SJ-001-AP</code> — {{ trans('asset-tags.location_example_same_number') }}</li>
            </ul>
            <p>{{ trans('asset-tags.location_moves') }}</p>
        </x-box>

        @can('superuser')
            <x-box :header="trans('asset-tags.steps_title')" id="migration">
                @include('settings.partials.tag-migration-steps')
            </x-box>
        @elseif (! $perLocation)
            <x-box :header="trans('asset-tags.steps_title')" id="migration">
                <p>{{ trans('asset-tags.ask_admin') }}</p>
            </x-box>
        @endcan

        <x-box :header="trans('asset-tags.codes_title')">
            <h3 class="tag-codes-heading">{{ trans('asset-tags.codes_sites') }}</h3>
            @forelse ($sites as $site)
                <span class="csv-code"><code>{{ $site->scope() }}</code> {{ $site->name() }}</span>
            @empty
                <p class="cell-empty">{{ trans('asset-tags.codes_none') }}</p>
            @endforelse
            <h3 class="tag-codes-heading">{{ trans('asset-tags.codes_types') }}</h3>
            @foreach (\App\Services\AssetTagTypes::all() as $type)
                <span class="csv-code"><code>{{ $type['code'] }}</code> {{ $type['name'] }}</span>
            @endforeach
        </x-box>

        <x-box :header="trans('asset-tags.old_format')">
            <p><code class="tag-format">XX-KKK-PP[-TTT]</code></p>
            <p>{{ trans('asset-tags.old_format_help') }} {{ trans('asset-tags.optional') }}</p>
            @include('guide.asset-tag-parts', ['parts' => \Illuminate\Support\Arr::except(trans('asset-tags.parts'), 'PP')])
            <ul>
                <li><code>HQ-001-LP-W11</code> — {{ trans('asset-tags.laptop_example') }}</li>
                <li><code>HQ-006-HS</code> — {{ trans('asset-tags.accessory_example') }}</li>
            </ul>
        </x-box>
    </x-container>
@stop
