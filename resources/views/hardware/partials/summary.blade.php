{{-- Summary tab of the asset page: who has it, its notes and details, and what
     happened lately. --}}
@php
    $holder = $asset->assignedTo;
    $holderRoute = match (true) {
        $holder instanceof \App\Models\User => 'users.show',
        $holder instanceof \App\Models\Location => 'locations.show',
        $holder instanceof \App\Models\Asset => 'hardware.show',
        default => null,
    };
    $status = $asset->status;
    $statusType = $status?->getStatuslabelType();
    $shownAsAssigned = $asset->assigned_to && $statusType === 'deployable';
    $statusTone = $shownAsAssigned ? 'info' : (['deployable' => 'ok', 'pending' => 'warn', 'archived' => 'muted'][$statusType] ?? 'crit');
    $date = fn ($value) => $value ? Helper::getFormattedDateObject($value, 'date', false) : null;
    $storage = \App\Services\AssetReturns::storageFor($asset);
    $source = $asset->display_external_source;

    $costs = array_filter([
        trans('general.purchase_cost') => (float) $asset->purchase_cost,
        trans('general.maintenances') => (float) $total_maintenance_cost,
        trans('general.accessories') => (float) $total_accessory_cost,
        trans('general.licenses') => (float) $total_license_cost,
        trans('general.components') => (float) $total_component_cost,
        trans('general.assets') => (float) $total_asset_cost,
    ]);
    $currency = $asset->location?->currency ?: $snipeSettings->default_currency;
@endphp

