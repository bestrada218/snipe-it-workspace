@extends('layouts/default')

{{-- Page title --}}
@section('title')
    {{ $item->id ? trans('admin/hardware/form.update') : trans('admin/hardware/form.create') }}
    @parent
@stop

{{-- Page content --}}
@section('content')

@php
    $canTrackShipment = ! $item->id && ! isset($inventoryView) && Gate::allows('checkout', \App\Models\Asset::class);
    $trackShipment = $canTrackShipment && (bool) old('track_shipment', request()->boolean('shipment'));
@endphp

<x-container>
    <x-form :item="$item" :route="$item->id ? route('hardware.update', $item) : route('hardware.store')">
        <x-box top_submit class="workspace-asset-form">
            <x-slot:header>{{ $item->id ? collect([$item->asset_tag, $item->name])->filter()->implode(' · ') : trans('general.asset_information') }}</x-slot:header>


  @if ($item->id && $item->details_pending)
      @include('hardware.partials.pending-details')
  @endif

  <!-- Asset Tag -->
    <div class="form-group {{ ($errors->has('asset_tag') || $errors->has('asset_tags.1')) ? ' has-error' : '' }}">
      <label for="asset_tag" class="col-md-3 control-label">{{ trans('admin/hardware/form.tag') }}</label>



      @if ($item->id)
          {{-- Editing an existing asset — only one tag input.
               UpdateAssetRequest + the Asset model rules key on
               asset_tag (singular), so that's the only error to render. --}}
          <div class="col-md-7 col-sm-12">
              <input class="form-control" type="text" name="asset_tags[1]" id="asset_tag" value="{{ old('asset_tag', $item->asset_tag) }}" required>
              <x-form.error name="asset_tag" />
          </div>
      @else
          {{-- Creating a new asset — operator can add extra tag rows via
               the plus button, which dispatches an addTagRow event to
               the Livewire component below. Passes the primary tag
               input's current DOM value so the component auto-increments
               from whatever the operator has actually typed, not the
               server-rendered default. CreateMultipleAssetRequest remaps
               the asset_tag rule onto each row's asset_tags[N], so this
               row's error keys on asset_tags.1. --}}
          <div class="col-md-7 col-sm-12">
              <input class="form-control"
                     type="text" name="asset_tags[1]" id="asset_tag"
                     value="{{ old('asset_tags.1', \App\Models\Asset::autoincrement_asset()) }}"
                     aria-describedby="asset-tag-sequence-hint" required>
              <x-form.asset-tag-help id="asset-tag-sequence-hint" />
              <x-form.error name="asset_tags.1" />
          </div>
          <div class="col-md-2 col-sm-12">
              <button type="button" class="add_field_button btn btn-theme" name="add_field_button" onclick="Livewire.dispatch('addTagRow', { firstTag: document.getElementById('asset_tag').value })">
                  <x-icon type="plus" class="fa-fw"/>
                  <span class="sr-only">
                      {{ trans('general.new') }}
                  </span>
              </button>
          </div>
      @endif
  </div>

    {{-- Serial (row 1). Required if the model has require_serial set or
         if the asset's own rules mark it required. --}}
    <x-form.row
        :label="trans('admin/hardware/form.serial')"
        name="serials.1"
        input_div_class="col-md-7 col-sm-12"
    >
        <x-slot:input>
            <x-input.text
                name="serials[1]"
                id="serial_1"
                :value="old('serials.1', $item->serial)"
                :required="Helper::checkIfRequired($item, 'serial') || ($item->model && $item->model->require_serial)"
                maxlength="191"
            />
        </x-slot:input>
    </x-form.row>

    {{-- Additional tag + serial rows (indices 2+) for bulk-create. Only
         rendered when creating a new asset. Livewire owns the add/remove
         state and rehydrates from old input on validation redisplay; the
         outer form's plain POST submit picks up the rendered inputs by
         name (asset_tags[N] / serials[N]) alongside row 1. --}}
    @if (! $item->id)
        <livewire:asset-additional-tags
            :autoPrefix="$snipeSettings->auto_increment_prefix ?? ''"
            :autoEnabled="$snipeSettings->auto_increment_assets == '1'"
        />
    @endif

    @if ($item->id && $item->details_pending)
        {{-- Added in bulk: its placeholder model is not offered as a real one. --}}
        @include ('partials.forms.edit.model-select', ['translated_name' => trans('admin/hardware/form.model'), 'fieldname' => 'model_id', 'item' => $item->model?->is_placeholder ? null : $item])
    @else
        @include ('partials.forms.edit.model-select', ['translated_name' => trans('admin/hardware/form.model'), 'fieldname' => 'model_id', 'field_req' => true])
    @endif


    {{-- Only computers have one: it follows the type chosen in the tag builder. --}}
    @php
        $tagType = \App\Services\AssetTagSequence::parse(old('asset_tags.1', $item->asset_tag))['type'] ?? null;
    @endphp
    <div id="operating-system-field" @if (blank(old('operating_system', $item->operating_system)) && ! in_array($tagType, \App\Services\AssetTagTypes::suffixCodes(), true)) hidden @endif>
        <x-form.row
            :label="trans('asset-tag-migration.operating_system')"
            name="operating_system"
            input_div_class="col-md-7 col-sm-12"
        >
            <x-slot:input>
                <x-input.text name="operating_system" id="operating_system" :value="old('operating_system', $item->operating_system)" maxlength="60" list="operating-systems" />
                <datalist id="operating-systems">
                    @foreach (['Windows 11', 'macOS', 'Linux', 'ChromeOS'] as $system)
                        <option value="{{ $system }}"></option>
                    @endforeach
                </datalist>
            </x-slot:input>
        </x-form.row>
    </div>

    @include ('partials.forms.edit.status', [ 'required' => 'true'])
    @if ($item->details_pending && $item->status?->workflow_key === 'details')
        <div class="col-md-7 col-md-offset-3"><p class="help-block">{{ trans('asset-batch.status_later', ['status' => \App\Models\Statuslabel::where('workflow_key', 'ready')->value('name')]) }}</p></div>
    @endif
    <x-form.damage-report :current="$item->status_id" />

    @if (! $item->id && isset($inventoryView))
        <input type="hidden" name="inventory_view" value="{{ $inventoryViewKey }}">
        <input type="hidden" name="checkout_to_type" value="location">
        <x-input.location-select
            :label="trans('admin/settings/general.inventory_assigned_location')"
            name="assigned_location"
            :selected="old('assigned_location', $inventoryView['location_id'])"
            :required="true"
        />
    @endif

    {{-- Where it is, or where it is kept while nobody has it. --}}
    <x-input.location-select
        :label="trans('asset-form.location')"
        name="rtd_location_id"
        :selected="old('rtd_location_id', $item?->rtd_location_id)"
        :helpText="trans('asset-form.location_help')"
    />

    {{-- Notes --}}
    <x-form.row
        :label="trans('general.notes')"
        name="notes"
        type="textarea"
        :item="$item"
        input_div_class="col-md-7 col-sm-12"
    />

    <div id='custom_fields_content'>
        <!-- Custom Fields -->
        @include('models/custom_fields_form', [
            'fieldset' => $fieldset,
            'defaultValues' => $defaultValues,
            'item' => $item->exists ? $item : null,
        ])
    </div>


    @php
        // A section starts open when it has something to show: saved or cloned
        // data, what was typed before a failed save, or an error to fix.
        $filled = fn (array $names) => collect($names)->contains(fn (string $name) => filled(old($name, $item->getAttribute($name))) || $errors->has($name));
        $multipleCompanies = $snipeSettings->full_multiple_companies_support == '1';
        $sections = array_filter([
            'assignment' => ! $item->id && ! isset($inventoryView)
                ? ! $trackShipment && (request()->hasAny(['assigned_user', 'assigned_asset', 'assigned_location']) || collect(['assigned_user', 'assigned_asset', 'assigned_location'])->contains(fn (string $name) => filled(old($name)) || $errors->has($name)) || $errors->has('duplicate_justification'))
                : null,
            'purchase' => $filled(['order_number', 'purchase_date', 'asset_eol_date', 'supplier_id', 'purchase_cost']),
            'shipment' => $canTrackShipment ? $trackShipment || $errors->has('track_shipment') : null,
            'replacement' => (bool) old('replacement_required', $item->replacement_due_on !== null) || $errors->hasAny(['replacement_required', 'replacement_mode', 'replacement_years', 'replacement_due_on']),
            'image' => filled($item->image) || isset($cloned_model) && filled($cloned_model->image) || $errors->has('image'),
            'more' => $filled($item->details_pending ? ['warranty_months', 'expected_checkin', 'next_audit_date'] : ['name', 'warranty_months', 'expected_checkin', 'next_audit_date']) && ($item->id || isset($cloned_model) || $errors->any())
                || (bool) old('byod', $item->byod) || $item->id && $item->location_id !== $item->rtd_location_id
                || ! $multipleCompanies && filled(old('company_id', $item->company_id)),
        ], fn (?bool $open) => $open !== null);
    @endphp

    @if ($multipleCompanies)
    <x-input.company-select
        :label="trans('general.company')"
        name="company_id"
        :selected="old('company_id', $item?->company_id)"
    />

    @endif

    <fieldset class="form-sections" data-form-sections @if ($item->id) data-keep-values @endif>
        <legend>{{ trans('asset-form.more_question') }}</legend>
        <p class="help-block">{{ trans('asset-form.more_help') }}</p>
        <div class="form-section-options">
            @foreach ($sections as $section => $open)
                <label class="form-section-option">
                    <input type="checkbox" data-section="{{ $section }}" @checked($open) aria-controls="section-{{ $section }}">
                    <span>{{ trans('asset-form.sections.'.$section) }}</span>
                </label>
            @endforeach
        </div>
        @if ($item->id && $item->replacement_due_on)
            <p class="callout callout-warning" data-replacement-removed role="status" hidden>{{ trans('asset-replacement.will_be_removed', ['date' => $item->replacement_due_on->toDateString()]) }}</p>
        @endif
    </fieldset>

    @if (array_key_exists('assignment', $sections))
        <x-form.section name="assignment" :open="$sections['assignment']">
            <p class="help-block assignment-hint">{{ trans('asset-form.assignment_hint') }}</p>
        <fieldset id="immediate-assignment-fields" @if ($trackShipment) hidden disabled @endif>
            <x-checkout.target-selector :item="$item" style="display:none;" :optional="true" />
            <x-input.user-select
                :label="trans('general.user')"
                name="assigned_user"
                :selected="old('assigned_user')"
                style="display:none;"
            />
            @include ('partials.forms.edit.asset-select', ['translated_name' => trans('general.asset'), 'fieldname' => 'assigned_asset', 'style' => 'display:none;', 'required' => 'false'])
            @include ('partials.forms.edit.location-select', ['translated_name' => trans('general.location'), 'fieldname' => 'assigned_location', 'style' => 'display:none;', 'required' => 'false'])
            <x-checkout.duplicate-assignment type="assets" />
        </fieldset>
        </x-form.section>
    @endif

    <x-form.section name="purchase" :open="$sections['purchase']">
                {{-- Order number --}}
                <x-form.row
                    :label="trans('general.order_number')"
                    name="order_number"
                    type="text"
                    :item="$item"
                    :maxlength="191"
                    input_div_class="col-md-7 col-sm-12"
                />

                {{-- Purchase date --}}
                <x-form.row
                    :label="trans('general.purchase_date')"
                    name="purchase_date"
                    type="datepicker"
                    :item="$item"
                    input_div_class="input-group col-md-4"
                />

                {{-- EOL date --}}
                <x-form.row
                    :label="trans('admin/hardware/form.eol_date')"
                    name="asset_eol_date"
                    type="datepicker"
                    :item="$item"
                    input_div_class="input-group col-md-4"
                />

                {{-- Supplier --}}
                <x-input.supplier-select
                    :label="trans('general.supplier')"
                    name="supplier_id"
                    :selected="old('supplier_id', $item?->supplier_id)"
                />

                {{-- Purchase cost. When the asset has a location whose
                     location.currency is set, we show that currency in the
                     addon so the price reads in the currency it was
                     quoted in; otherwise the component falls back to the
                     system default_currency. Empty-string location
                     currencies also fall through — they'd otherwise
                     render as a blank addon. --}}
                <x-input.purchase-cost
                    :item="$item"
                    :currencyType="$item->id && $item->location && $item->location->currency !== '' ? $item->location->currency : null"
                />

    </x-form.section>

    @if ($canTrackShipment)
        <x-form.section name="shipment" :open="$sections['shipment']">
            <input type="hidden" name="track_shipment" id="track-shipment" value="1">
            <div class="col-md-8 col-md-offset-3">
                <x-form.error name="track_shipment" />
                <x-form.error name="asset_tags" />
                <p class="help-block">{{ trans('asset-shipments.track_on_create_help') }}</p>
            </div>
            <div id="shipment-fields" class="workspace-shipment-form">
                @include('asset-shipments.fields')
            </div>
        </x-form.section>
    @endif

    <x-form.section name="replacement" :open="$sections['replacement']">
        <x-form.asset-replacement :$item />
    </x-form.section>

    <x-form.section name="image" :open="$sections['image']">
    <x-input.image-upload :item="$item" :imagePath="app('assets_upload_path')" :clonedModel="$cloned_model ?? null" />


    </x-form.section>

    <x-form.section name="more" :open="$sections['more']">
        @if (! $multipleCompanies)
    <x-input.company-select
        :label="trans('general.company')"
        name="company_id"
        :selected="old('company_id', $item?->company_id)"
    />

        @endif
        @if ($item->id)
    {{-- Current location. When blank, the observer / checkout flow
         updates location_id to match the checkout target's location
         (user's location, target-location, or parent asset's location).
         See the note under general.location_edit_help. --}}
    <x-input.location-select
        :label="trans('asset-form.current_location')"
        name="location_id"
        :selected="old('location_id', $item?->location_id)"
        :helpText="trans('general.location_edit_help')"
    />

    @if ($item?->exists && ! $item->assigned_to)
        <x-form.warehouse-edit />
    @endif

        @endif
                {{-- Name (asset display name, distinct from asset_tag) --}}
                <x-form.row
                    :label="trans('admin/hardware/form.name')"
                    name="name"
                    type="text"
                    :item="$item"
                    :maxlength="191"
                    input_div_class="col-md-8 col-sm-12"
                />

                {{-- Warranty months + unit-suffix addon --}}
                <x-form.row
                    :label="trans('admin/hardware/form.warranty')"
                    name="warranty_months"
                    input_div_class="col-md-9"
                >
                    <x-slot:input>
                        <div class="input-group col-md-4 col-sm-6" style="padding-left: 0;">
                            <input
                                class="form-control"
                                type="text"
                                name="warranty_months"
                                id="warranty_months"
                                value="{{ old('warranty_months', $item->warranty_months) }}"
                                maxlength="3"
                            />
                            <span class="input-group-addon">{{ trans('admin/hardware/form.months') }}</span>
                        </div>
                    </x-slot:input>
                </x-form.row>
                <x-form.row
                    :label="trans('admin/hardware/form.expected_checkin')"
                    name="expected_checkin"
                    type="datetimepicker"
                    :item="$item"
                    :default_now="false"
                    input_div_class="input-group col-md-5"
                />
                {{-- Next audit date. The help block is hand-rolled below
                     the row rather than piped through :help_html so it
                     renders at col-md-8 width (readable) instead of
                     inheriting the col-md-4 input column's narrow width.
                     Static-attribute {!! !!} form is required — the
                     dynamic :help_html="trans(...)" binding runs through
                     BladeCompiler::sanitizeComponentAttribute() and
                     escapes the <code> tags in the translation to
                     literal &lt;code&gt; entities. --}}
                <x-form.row
                    :label="trans('general.next_audit_date')"
                    name="next_audit_date"
                    type="datepicker"
                    :item="$item"
                    input_div_class="input-group col-md-4"
                />
                <div class="form-group">
                    <div class="col-md-8 col-md-offset-3">
                        <p class="help-block">{!! trans('general.next_audit_date_help') !!}</p>
                    </div>
                </div>
                {{-- BYOD. The pre-rewrite markup read old('remote', $item->byod)
                     for its checked state, likely a copy-paste from a legacy
                     'remote' field — so byod ticks silently got lost on
                     validation redisplay. The component's built-in state
                     logic reads old('byod', $item->byod) and restores the
                     tick correctly. --}}
                <x-form.checkbox-row
                    name="byod"
                    :label="trans('general.byod')"
                    :help_text="trans('general.byod_help')"
                    :item="$item"
                />

        <x-form.checkbox-row
            name="requestable"
            :label="trans('admin/hardware/general.requestable')"
            :item="$item"
        />
    </x-form.section>

            <x-slot:customfooter>
                <x-redirect_submit_options
                    index_route="hardware.index"
                    :button_label="trans('general.save')"
                    :options="[
                        'back' => trans('admin/hardware/form.redirect_to_type', ['type' => trans('general.previous_page')]),
                        'index' => trans('admin/hardware/form.redirect_to_all', ['type' => 'assets']),
                        'item' => trans('admin/hardware/form.redirect_to_type', ['type' => trans('general.asset')]),
                        'other_redirect' => trans('admin/hardware/form.redirect_to_type', ['type' => trans('general.asset') . ' ' . trans('general.asset_model')]),
                    ]"
                />
            </x-slot:customfooter>
        </x-box>
    </x-form>
</x-container>

@stop

@section('moar_scripts')



<script nonce="{{ csrf_token() }}">

    @if(Request::has('model_id'))
        //TODO: Refactor custom fields to use Livewire, populate from server on page load when requested with model_id
    $(document).ready(function() {
        fetchCustomFields()
    });
    @endif

    var transformed_oldvals={};

    function fetchCustomFields() {
        //save custom field choices
        var oldvals = $('#custom_fields_content').find('input,select,textarea').serializeArray();
        for(var i in oldvals) {
            transformed_oldvals[oldvals[i].name]=oldvals[i].value;
        }

        var modelid = $('#model_select_id').val();
        if (modelid == '') {
            $('#custom_fields_content').html("");
        } else {

            $.ajax({
                type: 'GET',
                url: "{{ config('app.url') }}/models/" + modelid + "/custom_fields",
                headers: {
                    "X-Requested-With": 'XMLHttpRequest',
                    "X-CSRF-TOKEN": $('meta[name="csrf-token"]').attr('content')
                },
                _token: "{{ csrf_token() }}",
                dataType: 'html',
                success: function (data) {
                    $('#custom_fields_content').html(data);
                    $('#custom_fields_content select').select2(); //enable select2 on any custom fields that are select-boxes
                    // Re-init eonasdan datetimepickers on any DATE/DATETIME
                    // custom fields that came with the new HTML. Without
                    // this, the pickers would just be plain text inputs
                    // until page reload.
                    window.snipeitInitDatetimepickers('#custom_fields_content');
                    // Same for the MAC-address input mask on any format=MAC
                    // custom fields in the fresh partial. See
                    // resources/assets/js/snipeit.js for the mask logic.
                    window.snipeitInitMacAddressMask('#custom_fields_content');
                    //now re-populate the custom fields based on the previously saved values
                    $('#custom_fields_content').find('input,select,textarea').each(function (index,elem) {
                        if(transformed_oldvals[elem.name]) {
                            if (elem.type === 'checkbox' || elem.type === 'radio'){
                                let shouldBeChecked = oldvals.find(oldValElement => {
                                    return oldValElement.name === elem.name && oldValElement.value === $(elem).val();
                                });

                                if (shouldBeChecked){
                                    $(elem).prop('checked', true);
                                }

                                return;
                            }
                             {{-- If there already *is* is a previously-input 'transformed_oldvals' handy,
                                  overwrite with that previously-input value *IF* this is an edit of an existing item *OR*
                                  if there is no new default custom field value coming from the model --}}
                            if({{ $item->id ? 'true' : 'false' }} || $(elem).val() == '') {
                                $(elem).val(transformed_oldvals[elem.name]).trigger('change'); //the trigger is for select2-based objects, if we have any
                            }
                        }

                    });
                }
            });
        }
    }

    // Sections are chosen for this item only. A hidden section of a new item is
    // not sent; on an existing item its saved values are kept as they are, and
    // what was typed before hiding it is dropped. Mandatory replacement is the
    // exception: its option says whether the item has one.
    (function () {
        const chooser = document.querySelector('[data-form-sections]');
        const keepValues = chooser.hasAttribute('data-keep-values');
        const option = name => chooser.querySelector('[data-section="' + name + '"]');

        function show(name) {
            const section = document.getElementById('section-' + name);
            const open = option(name).checked;
            section.hidden = !open;
            section.disabled = !open && !keepValues;

            const required = section.querySelector('#replacement-required');
            if (required && required.checked !== open) {
                required.checked = open;
                required.dispatchEvent(new Event('change', {bubbles: true}));
            }
            const removed = chooser.querySelector('[data-replacement-removed]');
            if (required && removed) {
                removed.hidden = open;
            }
        }

        function dropTyped(section) {
            section.querySelectorAll('input:not([type=hidden]), textarea').forEach(input => {
                if (['checkbox', 'radio'].includes(input.type)) {
                    input.checked = input.defaultChecked;
                } else {
                    input.value = input.type === 'file' ? '' : input.defaultValue;
                }
            });
            section.querySelectorAll('select').forEach(select => {
                const saved = [...select.options].find(option => option.defaultSelected);
                // Lists filled by search only hold what was picked.
                const first = select.matches('.js-data-ajax') ? '' : select.options[0]?.value ?? '';
                select.value = saved ? saved.value : first;
                $(select).trigger('change.select2');
            });
        }

        chooser.addEventListener('change', function (event) {
            const name = event.target.dataset.section;
            // A new item is either handed over now or sent by courier.
            const other = {assignment: 'shipment', shipment: 'assignment'}[name];
            if (event.target.checked && other && option(other) && option(other).checked) {
                option(other).checked = false;
                show(other);
            }
            if (!event.target.checked && keepValues) {
                dropTyped(document.getElementById('section-' + name));
            }
            show(name);
            if (name === 'shipment' && event.target.checked) {
                useAssigneeAsRecipient();
            }
            if (event.target.checked) {
                $('#section-' + name).find('select').trigger('change.select2');
            }
        });

        function useAssigneeAsRecipient() {
            const recipient = document.querySelector('#section-shipment [name="recipient_id"]');
            const assignee = document.querySelector('#section-assignment [name="assigned_user"]')?.selectedOptions[0];
            const type = document.querySelector('#section-assignment [name="checkout_to_type"]:checked')?.value;
            if (type !== 'user' || !assignee?.value || recipient.value) {
                return;
            }
            if (!Array.from(recipient.options).some(entry => entry.value === assignee.value)) {
                recipient.add(new Option(assignee.text, assignee.value));
            }
            recipient.value = assignee.value;
            $(recipient).trigger('change.select2');
        }

        // The replacement fields set themselves up when the page is ready.
        document.addEventListener('DOMContentLoaded', () => chooser.querySelectorAll('[data-section]').forEach(input => show(input.dataset.section)));
    })();

    function user_add(status_id) {

        if (status_id != '') {
            $(".status_spinner").css("display", "inline");
            $.ajax({
                url: "{{config('app.url') }}/api/v1/statuslabels/" + status_id + "/deployable",
                headers: {
                    "X-Requested-With": 'XMLHttpRequest',
                    "X-CSRF-TOKEN": $('meta[name="csrf-token"]').attr('content')
                },
                success: function (data) {
                    $(".status_spinner").css("display", "none");
                    $("#selected_status_status").fadeIn();

                    if (data == true) {
                        var checkoutType = $('input[name=checkout_to_type]:checked').val() || 'user';
                        $("#assignto_selector").show();
                        $("#assigned_user").toggle(checkoutType === 'user');
                        $("#assigned_asset").toggle(checkoutType === 'asset');
                        $("#assigned_location").toggle(checkoutType === 'location');

                        $("#selected_status_status").removeClass('text-danger');
                        $("#selected_status_status").addClass('text-success');
                        $("#selected_status_status").html('<x-icon type="checkmark" /> {{ trans_choice('admin/hardware/form.asset_deployable', 1)}}');

                    } else {
                        $("#assignto_selector").hide();
                        $("#assigned_user").hide();
                        $("#assigned_asset").hide();
                        $("#assigned_location").hide();
                        $("#selected_status_status").removeClass('text-success');
                        $("#selected_status_status").addClass('text-danger');
                        $("#selected_status_status").html('<x-icon type="warning" /> {{ (($item->assigned_to!='') && ($item->assigned_type!='') && ($item->deleted_at == '')) ? trans_choice('admin/hardware/form.asset_not_deployable_checkin', 1) : trans('admin/hardware/form.asset_not_deployable')  }} ');
                    }
                }
            });
        }
    }


    $(function () {
        //grab custom fields for this model whenever model changes.
        $('#model_select_id').on("change", fetchCustomFields);

        //initialize assigned user/loc/asset based on statuslabel's statustype
        @unless ($item->details_pending)
        user_add($(".status_id option:selected").val());
        @endunless

        //whenever statuslabel changes, update assigned user/loc/asset
        $(".status_id").on("change", function () {
            user_add($(".status_id").val());
        });

        @if (isset($cloned_model))
            @if ($snipeSettings->auto_increment_assets == '1')
                $('input[name="serials[1]"]').trigger('focus');
            @else
                $('#asset_tag').trigger('focus');
            @endif
        @endif
    });


    // The tag builder says which type and location the item has.
    document.addEventListener('tag-type', function (event) {
        const field = document.getElementById('operating-system-field');
        field.hidden = !event.detail.computer;
        field.querySelector('input').disabled = field.hidden;
    });

    let taggedLocation = null;
    document.addEventListener('tag-site', function (event) {
        const site = event.detail;
        const select = document.querySelector('[name="rtd_location_id"]');
        // Suggested as the default location, unless someone chose another one.
        if (!site || !select || (select.value && select.value !== String(taggedLocation))) {
            return;
        }
        if (!Array.from(select.options).some(option => option.value === String(site.location_id))) {
            select.add(new Option(site.name, site.location_id));
        }
        select.value = taggedLocation = String(site.location_id);
        $(select).trigger('change');
    });

    // Extra rows follow the first tag as the builder changes it.
    document.addEventListener('livewire:initialized', function () {
        const firstTag = document.getElementById('asset_tag');
        let sent = firstTag.value;
        firstTag.addEventListener('input', function () {
            if (firstTag.value !== sent && document.querySelector('[name^="asset_tags["]:not(#asset_tag)')) {
                Livewire.dispatch('firstTagChanged', { firstTag: firstTag.value });
            }
            sent = firstTag.value;
        });
    });

    {{-- Additional tag/serial row add/remove now lives in the
         asset-additional-tags Livewire component. The plus button in the
         outer blade dispatches an 'addTagRow' event to that component;
         each rendered row has its own remove button wired via wire:click.
         The pre-Livewire jQuery string-HTML injection that used to be
         here was deleted in that sweep. --}}
</script>
@stop

@if (! $item->id)
    @push('js')
        <script nonce="{{ csrf_token() }}">
            // Pre-fill the asset name from the selected model, unless the
            // person already typed their own name.
            $(function () {
                const nameInput = document.querySelector('[name="name"]');
                const modelSelect = $('[name="model_id"]');
                if (!nameInput || !modelSelect.length) {
                    return;
                }
                let lastFilled = null;
                modelSelect.on('change', async function () {
                    const modelId = this.value;
                    const typedByPerson = nameInput.value.trim() !== '' && nameInput.value !== lastFilled;
                    if (!modelId || typedByPerson) {
                        return;
                    }
                    try {
                        const response = await fetch(@json(url('api/v1/models')) + '/' + encodeURIComponent(modelId), {
                            headers: {
                                'Accept': 'application/json',
                                'X-Requested-With': 'XMLHttpRequest',
                                'X-CSRF-TOKEN': @json(csrf_token()),
                            },
                        });
                        if (!response.ok) {
                            return;
                        }
                        const model = await response.json();
                        if (model && model.name && (nameInput.value.trim() === '' || nameInput.value === lastFilled)) {
                            const holder = document.createElement('textarea');
                            holder.innerHTML = model.name;
                            nameInput.value = holder.value;
                            lastFilled = nameInput.value;
                        }
                    } catch (error) {
                        // The name stays empty; the server uses the model name on save.
                    }
                });
            });
        </script>
    @endpush
@endif

