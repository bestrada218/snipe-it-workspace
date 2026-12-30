<?php

namespace Tests\Feature\Assets;

use App\Models\Actionlog;
use App\Models\Asset;
use App\Models\AssetModel;
use App\Models\AssetShipment;
use App\Models\Location;
use App\Models\StatusLabel;
use App\Models\User;
use Tests\TestCase;

class AssetReliabilityTest extends TestCase
{
    private function editor(): User
    {
        return User::factory()->viewAssets()->editAssets()->deleteAssets()->checkoutAssets()->create();
    }

    public function test_an_edit_that_checks_in_keeps_every_change_in_history(): void
    {
        $asset = Asset::factory()->assignedToUser()->create(['name' => 'Before', 'serial' => 'OLD-SERIAL']);

        $this->actingAs($this->editor())->put(route('hardware.update', $asset), [
            'name' => 'After',
            'serials' => [1 => 'NEW-SERIAL'],
            'asset_tags' => [1 => $asset->asset_tag],
            'model_id' => $asset->model_id,
            'status_id' => StatusLabel::factory()->archived()->create()->id,
        ]);

        $asset->refresh();
        $this->assertNull($asset->assigned_to);
        $this->assertSame('After', $asset->name);
        $logs = Actionlog::where('item_type', Asset::class)->where('item_id', $asset->id)->get();
        $update = json_decode($logs->firstWhere('action_type', 'update')->log_meta, true);
        $this->assertSame('NEW-SERIAL', $update['serial']['new']);
        $this->assertSame('After', $update['name']['new']);
        $this->assertNotNull($logs->firstWhere('action_type', 'checkin from'));
    }

    public function test_a_stale_blank_location_does_not_clear_an_assigned_asset(): void
    {
        $location = Location::factory()->create();
        $asset = Asset::factory()->assignedToUser()->create(['location_id' => $location->id]);

        $this->actingAs($this->editor())->put(route('hardware.update', $asset), [
            'location_id' => '',
            'asset_tags' => [1 => $asset->asset_tag],
            'model_id' => $asset->model_id,
            'status_id' => $asset->status_id,
        ]);

        $this->assertSame($location->id, $asset->refresh()->location_id);
    }

    public function test_an_asset_with_an_open_shipment_or_assigned_assets_is_not_deleted(): void
    {
        $shipped = AssetShipment::factory()->create()->asset;
        $holder = Asset::factory()->create();
        Asset::factory()->create(['assigned_to' => $holder->id, 'assigned_type' => Asset::class]);

        foreach ([$shipped, $holder] as $asset) {
            $this->actingAs($this->editor())->delete(route('hardware.destroy', $asset))->assertSessionHas('error');
            $this->actingAs($this->editor())->post(route('hardware.bulkdelete.store'), ['ids' => [$asset->id]])->assertSessionHas('error');
            $this->assertNotSoftDeleted($asset);
        }
        foreach ([$shipped, $holder] as $asset) {
            $this->actingAsForApi($this->editor())->deleteJson(route('api.assets.destroy', $asset))->assertStatusMessageIs('error');
            $this->assertNotSoftDeleted($asset);
        }
    }

    public function test_two_assets_cannot_hold_each_other(): void
    {
        $holder = Asset::factory()->create();
        $held = Asset::factory()->create(['assigned_to' => $holder->id, 'assigned_type' => Asset::class]);

        $this->actingAsForApi($this->editor())
            ->postJson(route('api.asset.checkout', $holder), [
                'checkout_to_type' => 'asset',
                'assigned_asset' => $held->id,
            ])
            ->assertStatusMessageIs('error');

        $this->assertNull($holder->refresh()->assigned_to);
    }

    public function test_an_item_waiting_for_details_can_be_cloned(): void
    {
        $asset = Asset::factory()->create(['details_pending' => true]);

        $this->actingAs(User::factory()->superuser()->create())
            ->get(route('clone/hardware', $asset))
            ->assertOk();
    }

    public function test_bulk_checkout_assigns_nothing_when_one_asset_cannot_go(): void
    {
        $free = Asset::factory()->create();
        $shipped = AssetShipment::factory()->create()->asset;

        $this->actingAs(User::factory()->superuser()->create())
            ->post(route('hardware.bulkcheckout.store'), [
                'selected_assets' => [$free->id, $shipped->id],
                'checkout_to_type' => 'user',
                'assigned_user' => User::factory()->create()->id,
            ])
            ->assertSessionHas('error');

        $this->assertNull($free->refresh()->assigned_to);
    }

    public function test_text_that_is_not_a_price_does_not_erase_the_price(): void
    {
        $asset = Asset::factory()->create(['purchase_cost' => 250]);

        foreach (['N/A', '1.200,50'] as $text) {
            $this->actingAs(User::factory()->superuser()->create())
                ->post(route('hardware/bulksave'), ['ids' => [$asset->id], 'purchase_cost' => $text]);
            $this->assertEquals(250, $asset->refresh()->purchase_cost);
        }
    }

    public function test_wrong_types_in_the_api_are_refused_without_an_error_page(): void
    {
        $this->actingAsForApi(User::factory()->superuser()->create())
            ->postJson(route('api.assets.store'), [
                'model_id' => AssetModel::factory()->create()->id,
                'status_id' => [StatusLabel::factory()->readyToDeploy()->create()->id],
                'name' => ['a'],
                'purchase_cost' => [1],
            ])
            ->assertOk()
            ->assertStatusMessageIs('error');
    }

    public function test_a_person_sees_their_own_signature_address(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('profile.signature.view', ['filename' => 'missing.png']))
            ->assertStatus(302);
    }

    public function test_dates_given_as_objects_are_saved_and_impossible_years_are_not(): void
    {
        $asset = Asset::factory()->create();
        $asset->asset_eol_date = now()->addDays(10);
        $this->assertTrue($asset->save(), (string) $asset->getErrors());

        $asset->next_audit_date = null;
        $asset->asset_eol_date = '99999-01-01';
        $this->assertFalse($asset->save());
    }
}
