@extends('layouts/default')

@section('title')
    {{ trans('asset-tag-migration.title') }}
    @parent
@stop

@section('content')
    <x-container class="col-md-10 col-md-offset-1">
        <x-box>
            <x-slot:header>
                <x-icon type="asset-tags"/> {{ trans('asset-tag-migration.title') }}
            </x-slot:header>

            <p>{{ trans('asset-tag-migration.intro') }}</p>
            <p class="callout callout-info">{{ trans('asset-tag-migration.safe') }}</p>

            @if ($groups === [])
                <p>{{ trans('asset-tag-migration.nothing_left') }}</p>
            @elseif ($sites->isEmpty())
                <p><a class="btn btn-theme" href="{{ route('settings.asset_tag_codes.index') }}">{{ trans('asset-tag-migration.no_sites') }}</a></p>
            @else
                <form method="POST" action="{{ route('settings.asset_tag_migration.preview') }}">
                    @csrf
                    <h2 class="tag-codes-heading">{{ trans('asset-tag-migration.step_locations') }}</h2>
                    <p class="help-block">{{ trans('asset-tag-migration.step_locations_help') }}</p>
                    <div class="table-responsive">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th scope="col">{{ trans('asset-tag-migration.location') }}</th>
                                    <th scope="col">{{ trans('asset-tag-migration.old_prefix') }}</th>
                                    <th scope="col">{{ trans('asset-tag-migration.items') }}</th>
                                    <th scope="col">{{ trans('asset-tag-migration.example') }}</th>
                                    <th scope="col">{{ trans('asset-tag-migration.new_code') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($groups as $index => $group)
                                    @php($chosen = old("groups.$index.key") === $group['key'] ? old("groups.$index.site") : $group['suggested'])
                                    <tr>
                                        <td>{{ $group['location'] ?? trans('asset-tag-migration.no_location') }}</td>
                                        <td><code>{{ $group['prefix'] }}</code></td>
                                        <td>{{ $group['count'] }}</td>
                                        <td><code>{{ $group['example'] }}</code></td>
                                        <td>
                                            <input type="hidden" name="groups[{{ $index }}][key]" value="{{ $group['key'] }}">
                                            <select class="form-control" name="groups[{{ $index }}][site]" aria-label="{{ trans('asset-tag-migration.new_code') }}">
                                                <option value="">{{ trans('asset-tag-migration.keep_tags') }}</option>
                                                @foreach ($sites as $site)
                                                    <option value="{{ $site->id }}" @selected((int) $chosen === $site->id)>{{ $site->prefix() }} · {{ $site->name() }}</option>
                                                @endforeach
                                            </select>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    <h2 class="tag-codes-heading">{{ trans('asset-tag-migration.step_numbering') }}</h2>
                    @foreach (['keep', 'restart'] as $option)
                        <label class="tag-migration-option">
                            <input type="radio" name="numbering" value="{{ $option }}" @checked(old('numbering', 'keep') === $option)>
                            <span>
                                <strong>{{ trans('asset-tag-migration.'.$option) }}</strong>
                                <small>{{ trans('asset-tag-migration.'.$option.'_help') }}</small>
                            </span>
                        </label>
                    @endforeach
                    <p class="help-block">{{ trans('asset-tag-migration.suffix_help') }}</p>

                    <button type="submit" class="btn btn-theme">{{ trans('asset-tag-migration.preview') }}</button>
                </form>
            @endif
        </x-box>

        @if ($labelBatches !== [])
            <x-box :header="trans('asset-tag-migration.labels_title')">
                <p>{{ trans('asset-tag-migration.labels_help') }}</p>
                @foreach ($labelBatches as $batch)
                    <form method="POST" action="{{ route('hardware.bulkedit.show') }}" target="_blank" class="tag-label-batch">
                        @csrf
                        <input type="hidden" name="bulk_actions" value="labels">
                        @foreach ($batch['ids'] as $id)
                            <input type="hidden" name="ids[]" value="{{ $id }}">
                        @endforeach
                        <button type="submit" class="btn btn-default">
                            <code>{{ $batch['place'] ?: 'XX' }}</code> {{ trans('asset-tag-migration.print_labels', ['count' => count($batch['ids'])]) }}
                        </button>
                    </form>
                @endforeach
            </x-box>
        @endif
    </x-container>
@stop
