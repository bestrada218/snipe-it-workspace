{{-- Workspace look of the data tables: asset cells and a toolbar with names
     instead of a row of icons. Kept apart from partials/bootstrap-table, which
     comes from Snipe-IT. API values arrive already escaped. --}}
@push('js')
<script nonce="{{ csrf_token() }}">
    // The table remembers each person's choice of view and takes "nothing
    // remembered" as the plain table, so the first visit is written here.
    document.querySelectorAll('table[data-custom-view-default-view="true"]').forEach(table => {
        const key = table.dataset.cookieIdTable + '.bs.table.customView';
        try {
            const storage = window[@json(config('session.bs_table_storage'))];
            if (storage && storage.getItem(key) === null) {
                storage.setItem(key, 'true');
            }
        } catch (error) {
            // Without storage the plain table is shown.
        }
    });

    @if (session('forget_table_search'))
        // Items were just added: a search from before would hide them.
        document.querySelectorAll('table[data-cookie-id-table]').forEach(table => {
            try {
                const storage = window[@json(config('session.bs_table_storage'))];
                ['searchText', 'pageNumber'].forEach(name => storage.removeItem(table.dataset.cookieIdTable + '.bs.table.' + name));
            } catch (error) {
                // Nothing was remembered.
            }
        });
    @endif

    function workspaceStatusPill(value, url) {
        const type = value.status_type || value.status_meta;
        const assigned = value.status_meta === 'deployed' && (type === 'deployable' || type === 'deployed');
        const tone = assigned ? 'info' : ({deployable: 'ok', pending: 'warn', archived: 'muted'}[type] || 'crit');
        const label = assigned ? @json(trans('asset-list.assigned')) : value.name;

        return '<a class="status-pill tone-' + tone + '" href="' + url + '"' + (assigned ? ' title="' + value.name + '"' : '') + '>' + label + '</a>';
    }

    function assetUrl(row) {
        return '{{ config('app.url') }}/hardware/' + row.id;
    }

    function assetTagFormatter(value, row) {
        return value ? '<a class="cell-tag" href="' + assetUrl(row) + '">' + value + '</a>' : '';
    }

    function assetSerialFormatter(value) {
        return value ? '<span class="cell-code">' + value + '</span>' : '<span class="cell-empty">—</span>';
    }

    // Name on top, what it is below. The model is only repeated when the item
    // has a name of its own.
    function assetItemFormatter(value, row) {
        const model = row.model ? row.model.name : '';
        const name = value || model || row.asset_tag;
        // Added in bulk: its model and category are only placeholders.
        const details = row.details_pending ? @json(trans('asset-batch.missing_list')).replace(':fields', (row.missing_details || []).join(', ')) : [model && model !== name ? model : '', row.category ? row.category.name : ''].filter(Boolean).join(' · ');

        return '<div class="cell-item" data-export="' + String(name).replaceAll('"', '&quot;') + '"><a class="cell-name" href="' + assetUrl(row) + '">' + name + '</a>'
            + (details ? '<div class="cell-sub">' + details + '</div>' : '') + '</div>';
    }

    // Assign or return, unless the item was added in bulk and lacks its details.
    function assetMainActionFormatter(value, row) {
        if (row.details_pending && row.available_actions && row.available_actions.update === true) {
            return '<a class="btn btn-sm btn-default" href="' + assetUrl(row) + '/edit">' + @json(trans('asset-batch.complete')) + '</a>';
        }
        return hardwareInOutFormatter(value, row);
    }

    // Who or where it is, with a link to everything that person or location has.
    function assetHolderFormatter(value, row) {
        const place = row && (row.location || row.rtd_location);
        const where = place && !(value && value.type === 'location') ? '<div class="cell-sub">' + place.name + '</div>' : '';
        if (!value || !value.type) {
            return '<div data-export=""><span class="cell-empty">' + @json(trans('asset-list.unassigned')) + '</span>' + where + '</div>';
        }

        const pages = {user: 'users', location: 'locations', asset: 'hardware'};
        const text = $('<textarea>').html(value.name).text();
        const initials = text.replace(/\(.*\)/, '').trim().split(/\s+/).map(word => word.charAt(0)).filter((letter, index, all) => index === 0 || index === all.length - 1).join('').toUpperCase();
        const badge = value.type === 'user'
            ? '<span class="holder-badge" aria-hidden="true">' + $('<i>').text(initials).html() + '</span>'
            : '<span class="holder-badge is-place" aria-hidden="true"><i class="fas ' + (value.type === 'location' ? 'fa-map-marker-alt' : 'fa-barcode') + '"></i></span>';

        if (!pages[value.type] || value.viewable === false) {
            return '<span class="cell-holder" data-export="' + value.name + '">' + badge + '<span>' + value.name + where + '</span></span>';
        }

        return '<span class="cell-holder" data-export="' + value.name + '">' + badge + '<span><a class="cell-link" href="{{ config('app.url') }}/' + pages[value.type] + '/' + value.id + '#assets" title="'
            + $('<i>').text(@json(trans('asset-list.view_assigned')).replace(':name', text)).html().replaceAll('"', '&quot;') + '">'
            + value.name + '</a>' + where + '</span></span>';
    }

    // History as a list of events by day: what happened, to whom and what
    // changed. The table is still one click away.
    function workspaceHistoryView(rows) {
        const table = this.$el || $(this);
        const page = {type: table.data('page-type'), id: Number(table.data('page-id'))};
        const isPage = item => item && item.type === page.type && Number(item.id) === page.id;
        const locale = document.documentElement.lang || undefined;
        const time = value => {
            const [day, hour] = String(value || '').split(' ');
            return hour ? new Date(day + 'T' + hour) : null;
        };
        let day = null;
        let html = '';

        rows.forEach(row => {
            const when = time(row.created_at && row.created_at.datetime);
            const label = when ? when.toLocaleDateString(locale, {dateStyle: 'long'}) : '';
            if (label !== day) {
                day = label;
                html += '<h3 class="event-day">' + label + '</h3>';
            }

            const tone = {checkout: 'info', 'checkin from': 'ok', audit: 'ok', update: 'warn', delete: 'crit'}[row.action_type] || 'muted';
            const item = row.item && !isPage(row.item) ? polymorphicItemFormatter(row.item) : '';
            const target = row.target && !isPage(row.target) ? polymorphicItemFormatter(row.target) : '';
            const author = row.created_by && row.created_by.name
                ? '<span class="cell-sub">' + @json(trans('asset-page.by')).replace(':name', row.created_by.name) + '</span>' : '';
            // The person or place is already in the title.
            const facts = {...row, activity_facts: (row.activity_facts || []).filter(fact => !row.target || $('<textarea>').html(row.target.name).text().indexOf(fact.value) !== 0)};
            const details = activityDetailsFormatter(row.log_meta, facts);
            const note = row.note ? '<div class="event-note">' + row.note + '</div>' : '';

            html += '<div class="event-row"><span class="event-icon tone-' + tone + '" aria-hidden="true"><i class="' + row.icon + '"></i></span>'
                + '<div><strong>' + activityActionFormatter(row.action_type, row) + '</strong> ' + item + (target ? ' → ' + target : '') + ' ' + author
                + note + details + '</div>'
                + '<time>' + (when ? when.toLocaleTimeString(locale, {timeStyle: 'short'}) : '') + '</time></div>';
        });

        return '<div class="event-list">' + (html || '<p class="cell-empty">' + @json(trans('asset-page.history_empty')) + '</p>') + '</div>';
    }

    // Columns and Export keep a button with their name; the rest of the tools
    // go into one menu. The original buttons stay in the page, hidden, and the
    // menu entries press them.
    function workspaceTableToolbar(toolbar) {
        const tools = toolbar.querySelector(':scope > .columns');
        if (!tools || tools.querySelector('.table-more')) {
            return;
        }

        const name = (group, text) => {
            const button = group && group.querySelector('button');
            if (button && !button.querySelector('.table-tool-name')) {
                button.classList.add('table-tool');
                button.insertAdjacentHTML('beforeend', '<span class="table-tool-name"></span>');
                button.querySelector('.table-tool-name').textContent = text;
            }
        };
        name(tools.querySelector('.keep-open:not(.export)'), @json(trans('asset-list.columns')));
        name(tools.querySelector('.export'), @json(trans('asset-list.export')));

        const extra = [...tools.querySelectorAll(':scope > button')].filter(button => button.name !== 'btnAdd');
        if (extra.length < 2) {
            return;
        }

        const more = document.createElement('div');
        more.className = 'btn-group table-more';
        more.innerHTML = '<button type="button" class="btn btn-default dropdown-toggle" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">'
            + '<i class="fas fa-ellipsis-v" aria-hidden="true"></i></button><ul class="dropdown-menu dropdown-menu-right"></ul>';
        more.firstChild.title = @json(trans('asset-list.more'));
        more.firstChild.setAttribute('aria-label', @json(trans('asset-list.more')));
        extra.forEach(button => {
            const text = button.dataset.originalTitle || button.getAttribute('title') || button.getAttribute('aria-label') || button.name;
            const entry = document.createElement('li');
            const link = document.createElement('a');
            link.href = '#';
            link.innerHTML = (button.querySelector('i') || {outerHTML: ''}).outerHTML;
            link.append(' ' + text);
            link.addEventListener('click', event => {
                event.preventDefault();
                button.click();
            });
            entry.append(link);
            more.lastChild.append(entry);
            button.classList.add('is-in-menu');
        });
        tools.append(more);
        const add = tools.querySelector(':scope > button[name="btnAdd"]');
        if (add) {
            tools.append(add);
        }
    }

    $(document).on('post-body.bs.table', 'table', function () {
        const wrapper = this.closest('.bootstrap-table');
        const toolbar = wrapper && wrapper.querySelector(':scope > .fixed-table-toolbar');
        if (toolbar) {
            workspaceTableToolbar(toolbar);
        }
        // Exports take the plain value, not the two-line cell.
        this.querySelectorAll('[data-export]').forEach(cell => {
            cell.closest('td')?.setAttribute('data-tableexport-value', cell.dataset.export);
        });
    });
</script>
@endpush
