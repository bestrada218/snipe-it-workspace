@extends('layouts/default')

{{-- Page title --}}
@section('title')
    {{ trans('admin/hardware/general.view') }} {{ $asset->asset_tag }}
    @parent
@stop

@section('header_right')
    @include('hardware.partials.actions')
@endsection

{{-- Page content --}}
@section('content')


    <x-container columns="2">

        @if (!$asset->model)
            <div class="col-md-12">
                <x-callout type="danger" live="assertive">
                    <strong>{{ trans('admin/models/message.no_association') }}</strong> {{ trans('admin/models/message.no_association_fix') }}
                </x-callout>
            </div>
        @endif

        @if ($asset->checkInvalidNextAuditDate())
            <div class="col-md-12">
                <x-callout type="warning" live="assertive">
                    <strong>{{ trans('general.warning',
                        [
                            'warning' => trans('admin/hardware/message.warning_audit_date_mismatch',
                                    [
                                        'last_audit_date' => Helper::getFormattedDateObject($asset->last_audit_date, 'datetime', false),
                                        'next_audit_date' => Helper::getFormattedDateObject($asset->next_audit_date, 'date', false)
                                    ]
                                    )
                        ]
                        ) }}</strong>
                </x-callout>
            </div>
        @endif

        @if ($asset->deleted_at!='')
            <div class="col-md-12">
                <x-callout type="warning" icon="warning" live="assertive">
                    {{ trans('general.asset_deleted_warning') }}
                </x-callout>
            </div>
        @endif

        <x-page-column class="col-md-12 main-panel asset-page">

            @php($assetShipments = $asset->shipments()->with(['recipient', 'asset.model'])->latest()->get())
            <x-tabs>
                <x-slot:tabnav>
                    <x-tabs.nav-item name="details" :label="trans('asset-page.summary')" />
                    <x-tabs.history-tab count="{{ $asset->historyCount() }}" :model="$asset"/>
                    <x-tabs.note-tab :item="$asset" count="{{ $asset->journal->count() }}"/>
                    <x-tabs.nav-item
                        name="audits"
                        icon_type="audit"
                        label="{{ trans('general.audits') }}"
                        count="{{ $asset->audits()->count() }}"
                        tooltip="{{ trans('general.audits') }}"
                    />
                    @if ($assetShipments->isNotEmpty())
                        <x-tabs.nav-item name="shipments" icon_type="shipment" :label="trans('asset-shipments.title')" :tooltip="trans('asset-shipments.title')" />
                    @endif
                    <x-tabs.license-tab count="{{ $asset->licenses->count() }}"/>
                    <x-tabs.component-tab count="{{ $asset->components()->sum('assigned_qty') }}"/>
                    <x-tabs.asset-tab count="{{ $asset->assignedAssets()->AssetsForShow()->count() }}"/>
                    <x-tabs.accessory-tab count="{{ $asset->assignedAccessories()->count() }}"/>
                    <x-tabs.maintenance-tab count="{{ $asset->maintenances->count() }}"/>

                    <x-tabs.files-tab :item="$asset" count="{{ $asset->uploads()->count() }}"/>
                    <x-tabs.model-files-tab :item="$asset->model" count="{{ $asset->model?->uploads()->count() }}"/>
                </x-slot:tabnav>

                <x-slot:tabpanes>

                    @if ($assetShipments->isNotEmpty())
                        <x-tabs.pane name="shipments">
                            @include('asset-shipments.asset-history')
                        </x-tabs.pane>
                    @endif

                    <!-- start details tab content -->
                    <x-tabs.pane name="details">

                        @include('hardware.partials.summary')

                    </x-tabs.pane>

                    <x-tabs.pane name="licenses" :count="$asset->licenses->count()">
                        @can('view', \App\Models\License::class)
                        <x-slot:table_header>{{ trans('general.licenses') }}</x-slot:table_header>
                        @endcan

                        @can('checkin', \App\Models\License::class)
                        <x-slot:bulkactions>
                            <x-table.bulk-actions
                                name="assetLicenses"
                                action_route="{{ route('licenses.bulkcheckin.show') }}"
                                model_name="seat"
                            >
                                <option value="checkin">{{ trans('general.checkin') }}</option>
                            </x-table.bulk-actions>
                        </x-slot:bulkactions>
                        @endcan

                        @can('view', \App\Models\License::class)
                        <x-table
                            name="assetLicenses"
                            show_search="false"
                            api_url="{{ route('api.assets.licenselist', $asset) }}"
                            :presenter="\App\Presenters\LicensePresenter::dataTableLayoutSeatsCheckedOutToAssets()"
                            export_filename="export-licenses-{{ str_slug($asset->asset_tag) }}-{{ date('Y-m-d') }}"
                        />
                        @endcan
                    </x-tabs.pane>

                    <x-tabs.pane name="components" :count="$asset->components->sum('assigned_qty')">
                        <x-table.components name="assetComponents" :table_header="trans('general.components')" :presenter="\App\Presenters\ComponentPresenter::checkedOut()" :route="route('api.assets.assigned_components', $asset)"/>
                    </x-tabs.pane>

                    <x-tabs.pane name="assets" :count="$asset->assignedAssets()->AssetsForShow()->count()">
                        <x-table.assets name="assetChildAssets" :route="route('api.assets.index',['assigned_to' => $asset->id, 'assigned_type' => 'App\Models\Asset'])"/>
                    </x-tabs.pane>

                    <x-tabs.pane name="accessories" :count="$asset->assignedAccessories->count()">
                        <x-slot:table_header>
                            {{ trans('general.accessories_assigned') }}
                        </x-slot:table_header>

                        <x-table
                            name="assetAccessories"
                            buttons="accessoryButtons"
                            api_url="{{ route('api.assets.assigned_accessories', ['asset' => $asset]) }}"
                            :presenter="\App\Presenters\AssetPresenter::assignedAccessoriesDataTableLayout()"
                            export_filename="export-accessories-{{ str_slug($asset->name) }}-{{ date('Y-m-d') }}"
                        />
                    </x-tabs.pane>


                    <!-- start maintenances tab pane -->
                    <x-tabs.pane name="maintenances">
                        <x-slot:bulkactions>
                            <x-table.bulk-maintenances name="assetMaintenance" />
                        </x-slot:bulkactions>
                        <x-table.maintenances
                            name="assetMaintenance"
                            :route="route('api.maintenances.index', ['asset_id' => $asset->id])"
                            export_filename="export-maintenances-{{ str_slug($asset->name) }}-{{ date('Y-m-d') }}"
                        />
                    </x-tabs.pane>
                    <!-- end maintenances tab pane -->

                    <!-- start audits tab pane -->
                    <x-tabs.pane name="audits">
                        <x-table.history name="assetAudits"
                            :table_header="trans('general.audits')"
                            :model="$asset"
                            :route="route('api.activity.index', ['item_id' => $asset->id, 'item_type' => 'asset', 'action_type' => 'audit'])"
                            :hide_fields="['id','action_type', 'item', 'changed', 'target','quantity','changed','serial','signature_file','log_meta','order_number']"
                            :extra_columns="$audit_custom_field_columns"
                        />
                    </x-tabs.pane>
                    <!-- end audits tab pane -->

                    <!-- start notes tab pane -->
                    <x-tabs.pane name="notes">
                        <x-table.history name="assetNotes"
                            :table_header="trans('general.notes')"
                            :model="$asset" :route="route('api.activity.index', ['item_id' => $asset->id, 'item_type' => 'asset', 'action_type' => 'note added'])"
                            :hide_fields="['id','action_type', 'item', 'changed', 'target','file','file_download','quantity','changed','serial','signature_file','log_meta','order_number']"
                        />
                    </x-tabs.pane>
                    <!-- end audits tab pane -->


                    <x-tabs.pane name="files">
                        <x-table.files object_type="assets" :object="$asset"/>
                    </x-tabs.pane>

                    <x-tabs.pane name="model-files">
                        <x-table.files :table_header="trans('general.additional_files')" object_type="models" :object="$asset->model"/>
                    </x-tabs.pane>

                    <!-- start history tab pane -->
                    <x-tabs.pane name="history">
                        <x-table.history name="assetHistory"
                            :model="$asset"
                            :route="route('api.assets.history', $asset)"
                            :hide_fields="['order_number']"
                        />
                    </x-tabs.pane>
                    <!-- end history tab pane -->


                </x-slot:tabpanes>

            </x-tabs>

        </x-page-column>

    </x-container>


    @section('moar_scripts')
        @can('files', $asset)
            <x-modals.upload-file item-type="asset" :item-id="$asset->id" />
        @endcan
        @can('update', $asset)
        <x-modals.add-note type="asset" :id="$asset->id" />
    @endcan
        @include ('partials.bootstrap-table')
        <x-modals.maintenance-complete />

        <x-table.advanced-search
            tableId="assetChildAssetsListingTable"
            :model="\App\Models\Asset::class"
        />
        <x-table.advanced-search
            tableId="assetMaintenanceListingTable"
            :model="\App\Models\Maintenance::class"
        />
    @endsection

@stop
