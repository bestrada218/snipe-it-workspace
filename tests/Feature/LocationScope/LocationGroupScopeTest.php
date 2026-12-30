<?php

namespace Tests\Feature\LocationScope;

use App\Models\Asset;
use App\Models\AssetModel;
use App\Models\AssetReturn;
use App\Models\Group;
use App\Models\License;
use App\Models\Location;
use App\Models\User;
use App\Services\AssetCsvImport;
use App\Services\AssetTagCodes;
use App\Services\AssetTagSite;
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

    public function test_scoped_user_adds_in_bulk_only_inside_their_tree(): void
    {
        $inside = $this->tagSite('NO', $this->northFloor);
        $outside = $this->tagSite('SO', $this->south);
        $user = $this->scopedUser(User::factory()->viewAssets()->createAssets()->editAssets()->checkoutAssets(), $this->north);
        $rows = [['quantity' => 2, 'type' => 'TV']];
        $model = AssetModel::factory()->create(['require_serial' => 0]);

        $this->actingAs($user)->get(route('hardware.batch.create'))->assertOk()
            ->assertSee($this->northFloor->name)->assertDontSee($this->south->name);
        $this->post(route('hardware.batch.store'), ['site_id' => $outside->id, 'rows' => $rows])->assertSessionHasErrors('site_id');
        $this->assertSame(0, Asset::count());

        $this->post(route('hardware.batch.store'), ['site_id' => $inside->id, 'rows' => $rows])->assertSessionHasNoErrors()->assertSessionHas('success');
        $asset = Asset::firstWhere('asset_tag', 'CA-NO-TV-001');
        $this->assertSame($this->northFloor->id, (int) $asset->location_id);

        // They can also complete it.
        $this->get(route('hardware.edit', $asset))->assertOk();
        $this->put(route('hardware.update', $asset), [
            'asset_tags' => [1 => $asset->asset_tag],
            'status_id' => $asset->status_id,
            'rtd_location_id' => $asset->rtd_location_id,
            'model_id' => $model->id,
        ])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertFalse($asset->refresh()->details_pending);

        // The list says what the other one is missing.
        $this->actingAsForApi($user)->getJson(route('api.assets.index', ['pending_details' => 1]))
            ->assertJsonPath('total', 1)->assertJsonPath('rows.0.missing_details', [trans('admin/hardware/form.model')]);
    }

    public function test_scoped_user_imports_only_inside_their_tree(): void
    {
        $this->tagSite('NO', $this->northFloor);
        $this->tagSite('SO', $this->south);
        AssetModel::factory()->create(['name' => 'Latitude', 'require_serial' => 0]);
        Asset::factory()->create(['asset_tag' => 'CA-SO-LP-001', 'serial' => 'SN-SOUTH', 'location_id' => $this->south->id]);

        $this->actingAs($this->scopedUser(User::factory()->viewAssets()->createAssets(), $this->north));
        $rows = AssetCsvImport::parse(implode("\n", [
            'State,Location,Type,Model,Asset tag,Serial number',
            'CA,NO,LP,Latitude,,SN-1',
            'CA,SO,LP,Latitude,,SN-2',
            'CA,NO,LP,Latitude,,SN-SOUTH',
        ]));
        $results = AssetCsvImport::analyze($rows);

        $this->assertSame([AssetCsvImport::ADD, AssetCsvImport::ERROR, AssetCsvImport::DUPLICATE], array_column($results, 'result'));
        $this->assertStringNotContainsString('CA-SO-LP-001', implode(' ', $results[2]['reasons']));
        $this->assertSame(1, AssetCsvImport::run($rows, auth()->user())['added']);
        $this->assertSame(1, Asset::count());
        $this->assertSame(2, Asset::withoutGlobalScopes()->count());
    }

    public function test_scoped_user_only_gets_the_tag_codes_of_their_tree(): void
    {
        $this->tagSite('NO', $this->northFloor);
        $this->tagSite('SO', $this->south);
        $user = $this->scopedUser(User::factory()->viewAssets()->createAssets(), $this->north);

        $this->actingAs($user)->get(route('hardware.create'))->assertOk()->assertSee($this->northFloor->name)->assertDontSee($this->south->name);
        $this->get(route('guide.asset-tags'))->assertOk()->assertSee('CA-NO')->assertDontSee('CA-SO');
        foreach (['settings.asset_tag_migration.index', 'settings.asset_tags.index'] as $page) {
            $this->get(route($page))->assertForbidden();
        }
    }

    public function test_scoped_user_only_sees_and_changes_returns_of_their_tree(): void
    {
        $inside = AssetReturn::factory()->create(['user_id' => User::factory()->create(['location_id' => $this->northFloor->id])->id, 'ticket_number' => 'INSIDE-TICKET']);
        $outside = AssetReturn::factory()->create(['user_id' => User::factory()->create(['location_id' => $this->south->id])->id, 'ticket_number' => 'OUTSIDE-TICKET']);
        $user = $this->scopedUser(User::factory()->viewAssets()->checkinAssets(), $this->north);

        $this->actingAs($user)->get(route('returns.index'))->assertOk()->assertSee('INSIDE-TICKET')->assertDontSee('OUTSIDE-TICKET');
        $this->get(route('returns.show', $inside))->assertOk();
        $this->get(route('returns.show', $outside))->assertNotFound();
        $this->post(route('returns.notes', $outside), ['note' => 'Out of scope'])->assertNotFound();
        $this->post(route('returns.cancel', $outside))->assertNotFound();
        $this->assertNull($outside->fresh()?->cancelled_at);
    }

    private function tagSite(string $code, Location $location): AssetTagSite
    {
        $this->settings->set(['asset_tag_format' => 'location']);
        $state = Location::where('tag_code', 'CA')->first() ?? Location::factory()->create(['name' => 'California', 'tag_code' => 'CA']);
        Location::whereKey($location->parent_id ?? $location->id)->update(['parent_id' => $state->id]);
        $location->forceFill(['tag_code' => $code])->saveQuietly();

        return AssetTagCodes::sites()->get($location->id);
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
