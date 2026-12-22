<?php

namespace Tests\Feature\Assets\Ui;

use App\Models\Asset;
use App\Models\AssetModel;
use App\Models\CustomField;
use App\Models\CustomFieldset;
use App\Models\Location;
use App\Models\Statuslabel;
use App\Models\User;
use App\Services\AssetTagCodes;
use App\Services\AssetTagSite;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class FixedAssetBatchTest extends TestCase
{
    private function site(string $code, array $location = []): AssetTagSite
    {
        $state = Location::where('tag_code', 'CA')->first() ?? Location::factory()->create(['name' => 'California', 'tag_code' => 'CA']);

        $created = Location::factory()->create($location + ['parent_id' => $state->id, 'tag_code' => $code]);

        return AssetTagCodes::sites()->get($created->id);
    }

    private function add(AssetTagSite $site, array $rows): TestResponse
    {
        $this->actingAs(User::factory()->superuser()->create());

        return $this->post(route('hardware.batch.store'), ['site_id' => $site->id, 'rows' => $rows]);
    }

    public function test_page_renders(): void
    {
        $this->site('NC', ['name' => 'North office']);
        $this->site('WH', ['name' => 'Warehouse', 'is_storage' => true]);

        $this->actingAs(User::factory()->superuser()->create())->get(route('hardware.batch.create'))
            ->assertOk()->assertSee('North office')->assertSee('AP · Access point')->assertDontSee('Warehouse","location_id', false);
    }

    public function test_requires_permission(): void
    {
        $this->actingAs(User::factory()->viewAssets()->create())->get(route('hardware.batch.create'))->assertForbidden();
        $this->actingAs(User::factory()->createAssets()->create())->post(route('hardware.batch.store'))->assertForbidden();
    }

    public function test_items_are_added_at_the_location_with_their_tags(): void
    {
        $this->settings->set(['asset_tag_format' => 'location']);
        $site = $this->site('NC');
        Asset::factory()->create(['asset_tag' => 'CA-NC-VC-004']);

        $this->add($site, [['quantity' => 1, 'type' => 'VC'], ['quantity' => 1, 'type' => 'AP'], ['quantity' => 1, 'type' => 'VC'], ['quantity' => '', 'type' => '']])
            ->assertSessionHasNoErrors()->assertSessionHas('forget_table_search')
            ->assertRedirect(route('hardware.index', ['pending_details' => 1, 'locations' => [$site->location_id]]));

        $added = Asset::where('details_pending', true)->orderBy('asset_tag')->get();
        $this->assertSame(['CA-NC-AP-001', 'CA-NC-VC-005', 'CA-NC-VC-006'], $added->pluck('asset_tag')->all());
        foreach ($added as $asset) {
            $this->assertSame($site->location_id, (int) $asset->location_id);
            $this->assertTrue($asset->checkedOutToLocation());
            $this->assertSame('details', $asset->status->workflow_key);
        }

        // They already count as fixed assets of the location, and can be listed apart.
        $this->actingAsForApi(User::factory()->superuser()->create());
        $this->getJson(route('api.assets.index', ['inventory_view' => 'fixed-assets', 'locations' => [$site->location_id]]))->assertJsonPath('total', 3);
        $this->getJson(route('api.assets.index', ['pending_details' => 1]))->assertJsonPath('total', 3);
        $this->getJson(route('api.assets.index', ['exclude_fixed' => 1]))->assertJsonPath('total', 1);
    }

    public function test_the_previous_tag_format_also_works(): void
    {
        $this->add($this->site('NC'), [['quantity' => 2, 'type' => 'SP']])->assertSessionHasNoErrors();

        $this->assertSame(['CA-001-SP', 'CA-002-SP'], Asset::orderBy('asset_tag')->pluck('asset_tag')->all());
    }

    public function test_nothing_is_added_when_a_row_is_wrong(): void
    {
        $site = $this->site('NC');
        $this->add($site, [['quantity' => 2, 'type' => 'SP'], ['quantity' => 1, 'type' => 'ZZ']])->assertSessionHasErrors('rows.1.type');
        $this->add($site, [['quantity' => 150, 'type' => 'SP'], ['quantity' => 60, 'type' => 'AP']])->assertSessionHasErrors('rows');
        $this->add($this->site('WH', ['is_storage' => true]), [['quantity' => 1, 'type' => 'SP']])->assertSessionHasErrors('site_id');

        $this->assertSame(0, Asset::count());
    }

    public function test_an_item_is_completed_when_it_gets_its_model(): void
    {
        $this->add($this->site('NC'), [['quantity' => 1, 'type' => 'AP']]);
        $asset = Asset::firstOrFail();
        $form = ['asset_tags' => [1 => $asset->asset_tag], 'status_id' => $asset->status_id, 'name' => $asset->name, 'rtd_location_id' => $asset->rtd_location_id];

        // Saved without a model: the note stays and it is still pending.
        $this->put(route('hardware.update', $asset), $form + ['notes' => 'On the ceiling'])->assertSessionHasNoErrors();
        $this->assertTrue($asset->refresh()->details_pending);
        $this->assertSame('On the ceiling', $asset->notes);

        // The model needs a serial number.
        $model = AssetModel::factory()->create(['name' => 'UniFi U6 Pro', 'require_serial' => 1]);
        $this->put(route('hardware.update', $asset), ['notes' => 'Next to the door'] + $form + ['model_id' => $model->id])->assertSessionHasNoErrors()
            ->assertSessionHas('warning', trans('asset-batch.saved_pending', ['tag' => $asset->asset_tag, 'missing' => trans('admin/hardware/form.serial')]));
        $this->assertTrue($asset->refresh()->details_pending);
        // What was typed is kept, and the form shows the model already chosen.
        $this->assertSame([$model->id, 'Next to the door', 'UniFi U6 Pro'], [(int) $asset->model_id, $asset->notes, $asset->name]);
        $this->assertSame('details', $asset->status->workflow_key);
        $this->get(route('hardware.edit', $asset))->assertOk()->assertSee('UniFi U6 Pro')->assertSee('data-pending-details', false);

        $this->put(route('hardware.update', $asset), $form + ['model_id' => $model->id, 'serials' => [1 => 'SN-AP-1']])->assertSessionHasNoErrors();
        $asset->refresh();
        $this->assertFalse($asset->details_pending);
        $this->assertSame('ready', Statuslabel::find($asset->status_id)->workflow_key);
        $this->assertTrue($asset->checkedOutToLocation());
        $this->get(route('hardware.show', $asset))->assertOk();
    }

    public function test_placeholder_models_are_not_offered(): void
    {
        $this->add($this->site('NC'), [['quantity' => 1, 'type' => 'AP']]);

        $this->actingAsForApi(User::factory()->superuser()->create())->getJson(route('api.models.selectlist'))
            ->assertOk()->assertJsonPath('total_count', 0);
    }

    public function test_sending_the_same_form_again_adds_nothing(): void
    {
        $site = $this->site('NC');
        $this->actingAs(User::factory()->superuser()->create());
        $form = ['form_id' => (string) Str::uuid(), 'site_id' => $site->id, 'rows' => [['quantity' => 2, 'type' => 'ZZ']]];

        // A form with errors can be corrected and sent again.
        $this->post(route('hardware.batch.store'), $form)->assertSessionHasErrors('rows.0.type');
        $form['rows'][0]['type'] = 'TV';
        $this->post(route('hardware.batch.store'), $form)->assertSessionHas('success');
        $this->post(route('hardware.batch.store'), $form)->assertRedirect()->assertSessionHas('warning', trans('asset-batch.already_added'));
        $this->assertSame(2, Asset::count());

        $this->post(route('hardware.batch.store'), ['form_id' => (string) Str::uuid()] + $form)->assertSessionHas('success');
        $this->assertSame(4, Asset::count());
    }

    public function test_required_custom_fields_keep_the_item_pending_but_can_be_saved_later(): void
    {
        $this->add($this->site('NC'), [['quantity' => 1, 'type' => 'AP']]);
        $asset = Asset::firstOrFail();
        // It uses a column that exists: adding one would end the transaction of
        // the test.
        $field = CustomField::factory()->make(['name' => 'Ceiling height'])->forceFill(['db_column' => 'order_number']);
        $field->saveQuietly();
        $fieldset = CustomFieldset::factory()->create();
        $fieldset->fields()->attach($field, ['order' => 1, 'required' => true]);
        $model = AssetModel::factory()->create(['require_serial' => 1, 'fieldset_id' => $fieldset->id]);

        $this->getJson(route('hardware.required_details', [$asset, 'model_id' => $model->id]))
            ->assertOk()->assertJsonPath('*.input', ['model_id', 'serials[1]', $field->db_column_name()]);

        $form = ['asset_tags' => [1 => $asset->asset_tag], 'status_id' => $asset->status_id, 'model_id' => $model->id, 'serials' => [1 => 'SN-1']];
        $this->put(route('hardware.update', $asset), $form)->assertSessionHasNoErrors()->assertSessionHas('warning');
        $this->assertTrue($asset->refresh()->details_pending);
        $this->assertSame('SN-1', $asset->serial);

        $this->put(route('hardware.update', $asset), $form + [$field->db_column_name() => '3 m'])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertFalse($asset->refresh()->details_pending);

        // Once complete, the required details cannot be removed.
        $this->put(route('hardware.update', $asset), $form)->assertSessionHasErrors($field->db_column_name());
    }

    public function test_the_required_details_need_permission_to_edit(): void
    {
        $asset = Asset::factory()->create();

        $this->actingAs(User::factory()->viewAssets()->create())->getJson(route('hardware.required_details', $asset))->assertForbidden();
    }
}
