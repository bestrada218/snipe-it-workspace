<?php

namespace Tests\Feature\LocationScope;

use App\Models\Asset;
use App\Models\Group;
use App\Models\License;
use App\Models\Location;
use App\Models\User;
use Database\Factories\UserFactory;
use Tests\TestCase;

class LocationGroupScopeTest extends TestCase
{
    private Location $north;

    private Location $northFloor;

    private Location $south;

    protected function setUp(): void
    {
        parent::setUp();

        $this->north = Location::factory()->create(['name' => 'North region']);
        $this->northFloor = Location::factory()->create(['name' => 'North region floor 3', 'parent_id' => $this->north->id]);
        $this->south = Location::factory()->create(['name' => 'South region']);
    }

    public function test_scoped_user_only_lists_assets_inside_their_location_tree(): void
    {
        $inRoot = $this->assetAt($this->north);
        $inChild = $this->assetAt($this->northFloor);
        $outside = $this->assetAt($this->south);

        $ids = collect($this->actingAsForApi($this->scopedUser(User::factory()->viewAssets(), $this->north))
            ->getJson(route('api.assets.index', ['limit' => 50]))
            ->assertOk()
            ->json('rows'))
            ->pluck('id');

        $this->assertTrue($ids->contains($inRoot->id));
        $this->assertTrue($ids->contains($inChild->id));
        $this->assertFalse($ids->contains($outside->id));
    }

    public function test_scoped_user_cannot_open_an_asset_outside_their_tree(): void
    {
        $user = $this->scopedUser(User::factory()->viewAssets(), $this->north);
        $inside = $this->assetAt($this->northFloor);
        $outside = $this->assetAt($this->south);

        $this->actingAs($user)
            ->get(route('hardware.show', $inside))
            ->assertOk();

        $this->actingAs($user)
            ->get(route('hardware.show', $outside))
            ->assertRedirect(route('hardware.index'))
            ->assertSessionHas('error');
    }

    public function test_scoped_user_cannot_move_an_asset_out_of_their_tree(): void
    {
        $asset = $this->assetAt($this->north);

        $this->actingAsForApi($this->scopedUser(User::factory()->viewAssets()->editAssets(), $this->north))
            ->patchJson(route('api.assets.update', $asset), ['location_id' => $this->south->id])
            ->assertOk()
            ->assertStatusMessageIs('error');

        $this->assertSame($this->north->id, (int) $asset->fresh()->location_id);
    }

    public function test_scoped_user_cannot_see_licenses(): void
    {
        License::factory()->create();

        $this->actingAs($this->scopedUser(User::factory()->viewLicenses(), $this->north))
            ->get(route('licenses.index'))
            ->assertForbidden();
    }

    public function test_two_scoped_groups_only_allow_their_common_locations(): void
    {
        $user = $this->scopedUser(User::factory()->viewAssets(), $this->north);
        $user->groups()->attach(Group::factory()->create(['scope_location_id' => $this->northFloor->id]));
        $inRoot = $this->assetAt($this->north);
        $inChild = $this->assetAt($this->northFloor);

        $ids = collect($this->actingAsForApi($user)
            ->getJson(route('api.assets.index', ['limit' => 50]))
            ->assertOk()
            ->json('rows'))
            ->pluck('id');

        $this->assertFalse($ids->contains($inRoot->id));
        $this->assertTrue($ids->contains($inChild->id));
    }

    public function test_scoped_user_without_a_location_can_still_use_the_app(): void
    {
        $user = $this->scopedUser(User::factory()->viewAssets(), $this->north, livesAtRoot: false);
        $inRoot = $this->assetAt($this->north);

        $this->actingAs($user)
            ->get(route('hardware.index'))
            ->assertOk();

        $this->actingAsForApi($user)
            ->getJson(route('api.assets.index', ['limit' => 50]))
            ->assertOk()
            ->assertJsonPath('rows.0.id', $inRoot->id);
    }

    public function test_scoped_user_cannot_see_people_outside_their_tree(): void
    {
        $inside = User::factory()->create(['location_id' => $this->northFloor->id]);
        $outside = User::factory()->create(['location_id' => $this->south->id]);

        $ids = collect($this->actingAsForApi($this->scopedUser(User::factory()->viewUsers(), $this->north))
            ->getJson(route('api.users.index', ['limit' => 50]))
            ->assertOk()
            ->json('rows'))
            ->pluck('id');

        $this->assertTrue($ids->contains($inside->id));
        $this->assertFalse($ids->contains($outside->id));
    }

    public function test_superuser_is_never_scoped(): void
    {
        $outside = $this->assetAt($this->south);
        $superuser = $this->scopedUser(User::factory()->superuser(), $this->north);

        $ids = collect($this->actingAsForApi($superuser)
            ->getJson(route('api.assets.index', ['limit' => 50]))
            ->assertOk()
            ->json('rows'))
            ->pluck('id');

        $this->assertTrue($ids->contains($outside->id));
    }

    private function scopedUser(UserFactory $factory, Location $root, bool $livesAtRoot = true): User
    {
        $user = $factory->create(['location_id' => $livesAtRoot ? $root->id : null]);
        $user->groups()->attach(Group::factory()->create(['scope_location_id' => $root->id]));

        return $user;
    }

    private function assetAt(Location $location): Asset
    {
        return Asset::factory()->create(['location_id' => $location->id, 'rtd_location_id' => $location->id]);
    }
}
