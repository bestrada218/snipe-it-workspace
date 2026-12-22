@extends('layouts/default')

@php($limit = 1000)

@section('title')
    {{ trans('asset-tag-migration.preview') }}
    @parent
@stop

@section('content')
    <x-container class="col-md-10 col-md-offset-1">
        <x-box :header="trans('asset-tag-migration.preview')">
            <p><strong>{{ trans_choice('asset-tag-migration.preview_intro', count($plan['changes']), ['count' => count($plan['changes'])]) }}</strong>
                {{ trans_choice('asset-tag-migration.skipped', $plan['skipped'], ['count' => $plan['skipped']]) }}</p>
            <p class="callout callout-info">{{ trans('asset-tag-migration.safe') }}</p>
            <p class="callout callout-warning">{{ trans('asset-tag-migration.permanent') }}</p>

            <form method="POST" action="{{ route('settings.asset_tag_migration.store') }}" data-tag-migration data-running="{{ trans('asset-tag-migration.running') }}">
                @csrf
                <input type="hidden" name="numbering" value="{{ $numbering }}">
                <input type="hidden" name="fingerprint" value="{{ $plan['fingerprint'] }}">
                @foreach ($assignments as $key => $site)
                    <input type="hidden" name="groups[{{ $loop->index }}][key]" value="{{ $key }}">
                    <input type="hidden" name="groups[{{ $loop->index }}][site]" value="{{ $site }}">
                @endforeach
                <label class="tag-migration-option">
                    <input type="checkbox" name="confirm_permanent" value="1" required>
                    <span>{{ trans('asset-tag-migration.confirm_permanent') }}</span>
                </label>
                <a class="btn btn-default" href="{{ route('settings.asset_tag_migration.index') }}">{{ trans('asset-tag-migration.back') }}</a>
                <button type="submit" class="btn btn-theme">{{ trans('asset-tag-migration.run') }}</button>
            </form>

            @if (count($plan['changes']) > $limit)
                <p class="help-block">{{ trans('asset-tag-migration.preview_limit', ['limit' => $limit]) }}</p>
            @endif
            <div class="table-responsive tag-migration-preview">
                <table class="table table-striped">
                    <thead>
                        <tr>
                            <th scope="col">{{ trans('asset-tag-migration.current_tag') }}</th>
                            <th scope="col">{{ trans('asset-tag-migration.new_tag') }}</th>
                            <th scope="col">{{ trans('asset-tag-migration.item') }}</th>
                            <th scope="col">{{ trans('asset-tag-migration.operating_system') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach (array_slice($plan['changes'], 0, $limit) as $change)
                            <tr>
                                <td><code>{{ $change['old'] }}</code></td>
                                <td><code>{{ $change['new'] }}</code></td>
                                <td>{{ $change['name'] }}</td>
                                <td>{{ $change['values']['operating_system'] ?? '' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-box>
    </x-container>
@stop

@push('js')
    <script nonce="{{ csrf_token() }}">
        document.querySelector('[data-tag-migration]').addEventListener('submit', event => {
            const button = event.target.querySelector('button[type=submit]');
            button.disabled = true;
            button.textContent = event.target.dataset.running;
        });
    </script>
@endpush