<div class="asset-summary">
    <div class="asset-summary-main">
        @if ($asset->hasOrphanedAssignment())
            <div class="alert alert-warning">
                <p><x-icon type="warning"/> {{ trans('general.warning', ['warning' => trans('general.item_target_not_found_hard', ['item_type' => $asset->assignedType(), 'id' => $asset->assigned_to])]) }}</p>
                <form action="{{ route('asset.checkin.force', $asset) }}" method="POST">
                    @csrf
                    <button class="btn btn-sm btn-danger hidden-print" type="submit">{{ trans('general.force_checkin') }}</button>
                </form>
            </div>
        @endif

        <dl class="summary-card summary-strip">
            <div>
                <dt>{{ $holder ? trans('asset-page.assigned_to') : trans('general.status') }}</dt>
                <dd>
                    @if ($holder && $holderRoute)
                        <span class="cell-holder">
                            @if ($holder instanceof \App\Models\User)
                                <span class="holder-badge" aria-hidden="true">{{ mb_strtoupper(mb_substr((string) $holder->first_name, 0, 1).mb_substr((string) $holder->last_name, 0, 1)) }}</span>
                            @else
                                <span class="holder-badge is-place" aria-hidden="true"><i class="fas {{ $holder instanceof \App\Models\Location ? 'fa-map-marker-alt' : 'fa-barcode' }}"></i></span>
                            @endif
                            <span>
                                @can('view', $holder)
                                    <a class="cell-link" href="{{ route($holderRoute, $holder) }}#assets" title="{{ trans('asset-list.view_assigned', ['name' => $holder->display_name]) }}">{{ $holder->display_name }}</a>
                                @else
                                    {{ $holder->display_name }}
                                @endcan
                                @if ($holder instanceof \App\Models\User && $holder->jobtitle)
                                    <span class="cell-sub">{{ $holder->jobtitle }}</span>
                                @endif
                            </span>
                        </span>
                    @else
                        {{ $asset->assigned_to ? trans('general.deleted') : trans('asset-list.unassigned') }}
                    @endif
                </dd>
            </div>
            <div>
                <dt>{{ trans('asset-page.location') }}</dt>
                <dd>
                    @if ($storage)
                        <a href="{{ route('locations.show', $storage['location']) }}#assets">{{ $storage['label'] }}</a>
                        <a class="cell-sub" href="{{ route('returns.show', $storage['return']) }}">{{ trans('asset-returns.from_return', ['id' => $storage['return']->id]) }}</a>
                    @elseif ($place = $asset->location ?? $asset->defaultLoc)
                        <a href="{{ route('locations.show', $place) }}#assets">{{ $place->display_name }}</a>
                    @else
                        <span class="cell-empty">{{ trans('asset-page.no_location') }}</span>
                    @endif
                </dd>
            </div>
            @if ($asset->assigned_to)
                <div>
                    <dt>{{ trans('asset-page.since') }}</dt>
                    <dd>{{ $date($asset->last_checkout) ?? trans('asset-page.no_date') }}</dd>
                </div>
                <div>
                    <dt>{{ trans('asset-page.return_date') }}</dt>
                    <dd>
                        @if ($asset->expected_checkin)
                            {{ $date($asset->expected_checkin) }}
                        @else
                            <span class="cell-empty">{{ trans('asset-page.no_date') }}</span>
                        @endif
                    </dd>
                </div>
            @endif
        </dl>

        <section class="summary-card">
            <div class="summary-heading">
                <h2>{{ trans('asset-page.notes') }}</h2>
                @if ($asset->deleted_at == '' && Gate::allows('update', $asset))
                    <a class="hidden-print" href="{{ route('hardware.edit', $asset) }}#notes">{{ trans('asset-page.edit_notes') }}</a>
                @endif
            </div>
            @if ($asset->notes)
                <div class="summary-note">{!! (new \Parsedown)->setSafeMode(true)->setBreaksEnabled(true)->text($asset->notes) !!}</div>
            @else
                <p class="cell-empty">{{ trans('asset-page.no_notes') }}</p>
            @endif
            @if ($lastNote = $asset->journal->first())
                <div class="summary-note">
                    {{ $lastNote->note }}
                    <div class="cell-sub">{{ $lastNote->adminuser?->display_name }} · {{ Helper::getFormattedDateObject($lastNote->created_at, 'datetime', false) }}</div>
                </div>
            @endif
        </section>

        <section class="summary-card">
            <div class="summary-heading"><h2>{{ trans('asset-page.details') }}</h2></div>
            <dl class="summary-facts">
                <x-summary-fact :label="trans('admin/hardware/form.name')">{{ $asset->name }}</x-summary-fact>
                <x-summary-fact :label="trans('admin/hardware/form.serial')" copy_what="serial"><span class="cell-code">{{ $asset->serial }}</span></x-summary-fact>
                <x-summary-fact :label="trans('admin/hardware/form.model')">{!! $asset->model?->present()->formattedNameLink !!}</x-summary-fact>
                <x-summary-fact :label="trans('general.model_no')">{{ $asset->model?->model_number }}</x-summary-fact>
                <x-summary-fact :label="trans('general.category')">{!! $asset->model?->category?->present()->formattedNameLink !!}</x-summary-fact>
                <x-summary-fact :label="trans('general.manufacturer')">{!! $asset->model?->manufacturer?->present()->formattedNameLink !!}</x-summary-fact>
                <x-summary-fact :label="trans('asset-tag-migration.operating_system')">{{ $asset->operating_system }}</x-summary-fact>
                <x-summary-fact :label="trans('asset-tags.previous_tag')">{{ $asset->previousTags->pluck('tag')->reverse()->unique()->implode(', ') }}</x-summary-fact>
                <x-summary-fact :label="trans('general.company')">{!! $asset->company?->present()->formattedNameLink !!}</x-summary-fact>
                <x-summary-fact :label="trans('admin/hardware/form.default_location')">{!! $asset->defaultLoc?->present()->formattedNameLink !!}</x-summary-fact>
                <x-summary-fact :label="trans('general.last_audit')">
                    @if ($audit_log?->created_at)
                        {{ $date($audit_log->created_at) }}
                        @if ($audit_log->user)
                            <span class="cell-sub">{{ trans('asset-page.by', ['name' => $audit_log->user->display_name]) }}</span>
                        @endif
                    @endif
                </x-summary-fact>
                <x-summary-fact :label="trans('general.next_audit_date')">
                    @if ($asset->next_audit_date)
                        {{ $date($asset->next_audit_date) }}
                        @if (Carbon::parse($asset->next_audit_date)->lt(today()))
                            <span class="summary-warning">{{ trans('asset-page.overdue', ['time' => Carbon::parse($asset->next_audit_date)->diffForHumans(['parts' => 1, 'syntax' => Carbon\CarbonInterface::DIFF_ABSOLUTE])]) }}</span>
                        @endif
                    @endif
                </x-summary-fact>
                <x-summary-fact :label="trans('asset-replacement.deadline')">
                    @if ($asset->replacement_due_on)
                        {{ $date($asset->replacement_due_on) }} <span class="cell-sub">{{ $asset->replacement_due_on->diffForHumans(['parts' => 2]) }}</span>
                    @endif
                </x-summary-fact>
                <x-summary-fact :label="trans('general.device_eol')">
                    @if ($asset->asset_eol_date)
                        {{ $date($asset->asset_eol_date) }} <span class="cell-sub">{{ Carbon::parse($asset->asset_eol_date)->diffForHumans(['parts' => 2]) }}</span>
                    @endif
                </x-summary-fact>
                <x-summary-fact :label="trans('admin/models/general.mfg_release_date')">{{ $date($asset->model?->mfg_release_date) }}</x-summary-fact>
                <x-summary-fact :label="trans('admin/models/general.mfg_discontinued_date')">{{ $date($asset->model?->mfg_discontinued_date) }}</x-summary-fact>
                @if ($asset->byod)
                    <x-summary-fact :label="trans('general.byod')">{{ trans('general.yes') }}</x-summary-fact>
                @endif
                @if ($asset->requestable)
                    <x-summary-fact :label="trans('admin/hardware/general.requestable')">{{ trans('general.yes') }}</x-summary-fact>
                @endif
                @foreach ($asset->custom_fieldset->fields ?? [] as $field)
                    <x-summary-fact :label="$field->name"><x-info-element.customfield :item="$asset" :field="$field"/></x-summary-fact>
                @endforeach
                @if ($source)
                    <x-summary-fact :label="trans('admin/settings/sync_adapters.field_mac')" copy_what="external_mac">{{ $source->primary_mac }}</x-summary-fact>
                    <x-summary-fact :label="trans('admin/settings/sync_adapters.field_ip')" copy_what="external_ip">{{ $source->primary_ip }}</x-summary-fact>
                    <x-summary-fact :label="trans('admin/settings/sync_adapters.field_os')" copy_what="external_os">{{ $source->os }}</x-summary-fact>
                    <x-summary-fact :label="trans('admin/settings/sync_adapters.field_os_version')" copy_what="external_os_version">{{ $source->os_version }}</x-summary-fact>
                    <x-summary-fact :label="trans('admin/settings/sync_adapters.field_last_seen')" copy_what="external_last_seen">{{ $source->last_seen?->diffForHumans() }}</x-summary-fact>
                @endif
            </dl>
        </section>

        @can('history', $asset)
            @if (($recent = $asset->recentHistory(5))->isNotEmpty())
                <section class="summary-card hidden-print" id="timeline">
                    <div class="summary-heading">
                        <h2>{{ trans('asset-page.recent_activity') }}</h2>
                        <a href="#history" onclick="event.preventDefault(); jQuery('.snipetab > a[href=\'#history\']').click();">{{ trans('asset-page.see_history') }}</a>
                    </div>
                    @foreach ($recent as $entry)
                        @php($entryTarget = $entry->target && ! $entry->target->is($asset) ? $entry->target : null)
                        <div class="event-row">
                            <span class="event-icon" aria-hidden="true"><i class="{{ $entry->present()->icon() }}"></i></span>
                            <div>
                                <strong>{{ $entry->present()->activityTitle() }}</strong>
                                @if ($entryTarget && ! in_array($entry->action_type, ['create', 'update', 'delete', 'restore'], true))
                                    → {!! $entry->present()->target() !!}
                                @endif
                                @if ($entry->adminuser)
                                    <span class="cell-sub">{{ trans('asset-page.by', ['name' => $entry->adminuser->display_name]) }}</span>
                                @endif
                                @if ($entry->action_type === 'update' && ($changed = $entry->present()->changedFieldLabels()))
                                    <div class="cell-sub">{{ trans('general.changed') }}: {{ implode(', ', $changed) }}</div>
                                @endif
                                @if ($entry->note)
                                    <div class="cell-sub">{{ $entry->note }}</div>
                                @endif
                            </div>
                            <time datetime="{{ $entry->created_at?->toIso8601String() }}" title="{{ Helper::getFormattedDateObject($entry->created_at, 'datetime', false) }}">{{ $entry->created_at?->diffForHumans(['parts' => 1]) }}</time>
                        </div>
                    @endforeach
                </section>
            @endif
        @endcan
    </div>

    <aside class="asset-summary-side">
        @if ($asset->getImageUrl())
            <a class="summary-card summary-image" href="{{ $asset->getImageUrl() }}" data-toggle="lightbox" data-type="image"><img src="{{ $asset->getImageUrl() }}" alt="{{ $asset->display_name }}"></a>
        @endif

        <section class="summary-card summary-tag">
            @if ($snipeSettings->isQrEnabled())
                <img src="{{ route('qr_code/common', ['object_type' => 'hardware', 'id' => $asset->id]) }}" alt="QR code for {{ $asset->display_name }}">
            @endif
            <div>
                <span class="cell-tag">{{ $asset->asset_tag }}</span>
                @if ($status)
                    <div><a class="status-pill tone-{{ $statusTone }}" href="{{ route('statuslabels.show', $status) }}">{{ $shownAsAssigned ? trans('asset-list.assigned') : $status->name }}</a></div>
                @endif
                <button type="button" class="btn btn-default btn-sm js-copy-link hidden-print" data-clipboard-text="{{ $asset->asset_tag }}" data-tooltip="true" title="{{ trans('asset-page.copy_tag') }}">{{ trans('asset-page.copy_tag') }}</button>
            </div>
        </section>

        <section class="summary-card">
            <div class="summary-heading"><h2>{{ trans('asset-page.costs') }}</h2></div>
            <dl class="summary-rows">
                @foreach (array_filter([
                    trans('general.supplier') => $asset->supplier?->display_name,
                    trans('general.purchase_date') => $date($asset->purchase_date),
                    trans('general.order_number') => $asset->order_number,
                ]) as $label => $value)
                    <div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>
                @endforeach
                @foreach ($costs as $label => $amount)
                    <div><dt>{{ $label }}</dt><dd>{{ $currency }} {{ Helper::formatCurrencyOutput($amount) }}</dd></div>
                @endforeach
                @if (count($costs) > 1)
                    <div class="is-total"><dt>{{ trans('general.total_cost') }}</dt><dd>{{ $currency }} {{ Helper::formatCurrencyOutput($total_cost_for_asset) }}</dd></div>
                @endif
                @if ($asset->purchase_cost && $asset->model?->depreciation)
                    <div><dt>{{ trans('admin/hardware/table.current_value') }}</dt><dd>{{ $currency }} {{ Helper::formatCurrencyOutput($asset->getDepreciatedValue()) }}</dd></div>
                @endif
            </dl>
            @if ($costs === [])
                <p class="cell-empty">{{ trans('asset-page.no_costs') }}</p>
            @endif
        </section>

        @if (($asset->purchase_date && $asset->asset_eol_date) || $asset->depreciated_date() || $asset->warranty_expires)
            <section class="summary-card">
                <div class="summary-heading"><h2>{{ trans('asset-page.progress') }}</h2></div>
                <div class="row">
                    @if ($asset->purchase_date && $asset->asset_eol_date)
                        <x-progressbar use_well="false" columns="12" text="{{ trans('general.device_eol') }}" :percent="$asset->eolProgressPercent()">
                            (<strong>{{ (int) Carbon::now()->diffInMonths($asset->asset_eol_date, true) }}</strong>/{{ $asset->model?->eol }} {{ trans('general.months') }})
                        </x-progressbar>
                    @endif
                    @if ($asset->depreciated_date())
                        <x-progressbar use_well="false" columns="12" :text="trans('admin/hardware/form.fully_depreciated')" :percent="$asset->depreciationProgressPercent()">
                            {{ Helper::getFormattedDateObject($asset->depreciated_date()->format('Y-m-d'), 'date', false) }}
                        </x-progressbar>
                    @endif
                    @if ($asset->warranty_expires)
                        <x-progressbar use_well="false" columns="12" :text="trans('admin/hardware/form.warranty_expires')" :percent="$asset->warrantyProgressPercent()">
                            {{ Helper::getFormattedDateObject($asset->warranty_expires, 'date', false) }}
                        </x-progressbar>
                    @endif
                </div>
            </section>
        @endif

        <section class="summary-card">
            <div class="summary-heading"><h2>{{ trans('asset-page.record') }}</h2></div>
            <dl class="summary-rows">
                <div><dt>{{ trans('asset-page.created') }}</dt><dd>{{ $date($asset->created_at) }}</dd></div>
                @if ($asset->adminuser)
                    <div><dt>{{ trans('asset-page.created_by') }}</dt><dd>{{ $asset->adminuser->display_name }}</dd></div>
                @endif
                <div><dt>{{ trans('asset-page.updated') }}</dt><dd>{{ $date($asset->updated_at) }}</dd></div>
                <div><dt>{{ trans('general.checkouts_count') }}</dt><dd>{{ (int) $asset->checkouts?->count() }}</dd></div>
                <div><dt>{{ trans('general.checkins_count') }}</dt><dd>{{ (int) $asset->checkins?->count() }}</dd></div>
            </dl>
        </section>
    </aside>
</div>
