@extends('layouts/default')

@section('title')
    {{ trans('asset-batch.title') }}
    @parent
@stop

@section('content')
    <x-container class="col-md-12">
        <x-box class="batch-box">
            <p>{{ trans('asset-batch.intro') }}</p>
            <p class="help-block">{{ trans('asset-batch.people_note') }} <a href="{{ route('hardware.create') }}">{{ trans('general.new_asset') }}</a></p>

            @if ($sites === [])
                <p class="text-warning">{{ trans('asset-batch.no_sites') }}
                    @can('superuser')
                        <a href="{{ route('settings.asset_tag_codes.index') }}">{{ trans('asset-tags.manage_locations') }}</a>
                    @endcan
                </p>
            @else
                <form method="POST" action="{{ route('hardware.batch.store') }}" data-asset-batch data-submit-once="20"
                    data-sites="{{ json_encode($sites) }}" data-global-next="{{ $globalNext }}" data-per-location="{{ $perLocation ? 1 : 0 }}"
                    data-chosen="{{ old('site_id', request('site')) }}"
                    data-summary="{{ trans('asset-batch.summary') }}" data-summary-one="{{ trans('asset-batch.summary_one') }}" data-summary-empty="{{ trans('asset-batch.summary_empty') }}">
                    @csrf
                    <input type="hidden" name="form_id" value="{{ \Illuminate\Support\Str::uuid() }}">
                    <h2 class="tag-codes-heading">{{ trans('asset-batch.where') }}</h2>
                    <div class="batch-place">
                        <div>
                            <label for="batch-state">{{ trans('asset-batch.state') }}</label>
                            <select class="form-control" id="batch-state">
                                <option value="">{{ trans('asset-batch.choose_state') }}</option>
                                @foreach (collect($sites)->unique('state') as $site)
                                    <option value="{{ $site['state'] }}">{{ $site['state'] }} · {{ $site['state_name'] }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label for="batch-site">{{ trans('asset-batch.site') }}</label>
                            <select class="form-control" id="batch-site" name="site_id" required disabled>
                                <option value="">{{ trans('asset-tags.builder_choose_site') }}</option>
                            </select>
                            <x-form.error name="site_id" />
                        </div>
                    </div>

                    <h2 class="tag-codes-heading">{{ trans('asset-batch.what') }}</h2>
                    <div data-batch-rows>
                        @foreach (old('rows', [['quantity' => '', 'type' => '']]) as $index => $row)
                            @include('hardware.partials.batch-row', ['index' => $index, 'row' => $row])
                        @endforeach
                    </div>
                    <x-form.error name="rows" />
                    <x-form.error name="asset_tag" />
                    <button type="button" class="btn btn-default" data-add-batch-row><x-icon type="plus" /> {{ trans('asset-batch.add_row') }}</button>

                    <div class="batch-summary" role="status" aria-live="polite">
                        <strong data-batch-summary>{{ trans('asset-batch.summary_empty') }}</strong>
                        <p class="help-block">{{ trans('asset-batch.summary_note') }}</p>
                    </div>

                    <a class="btn btn-default" href="{{ route('hardware.index') }}">{{ trans('button.cancel') }}</a>
                    <button type="submit" class="btn btn-primary">{{ trans('asset-batch.save') }}</button>
                </form>
                <template id="batch-row">@include('hardware.partials.batch-row', ['index' => '__INDEX__', 'row' => []])</template>
            @endif
        </x-box>
    </x-container>
@stop

@if ($sites !== [])
    @include('partials.submit-once')
    @push('js')
        <script nonce="{{ csrf_token() }}">
            (function () {
                const form = document.querySelector('[data-asset-batch]');
                const sites = JSON.parse(form.dataset.sites);
                const state = form.querySelector('#batch-state');
                const place = form.querySelector('#batch-site');
                const rows = form.querySelector('[data-batch-rows]');
                let next = 1000;

                function listSites(chosen) {
                    const options = sites.filter(site => site.state === state.value);
                    place.length = 1;
                    options.forEach(site => place.add(new Option(site.code + ' · ' + site.name, site.id)));
                    place.disabled = options.length === 0;
                    place.value = chosen || (options.length === 1 ? options[0].id : '');
                }

                function summary() {
                    const site = sites.find(entry => String(entry.id) === place.value);
                    const units = new Map();
                    rows.querySelectorAll('[data-batch-row]').forEach(row => {
                        const quantity = Number(row.querySelector('[data-quantity]').value) || 0;
                        const type = row.querySelector('[data-type]').value;
                        if (quantity > 0 && type) {
                            units.set(type, (units.get(type) || 0) + quantity);
                        }
                    });
                    const total = [...units.values()].reduce((sum, quantity) => sum + quantity, 0);
                    const output = form.querySelector('[data-batch-summary]');
                    if (!site || !total) {
                        output.textContent = form.dataset.summaryEmpty;
                        return;
                    }

                    const perLocation = form.dataset.perLocation === '1';
                    const tag = (number, type) => (perLocation
                        ? [site.state, site.code, type, String(number).padStart(3, '0')]
                        : [site.state, String(number).padStart(3, '0'), type]).join('-');
                    let global = Number(form.dataset.globalNext);
                    const tags = [...units].map(([type, quantity]) => {
                        const start = perLocation ? Number(site.next[type] || 1) : global;
                        global += quantity;
                        return quantity === 1 ? tag(start, type) : tag(start, type) + ' – ' + tag(start + quantity - 1, type);
                    });
                    output.textContent = (total === 1 ? form.dataset.summaryOne : form.dataset.summary)
                        .replace(':count', total)
                        .replace(':tags', tags.join(', '));
                }

                function syncRemove() {
                    const buttons = rows.querySelectorAll('[data-remove-batch-row]');
                    buttons.forEach(button => button.hidden = buttons.length === 1);
                }

                form.querySelector('[data-add-batch-row]').addEventListener('click', () => {
                    const holder = document.createElement('div');
                    holder.innerHTML = document.getElementById('batch-row').innerHTML.replaceAll('__INDEX__', next++);
                    const row = holder.firstElementChild;
                    rows.append(row);
                    row.querySelector('[data-quantity]').focus();
                    syncRemove();
                });
                rows.addEventListener('click', event => {
                    if (event.target.closest('[data-remove-batch-row]')) {
                        event.target.closest('[data-batch-row]').remove();
                        syncRemove();
                        summary();
                    }
                });
                state.addEventListener('change', () => { listSites(); summary(); });
                form.addEventListener('input', summary);
                form.addEventListener('change', summary);

                const chosen = sites.find(site => String(site.id) === form.dataset.chosen);
                state.value = chosen ? chosen.state : (state.options.length === 2 ? state.options[1].value : '');
                listSites(chosen && chosen.id);
                syncRemove();
                summary();
            })();
        </script>
    @endpush
@endif
