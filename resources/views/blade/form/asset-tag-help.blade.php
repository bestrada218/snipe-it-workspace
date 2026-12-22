@props(['id' => 'asset_tag-help', 'target' => 'asset_tag'])

@php
    $perLocation = \App\Services\AssetTagSequence::usesLocations();
    $sites = $perLocation ? \App\Services\AssetTagCodes::builderSites() : [];
    $nextSequence = $perLocation ? null : \App\Services\AssetTagSequence::next();
    $types = \App\Services\AssetTagTypes::all();
    $suffixCodes = implode(',', \App\Services\AssetTagTypes::suffixCodes());
@endphp

<div class="help-block" id="{{ $id }}">
    @if (! $perLocation)
        <p>{{ \App\Services\AssetTagSequence::hint() }}</p>
    @endif
    <p>
        <code>{{ $perLocation ? 'XX-LL-PP-KKK' : 'XX-KKK-PP[-TTT]' }}</code>
        <span>{{ trans($perLocation ? 'asset-tags.location_quick_structure' : 'asset-tags.quick_structure') }}</span>
        <a href="{{ route('guide.asset-tags') }}" target="_blank" rel="noopener">{{ trans('asset-tags.full_guide') }}</a>
    </p>

    @if ($perLocation && $sites === [])
        <p class="text-warning">
            {{ trans('asset-tags.no_locations') }}
            @can('superuser')
                <a href="{{ route('settings.asset_tag_codes.index') }}">{{ trans('asset-tags.manage_locations') }}</a>
            @endcan
        </p>
    @elseif ($perLocation || $nextSequence !== null)
        {{-- The tag field only shows what the builder makes. The number is a
             preview: if someone saves it first, this item gets the next free
             one on save (AssetTagSequence::takeNextFree). --}}
        <fieldset class="tag-builder" data-tag-builder data-target="{{ $target }}"
            @if ($perLocation) data-sites="{{ json_encode($sites) }}" @else data-sequence="{{ $nextSequence }}" @endif
            data-placeholder="{{ trans('asset-tags.builder_placeholder') }}"
            data-suffix-types="{{ $suffixCodes }}">
            <legend>{{ trans('asset-tags.builder_title') }}</legend>
            <input type="hidden" name="asset_tag_from_builder" value="1">
            <div class="tag-builder-parts">
                @if ($perLocation)
                    <label>
                        <span>{{ trans('asset-tags.builder_state') }}</span>
                        <select class="form-control" data-part="prefix">
                            <option value="">{{ trans('asset-tags.builder_choose_state') }}</option>
                            @foreach (collect($sites)->unique('state') as $site)
                                <option value="{{ $site['state'] }}">{{ $site['state'] }} · {{ $site['state_name'] }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label>
                        <span>{{ trans('asset-tags.builder_site') }}</span>
                        <select class="form-control" data-part="site" disabled>
                            <option value="">{{ trans('asset-tags.builder_choose_site') }}</option>
                        </select>
                        @can('superuser')
                            <a class="tag-builder-note" href="{{ route('settings.asset_tag_codes.index') }}" target="_blank" rel="noopener">{{ trans('asset-tags.manage_locations') }}</a>
                        @endcan
                    </label>
                @else
                    <label>
                        <span>{{ trans('asset-tags.builder_prefix') }}</span>
                        <input type="text" class="form-control" data-part="prefix" maxlength="2" list="{{ $id }}-prefixes" autocomplete="off">
                        <datalist id="{{ $id }}-prefixes">
                            @foreach (\App\Services\AssetTagSequence::knownPrefixes() as $prefix)
                                <option value="{{ $prefix }}"></option>
                            @endforeach
                        </datalist>
                    </label>
                @endif
                @if (! $perLocation)
                    <label>
                        <span>{{ trans('asset-tags.builder_sequence') }}</span>
                        <input type="text" class="form-control tag-builder-sequence" data-part="sequence" value="{{ $nextSequence }}" readonly tabindex="-1">
                    </label>
                @endif
                <label>
                    <span>{{ trans('asset-tags.builder_type') }}</span>
                    <select class="form-control" data-part="type">
                        <option value="">{{ trans('asset-tags.builder_choose_type') }}</option>
                        @foreach ($types as $type)
                            <option value="{{ $type['code'] }}">{{ $type['code'] }} · {{ $type['name'] }}</option>
                        @endforeach
                    </select>
                    @can('superuser')
                        <a class="tag-builder-note" href="{{ route('settings.asset_tag_types.index') }}" target="_blank" rel="noopener">{{ trans('asset-tags.manage_types') }}</a>
                    @endcan
                </label>
                @if ($perLocation)
                    <label>
                        <span>{{ trans('asset-tags.builder_sequence') }}</span>
                        <input type="text" class="form-control tag-builder-sequence" data-part="sequence" value="{{ $nextSequence }}" readonly tabindex="-1">
                    </label>
                @else
                    <label>
                        <span>{{ trans('asset-tags.builder_suffix') }}</span>
                        <select class="form-control" data-part="suffix" disabled aria-describedby="{{ $id }}-suffix-help">
                            <option value="">{{ trans('asset-tags.builder_none') }}</option>
                            @foreach (\App\Services\AssetTagSequence::SUFFIXES as $suffix)
                                <option value="{{ $suffix }}">{{ $suffix }} · {{ trans('asset-tags.suffixes.'.$suffix) }}</option>
                            @endforeach
                        </select>
                        <small class="tag-builder-note" id="{{ $id }}-suffix-help">{{ trans('asset-tags.suffix_only_computers_help', ['codes' => implode(', ', \App\Services\AssetTagTypes::suffixCodes())]) }}</small>
                    </label>
                @endif
            </div>
            <p class="tag-builder-help">{{ trans($perLocation ? 'asset-tags.location_builder_help' : 'asset-tags.builder_help') }}</p>
        </fieldset>
    @endif
</div>

@once
    @push('js')
        <script nonce="{{ csrf_token() }}">
            document.querySelectorAll('[data-tag-builder]').forEach(builder => {
                const field = document.getElementById(builder.dataset.target);
                if (!field) {
                    return;
                }
                const part = name => builder.querySelector('[data-part="' + name + '"]');
                const sites = builder.dataset.sites ? JSON.parse(builder.dataset.sites) : null;
                const pattern = sites
                    ? /^([A-Z]{2})-([A-Z]+)-([A-Z0-9]{2})-(\d{3,4})$/
                    : /^([A-Z0-9]{2})-(\d{3})-([A-Z0-9]{2})(?:-([A-Z0-9]{3}))?$/;
                const suffixTypes = builder.dataset.suffixTypes.split(',');

                // The locations of the chosen state; the only one is chosen.
                const syncSites = wanted => {
                    const options = sites.filter(site => site.state === part('prefix').value);
                    part('site').length = 1;
                    options.forEach(site => part('site').add(new Option(site.code + ' · ' + site.name, site.code)));
                    part('site').disabled = options.length === 0;
                    part('site').value = wanted && options.some(site => site.code === wanted)
                        ? wanted
                        : (options.length === 1 ? options[0].code : '');
                };
                const chosenSite = () => sites.find(site => site.state === part('prefix').value && site.code === part('site').value);

                // The builder is the only way to make the tag: the field just
                // shows the result. A tag kept after a failed save (old input)
                // fills the builder back in.
                field.readOnly = true;
                field.classList.add('tag-builder-output');
                field.placeholder = builder.dataset.placeholder;
                const kept = field.value.trim().toUpperCase().match(pattern);
                if (kept && sites) {
                    part('prefix').value = kept[1];
                    syncSites(kept[2]);
                    part('type').value = kept[3];
                } else if (kept) {
                    part('prefix').value = kept[1];
                    part('type').value = kept[3];
                    part('suffix').value = kept[4] || '';
                } else {
                    field.value = '';
                }

                // Only laptops and desktops take a suffix: for anything else
                // the list is emptied and locked.
                const syncSuffix = () => {
                    const allowed = suffixTypes.includes(part('type').value);
                    part('suffix').disabled = !allowed;
                    if (!allowed) {
                        part('suffix').value = '';
                    }
                };

                const build = () => {
                    const type = part('type').value;
                    if (sites) {
                        const site = chosenSite();
                        const next = site && type ? site.next[type] || '001' : '';
                        part('sequence').value = next;
                        field.value = next && [site.state, site.code, type, next].join('-');
                        builder.dispatchEvent(new CustomEvent('tag-site', {bubbles: true, detail: site || null}));
                    } else {
                        syncSuffix();
                        const prefix = part('prefix').value.trim().toUpperCase();
                        const suffix = part('suffix').value;
                        part('prefix').value = prefix;
                        field.value = /^[A-Z0-9]{2}$/.test(prefix) && type
                            ? [prefix, builder.dataset.sequence, type].concat(suffix ? [suffix] : []).join('-')
                            : '';
                    }
                    builder.dispatchEvent(new CustomEvent('tag-type', {bubbles: true, detail: {code: type, computer: suffixTypes.includes(type)}}));
                    field.dispatchEvent(new Event('input', {bubbles: true}));
                };
                const changed = event => {
                    if (sites && event.target === part('prefix')) {
                        syncSites();
                    }
                    build();
                };
                builder.addEventListener('input', changed);
                builder.addEventListener('change', changed);
                if (sites && !kept && part('prefix').options.length === 2) {
                    part('prefix').selectedIndex = 1;
                    syncSites();
                }
                if (kept || (sites && chosenSite())) {
                    build();
                }
            });
        </script>
    @endpush
@endonce
