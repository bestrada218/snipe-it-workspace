<?php

namespace Tests\Feature\AssetReturns;

use App\Models\Actionlog;
use App\Models\Asset;
use App\Models\AssetReturn;
use App\Models\Group;
use App\Models\Location;
use App\Models\User;
use App\Services\AssetReturns;
use App\Services\AssetShipments;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class AssetReturnReliabilityTest extends TestCase
{
    public function test_a_person_limited_to_a_location_can_receive_at_the_partner_warehouse(): void
    {
        [$office, $partner] = Location::factory()->count(2)->create()->all();
        $this->settings->set(['return_partner_location_id' => $partner->id]);
        $group = Group::factory()->create(['scope_location_id' => $office->id]);
        $actor = User::factory()->admin()->create(['location_id' => $office->id]);
        $actor->groups()->attach($group);
        $person = User::factory()->create(['location_id' => $office->id]);
        $asset = Asset::factory()->assignedToUser($person)->create(['location_id' => $office->id]);
        $this->actingAs($actor);
        $return = AssetReturns::create($person, [
            'reason' => 'termination',
            'items' => ['asset-'.$asset->id => ['include' => 1, 'destination' => 'partner', 'previously_with_partner' => '1']],
        ], $actor);

        AssetReturns::markShippingStep($return, $actor, 'warehouse_arrived_at');

        $moved = Asset::withoutGlobalScopes()->find($asset->id);
        $this->assertSame($partner->id, (int) $moved->location_id);
        $this->assertNull($moved->assigned_to);
    }

    public function test_an_item_checked_in_meanwhile_still_goes_to_the_warehouse_and_the_history_says_so(): void
    {
        [$return, $asset, $warehouse, $actor] = $this->storageReturn();
        $asset->forceFill(['assigned_to' => null, 'assigned_type' => null])->save();

        AssetReturns::store($return->items->first(), $actor);

        $this->assertSame($warehouse->id, (int) $asset->refresh()->warehouse_location_id);
        $this->assertNotNull($return->refresh()->completed_at);
        $this->assertTrue(Actionlog::where('item_type', Asset::class)->where('item_id', $asset->id)->where('note', trans('asset-returns.log_not_held', ['id' => $return->id]))->exists());
    }

    public function test_nothing_is_stored_in_a_deleted_warehouse(): void
    {
        [$return, , $warehouse, $actor] = $this->storageReturn();
        $warehouse->delete();

        $this->expectException(ValidationException::class);
        AssetReturns::store($return->items->first(), $actor);
    }

    public function test_approvers_outside_a_persons_locations_are_still_offered(): void
    {
        [$office, $elsewhere] = Location::factory()->count(2)->create()->all();
        $approver = User::factory()->create(['location_id' => $elsewhere->id]);
        $this->settings->set(['purchase_approvers' => [$approver->id]]);
        $actor = User::factory()->admin()->create(['location_id' => $office->id]);
        $actor->groups()->attach(Group::factory()->create(['scope_location_id' => $office->id]));
        $this->actingAs($actor);

        $this->assertSame([$approver->id], AssetShipments::purchaseApprovers()->modelKeys());
    }

    /** @return array{0: AssetReturn, 1: Asset, 2: Location, 3: User} */
    private function storageReturn(): array
    {
        $warehouse = Location::factory()->create();
        $actor = User::factory()->superuser()->create();
        $person = User::factory()->create();
        $asset = Asset::factory()->assignedToUser($person)->create();
        $this->actingAs($actor);
        $return = AssetReturns::create($person, [
            'reason' => 'termination',
            'items' => ['asset-'.$asset->id => ['include' => 1, 'destination' => 'storage', 'location_id' => $warehouse->id]],
        ], $actor);

        return [$return, $asset, $warehouse, $actor];
    }
}
