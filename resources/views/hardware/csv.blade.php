@extends('layouts/default')

@section('title')
    {{ trans('asset-csv.title') }}
    @parent
@stop

@section('content')
    <x-container class="col-md-12">
        <x-box class="csv-box">
            <p>{{ trans('asset-csv.intro') }}</p>

            @if ($sites->isEmpty())
                <p class="text-warning">{{ trans('asset-csv.no_sites') }}
                    @can('superuser')
                        <a href="{{ route('settings.asset_tag_codes.index') }}">{{ trans('asset-tags.manage_locations') }}</a>
                    @endcan
                </p>
            @else
                <h2 class="tag-codes-heading">{{ trans('asset-csv.step_template') }}</h2>
                <p class="help-block">{{ trans('asset-csv.step_template_help') }}</p>
                <a class="btn btn-default" href="{{ route('hardware.csv.template') }}"><x-icon type="download" /> {{ trans('asset-csv.download') }}</a>

                <h2 class="tag-codes-heading">{{ trans('asset-csv.step_upload') }}</h2>
                <p class="help-block">{{ trans('asset-csv.step_upload_help') }}</p>
                <form method="POST" action="{{ route('hardware.csv.upload') }}" enctype="multipart/form-data">
                    @csrf
                    <label class="sr-only" for="csv-file">{{ trans('asset-csv.file') }}</label>
                    <div class="csv-upload">
                        <input class="form-control" type="file" id="csv-file" name="file" accept=".csv,text/csv" required>
                        <button type="submit" class="btn btn-primary">{{ trans('asset-csv.check') }}</button>
                    </div>
                    <x-form.error name="file" />
                </form>

                <h2 class="tag-codes-heading">{{ trans('asset-csv.columns_title') }}</h2>
                <div class="table-responsive">
                    <table class="table">
                        <thead>
                            <tr>
                                <th scope="col">{{ trans('asset-csv.column') }}</th>
                                <th scope="col"><span class="sr-only">{{ trans('asset-csv.required') }}</span></th>
                                <th scope="col">{{ trans('asset-csv.what_to_write') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach (\App\Services\AssetCsvImport::COLUMNS as $column => $required)
                                <tr>
                                    <th scope="row">{{ trans('asset-csv.columns.'.$column) }}</th>
                                    <td><span class="status-pill {{ $required ? 'tone-warn' : '' }}">{{ trans($required ? 'asset-csv.required' : 'asset-csv.optional') }}</span></td>
                                    <td>{{ trans('asset-csv.help.'.$column) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <h2 class="tag-codes-heading">{{ trans('asset-csv.codes_title') }}</h2>
                <p>
                    @foreach ($sites as $site)
                        <span class="csv-code"><code>{{ $site->state->code }}</code> <code>{{ $site->code }}</code> {{ $site->name() }}</span>
                    @endforeach
                </p>
                <p>
                    @foreach ($types as $type)
                        <span class="csv-code"><code>{{ $type['code'] }}</code> {{ $type['name'] }}</span>
                    @endforeach
                </p>
            @endif
        </x-box>
    </x-container>
@stop
