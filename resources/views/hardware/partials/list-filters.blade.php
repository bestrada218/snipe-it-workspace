{{-- Filters of the asset list. They live in the URL, so a filtered list can be
     shared or bookmarked, and the status tabs keep them. --}}
@php
    $statusLabels = \App\Models\Statuslabel::orderBy('name')->get(['id', 'name', 'deployable', 'pending', 'archived']);
    $chosenLocations = $filters['locations'] === [] ? collect() : \App\Models\Location::whereIn('id', $filters['locations'])->orderBy('name')->get(['id', 'name']);
    $keep = array_filter(request()->only(['status_type', 'status_id', 'company_id', 'order_number', 'inventory_view', 'pending_details']), 'is_scalar');
    $current = array_filter([
        'states' => $filters['states'],
        'locations' => $filters['locations'],
        'past_eol' => $filters['past_eol'] ? 1 : null,
        'include_fixed' => $filters['include_fixed'] ? 1 : null,
    ]);
    $link = fn (array $changes) => route('hardware.index', array_filter(array_merge($keep, $current, $changes)));

    $tags = [];
    foreach ($filters['states'] as $state) {
        $name = $state === 'assigned' ? trans('asset-list.assigned') : $statusLabels->firstWhere('id', (int) $state)?->name;
        $tags[] = [$name ?? $state, $link(['states' => array_values(array_diff($filters['states'], [$state]))])];
    }
    foreach ($chosenLocations as $location) {
        $tags[] = [$location->name, $link(['locations' => array_values(array_diff($filters['locations'], [$location->id]))])];
    }
    if ($filters['past_eol']) {
        $tags[] = [trans('general.past_eol'), $link(['past_eol' => null])];
    }
@endphp

<div class="asset-filters" data-asset-filters>
    <div class="asset-filters-buttons" data-asset-filter-buttons>
        <button type="button" class="btn btn-default" data-toggle-filters aria-expanded="false" aria-controls="asset-filter-panel">
            <i class="fas fa-sliders-h" aria-hidden="true"></i> {{ trans('asset-list.filters') }}
            @if ($tags !== [])
                <span class="asset-filters-count">{{ count($tags) }}</span>
            @endif
        </button>
        @if ($filters['can_include_fixed'])
            <a class="asset-switch" role="switch" aria-checked="{{ $filters['include_fixed'] ? 'true' : 'false' }}" href="{{ $link(['include_fixed' => $filters['include_fixed'] ? null : 1]) }}" data-tooltip="true" title="{{ trans('asset-list.include_fixed_help') }}">
                <span class="asset-switch-track" aria-hidden="true"></span> {{ trans('asset-list.include_fixed') }}
            </a>
        @endif
    </div>

    <form method="GET" action="{{ route('hardware.index') }}" id="asset-filter-panel" class="asset-filter-panel" hidden>
        @foreach ($keep as $name => $value)
            <input type="hidden" name="{{ $name }}" value="{{ $value }}">
        @endforeach
        @if ($filters['include_fixed'])
            <input type="hidden" name="include_fixed" value="1">
        @endif

        <div class="asset-filter-fields">
            <div>
                <label for="filter-states">{{ trans('asset-list.filter_states') }}</label>
                <select id="filter-states" name="states[]" multiple class="select2" style="width: 100%" data-placeholder="{{ trans('asset-list.filter_states_placeholder') }}">
                    <option value="assigned" @selected(in_array('assigned', $filters['states'], true))>{{ trans('asset-list.assigned') }}</option>
                    @foreach ($statusLabels as $label)
                        <option value="{{ $label->id }}" @selected(in_array((string) $label->id, $filters['states'], true))>{{ $label->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="filter-locations">{{ trans('asset-list.filter_locations') }}</label>
                <select id="filter-locations" name="locations[]" multiple class="js-data-ajax" style="width: 100%" data-endpoint="locations" data-placeholder="{{ trans('asset-list.filter_locations_placeholder') }}">
                    @foreach ($chosenLocations as $location)
                        <option value="{{ $location->id }}" selected>{{ $location->name }}</option>
                    @endforeach
                </select>
                <p class="help-block">{{ trans('asset-list.filter_locations_help') }}</p>
            </div>
        </div>
        <label class="asset-filter-check">
            <input type="checkbox" name="past_eol" value="1" @checked($filters['past_eol'])>
            <span>{{ trans('asset-list.past_eol') }}</span>
        </label>
        <div class="asset-filter-actions">
            <button type="submit" class="btn btn-primary">{{ trans('asset-list.apply') }}</button>
            <a class="btn btn-default" href="{{ route('hardware.index', $keep + ($filters['include_fixed'] ? ['include_fixed' => 1] : [])) }}">{{ trans('asset-list.clear') }}</a>
        </div>
    </form>

    @if ($tags !== [])
        <div class="asset-filter-tags">
            @foreach ($tags as [$name, $remove])
                <a class="asset-filter-tag" href="{{ $remove }}" aria-label="{{ trans('asset-list.remove_filter', ['name' => $name]) }}">{{ $name }} <i class="fas fa-times" aria-hidden="true"></i></a>
            @endforeach
        </div>
    @endif
</div>

@push('js')
    <script nonce="{{ csrf_token() }}">
        (function () {
            const filters = document.querySelector('[data-asset-filters]');
            const panel = document.getElementById('asset-filter-panel');
            const toggle = filters.querySelector('[data-toggle-filters]');
            toggle.addEventListener('click', () => {
                panel.hidden = !panel.hidden;
                toggle.setAttribute('aria-expanded', String(!panel.hidden));
            });

            // The buttons sit beside the table's own search box.
            $(function () {
                const place = () => {
                    const search = document.querySelector('#assets-list .fixed-table-toolbar > .search');
                    if (search) {
                        search.after(filters.querySelector('[data-asset-filter-buttons]') || document.querySelector('[data-asset-filter-buttons]'));
                    }
                };
                $('#assetsListingTable').on('post-body.bs.table', place);
                place();
            });
        })();
    </script>
@endpush
