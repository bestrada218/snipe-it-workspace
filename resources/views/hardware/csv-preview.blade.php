@extends('layouts/default')

@section('title')
    {{ trans('asset-csv.preview_title') }}
    @parent
@stop

@php
    $add = $counts['add'] ?? 0;
    $duplicate = $counts['duplicate'] ?? 0;
    $error = $counts['error'] ?? 0;
@endphp

@section('content')
    <x-container class="col-md-12">
        <x-box>
            <ul class="csv-counts">
                <li><span class="status-pill tone-ok">{{ trans_choice('asset-csv.will_add', $add, ['count' => $add]) }}</span></li>
                @if ($duplicate)
                    <li><span class="status-pill tone-warn">{{ trans_choice('asset-csv.will_skip', $duplicate, ['count' => $duplicate]) }}</span></li>
                @endif
                @if ($error)
                    <li><span class="status-pill tone-crit">{{ trans_choice('asset-csv.has_errors', $error, ['count' => $error]) }}</span></li>
                @endif
            </ul>

            @if ($creates->isNotEmpty())
                <p><strong>{{ trans('asset-csv.will_create') }}</strong> {{ $creates->implode(' · ') }}</p>
            @endif

            <div class="csv-actions">
                @if ($add)
                    <form method="POST" action="{{ route('hardware.csv.store', $token) }}" data-submit-once="60">
                        @csrf
                        <button type="submit" class="btn btn-primary">{{ trans_choice('asset-csv.confirm', $add, ['count' => $add]) }}</button>
                    </form>
                @endif
                @if ($duplicate + $error)
                    <a class="btn btn-default" href="{{ route('hardware.csv.left_out', $token) }}"><x-icon type="download" /> {{ trans('asset-csv.download_left_out') }}</a>
                @endif
                <a class="btn btn-default" href="{{ route('hardware.csv.create') }}">{{ trans('asset-csv.other_file') }}</a>
            </div>

            <div class="table-responsive">
                <table class="table">
                    <thead>
                        <tr>
                            <th scope="col">{{ trans('asset-csv.line') }}</th>
                            <th scope="col">{{ trans('asset-csv.result') }}</th>
                            <th scope="col">{{ trans('asset-csv.columns.asset_tag') }}</th>
                            <th scope="col">{{ trans('asset-csv.columns.model') }}</th>
                            <th scope="col">{{ trans('asset-csv.columns.serial') }}</th>
                            <th scope="col">{{ trans('asset-csv.columns.location') }}</th>
                            <th scope="col">{{ trans('asset-csv.reason') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        {{-- What needs attention goes first. --}}
                        @foreach ($results->sortBy(fn ($item) => ['error' => 0, 'duplicate' => 1, 'add' => 2][$item['result']]) as $item)
                            <tr>
                                <td>{{ $item['line'] }}</td>
                                <td><span class="status-pill tone-{{ ['add' => 'ok', 'duplicate' => 'warn', 'error' => 'crit'][$item['result']] }}">{{ trans('asset-csv.results.'.$item['result']) }}</span></td>
                                <td><span class="cell-code">{{ $item['tag'] }}</span></td>
                                <td>{{ $item['row']['model'] }}</td>
                                <td><span class="cell-code">{{ $item['row']['serial'] }}</span></td>
                                <td>{{ $item['row']['state'] }} · {{ $item['row']['location'] }}</td>
                                <td>{{ implode(' ', $item['reasons']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-box>
    </x-container>
@stop

@include('partials.submit-once')
