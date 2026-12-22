@extends('layouts/default')

@section('title')
    {{ trans('asset-tag-codes.title') }}
    @parent
@stop

@php
    $stateRows = old('states', $states->map(fn ($state) => ['id' => $state->id, 'code' => $state->code, 'name' => $state->name, 'active' => $state->active, 'locked' => $state->sites_count > 0])->all());
    $siteRows = old('sites', $sites->map(fn ($site) => ['id' => $site->id, 'state' => $site->state->code, 'code' => $site->code, 'name' => $site->name(), 'active' => $site->active])->all());
    $savedScopes = $sites->mapWithKeys(fn ($site) => [$site->id => $site->prefix()]);
    $lockedStates = $states->where('sites_count', '>', 0)->pluck('id')->all();
@endphp

@section('content')
    <x-container class="col-md-10 col-md-offset-1">
        <x-form route="{{ route('settings.asset_tag_codes.save') }}" id="asset-tag-codes" data-confirm="{{ trans('asset-tag-codes.confirm_rename') }}">
            <x-box>
                <x-slot:header>
                    <x-icon type="asset-tags"/> {{ trans('asset-tag-codes.title') }}
                </x-slot:header>

                <p>{{ trans('asset-tag-codes.intro') }}</p>
                <p class="callout callout-warning tag-types-warning">{{ trans('asset-tag-codes.rename_warning') }}</p>

                @foreach (['states' => $stateRows, 'sites' => $siteRows] as $list => $rows)
                    <h2 class="tag-codes-heading">{{ trans('asset-tag-codes.'.$list) }}</h2>
                    <div class="table-responsive">
                        <table class="table tag-types-table">
                            <thead>
                                <tr>
                                    @if ($list === 'sites')
                                        <th scope="col">{{ trans('asset-tag-codes.state') }}</th>
                                    @endif
                                    <th scope="col">{{ trans('asset-tag-codes.'.($list === 'sites' ? 'site_name' : 'state_name')) }}</th>
                                    <th scope="col">{{ trans('asset-tag-codes.code') }}</th>
                                    @if ($list === 'sites')
                                        <th scope="col">{{ trans('asset-tag-codes.example') }}</th>
                                        <th scope="col">{{ trans('asset-tag-codes.in_use_column') }}</th>
                                    @endif
                                    <th scope="col">{{ trans('asset-tag-codes.active') }}</th>
                                    <th scope="col">{{ trans('asset-tag-codes.remove') }}</th>
                                </tr>
                            </thead>
                            <tbody data-code-rows="{{ $list }}">
                                @foreach ($rows as $index => $row)
                                    @include('settings.partials.asset-tag-code-row', [
                                        'list' => $list,
                                        'index' => $index,
                                        'row' => $row,
                                        'count' => $list === 'sites' ? ($usage[$savedScopes[$row['id'] ?? 0] ?? ''] ?? 0) : 0,
                                        'locked' => $list === 'states' && in_array((int) ($row['id'] ?? 0), $lockedStates, true),
                                    ])
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <button type="button" class="btn btn-default" data-add-code="{{ $list }}">
                        <x-icon type="plus" /> {{ trans('asset-tag-codes.'.($list === 'sites' ? 'add_site' : 'add_state')) }}
                    </button>
                    @if ($list === 'sites')
                        <p class="help-block">{{ trans('asset-tag-codes.site_name_help') }}</p>
                        <p class="help-block">{{ trans('asset-tag-codes.site_code_help') }}</p>
                        <p class="help-block">{{ trans('asset-tag-codes.active_help') }}</p>
                    @else
                        <p class="help-block">{{ trans('asset-tag-codes.state_code_help') }}</p>
                    @endif
                @endforeach

                <datalist id="known-locations">
                    @foreach ($locations as $name)
                        <option value="{{ $name }}"></option>
                    @endforeach
                </datalist>
            </x-box>
        </x-form>
    </x-container>

    @foreach (['states', 'sites'] as $list)
        <template data-code-template="{{ $list }}">
            @include('settings.partials.asset-tag-code-row', ['list' => $list, 'index' => '__INDEX__', 'row' => ['active' => true], 'count' => 0, 'locked' => false])
        </template>
    @endforeach
@stop

@push('js')
    <script nonce="{{ csrf_token() }}">
        (function () {
            const form = document.getElementById('asset-tag-codes');
            const body = list => form.querySelector('[data-code-rows="' + list + '"]');
            let next = 10000;

            // The state list of every location follows the states typed above,
            // saved or not. A row keeps its state when that state's code changes.
            function syncStates() {
                const states = [...body('states').rows].map(row => ({
                    key: row.dataset.row,
                    code: row.querySelector('[data-code]').value,
                    name: row.querySelector('[data-name]').value,
                    removed: row.querySelector('[data-remove]')?.checked,
                })).filter(state => /^[A-Z]{2}$/.test(state.code) && !state.removed);

                body('sites').querySelectorAll('[data-state]').forEach(select => {
                    const chosen = states.find(state => state.key === select.dataset.key)
                        || states.find(state => state.code === (select.value || select.dataset.selected));
                    select.length = 1;
                    states.forEach(state => select.add(new Option(state.code + (state.name ? ' · ' + state.name : ''), state.code)));
                    select.value = chosen ? chosen.code : '';
                    select.dataset.key = chosen ? chosen.key : '';
                    example(select.closest('tr'));
                });
            }

            function example(row) {
                const state = row.querySelector('[data-state]').value;
                const code = row.querySelector('[data-code]').value;
                row.querySelector('[data-example]').textContent = state && code ? state + '-' + code + '-001-LP' : '—';
            }

            form.addEventListener('click', event => {
                const add = event.target.closest('[data-add-code]');
                if (add) {
                    const list = add.dataset.addCode;
                    const template = document.querySelector('[data-code-template="' + list + '"]');
                    const holder = document.createElement('tbody');
                    holder.innerHTML = template.innerHTML.replaceAll('__INDEX__', next++);
                    const row = holder.querySelector('tr');
                    body(list).appendChild(row);
                    syncStates();
                    row.querySelector('select, input:not([type=hidden])').focus();
                }

                const discard = event.target.closest('[data-discard-code]');
                if (discard) {
                    discard.closest('tr').remove();
                    syncStates();
                }
            });

            form.addEventListener('input', event => {
                if (event.target.matches('[data-code]')) {
                    // Letters only; accents become the plain letter.
                    const limit = event.target.closest('[data-code-rows]').dataset.codeRows === 'states' ? 2 : undefined;
                    event.target.value = event.target.value.normalize('NFD').toUpperCase().replace(/[^A-Z]/g, '').slice(0, limit);
                }
            });

            form.addEventListener('change', event => {
                if (event.target.matches('[data-state]')) {
                    event.target.dataset.key = '';
                }
                syncStates();
            });
            form.addEventListener('input', syncStates);

            form.addEventListener('submit', event => {
                const affected = [...body('sites').rows].reduce((total, row) => {
                    const now = row.querySelector('[data-state]').value + '-' + row.querySelector('[data-code]').value;
                    return row.dataset.saved && row.dataset.saved !== now ? total + Number(row.dataset.count) : total;
                }, 0);
                if (affected > 0 && !window.confirm(form.dataset.confirm.replace(':count', affected))) {
                    event.preventDefault();
                    event.stopImmediatePropagation();
                }
            }, true);

            syncStates();
        })();
    </script>
@endpush
