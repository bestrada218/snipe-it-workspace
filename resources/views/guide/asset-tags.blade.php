@extends('layouts/default')

@section('title', trans('asset-tags.title'))

@php($perLocation = \App\Services\AssetTagSequence::usesLocations())

@section('content')
    <x-container>
        @if ($perLocation)
            <x-box :header="trans('asset-tags.format')">
                <p><code>XX-LL-KKK-PP</code></p>
                @include('guide.asset-tag-parts', ['parts' => trans('asset-tags.location_parts')])
                <p>{{ trans('asset-tags.location_moves') }}</p>
            </x-box>

            <x-box :header="trans('asset-tags.examples')">
                <ul>
                    <li><code>CA-NC-001-LP</code> — {{ trans('asset-tags.location_example') }}</li>
                    <li><code>CA-SJ-001-AP</code> — {{ trans('asset-tags.location_example_same_number') }}</li>
                </ul>
            </x-box>
        @endif

        <x-box :header="trans($perLocation ? 'asset-tags.old_format' : 'asset-tags.format')">
            <p><code>XX-KKK-PP[-TTT]</code></p>
            @if ($perLocation)
                <p>{{ trans('asset-tags.old_format_help') }}</p>
            @endif
            <p>{{ trans('asset-tags.optional') }}</p>
            @include('guide.asset-tag-parts', ['parts' => trans('asset-tags.parts')])
        </x-box>

        @if (! $perLocation)
            <x-box :header="trans('asset-tags.examples')">
                <ul>
                    <li><code>HQ-001-LP-W11</code> — {{ trans('asset-tags.laptop_example') }}</li>
                    <li><code>HQ-003-DT-LNX</code> — {{ trans('asset-tags.desktop_example') }}</li>
                    <li><code>HQ-006-HS</code> — {{ trans('asset-tags.accessory_example') }}</li>
                </ul>
                <p>{{ trans('asset-tags.storage') }}</p>
            </x-box>
        @endif
    </x-container>
@stop
