<?php

namespace Tests\Feature\Users\Ui;

use App\Models\Actionlog;
use App\Models\Asset;
use App\Models\Location;
use App\Models\User;
use Tests\TestCase;

class PeopleReliabilityTest extends TestCase
{
    public function test_merging_keeps_acceptances_on_their_item_and_closes_no_circle_of_managers(): void
    {
        $top = User::factory()->create();
        $middle = User::factory()->create(['manager_id' => $top->id]);
        $bottom = User::factory()->create(['manager_id' => $middle->id]);
        $asset = Asset::factory()->create();
        $log = Actionlog::factory()->create(['item_type' => Asset::class, 'item_id' => $asset->id, 'target_type' => User::class, 'target_id' => $top->id, 'action_type' => 'accepted']);

        $this->actingAs(User::factory()->superuser()->create())
            ->post(route('users.merge.save'), ['merge_into_id' => $bottom->id, 'ids_to_merge' => [$top->id, $bottom->id]])
            ->assertSessionHas('success');

        $this->assertSame($asset->id, (int) $log->refresh()->item_id);
        $this->assertSame($bottom->id, (int) $log->target_id);
        $this->assertNull($bottom->refresh()->manager_id);
        $this->assertSame($bottom->id, (int) $middle->refresh()->manager_id);
    }

    public function test_bulk_delete_of_someone_with_reports_changes_nothing(): void
    {
        $boss = User::factory()->create();
        User::factory()->create(['manager_id' => $boss->id]);
        $asset = Asset::factory()->assignedToUser($boss)->create();

        $this->actingAs(User::factory()->superuser()->create())
            ->post(route('users/bulksave'), ['ids' => [$boss->id], 'status_id' => $asset->status_id, 'delete_user' => 1])
            ->assertSessionHas('error');

        $this->assertSame($boss->id, (int) $asset->refresh()->assigned_to);
        $this->assertNotSoftDeleted($boss);
    }

    public function test_bulk_checkin_refuses_a_status_that_does_not_exist_and_returns_items_to_their_location(): void
    {
        $home = Location::factory()->create();
        $person = User::factory()->create();
        $asset = Asset::factory()->assignedToUser($person)->create(['rtd_location_id' => $home->id]);
        $admin = User::factory()->superuser()->create();

        $this->actingAs($admin)->post(route('users/bulksave'), ['ids' => [$person->id], 'status_id' => 999999])->assertSessionHas('error');
        $this->assertSame($person->id, (int) $asset->refresh()->assigned_to);

        $this->actingAs($admin)->post(route('users/bulksave'), ['ids' => [$person->id], 'status_id' => $asset->status_id])->assertSessionHas('success');
        $asset->refresh();
        $this->assertNull($asset->assigned_to);
        $this->assertSame($home->id, (int) $asset->location_id);
    }

    public function test_bulk_edit_says_which_records_were_not_saved(): void
    {
        $person = User::factory()->create(['start_date' => '2026-05-01', 'jobtitle' => 'Before']);

        $this->actingAs(User::factory()->superuser()->create())
            ->post(route('users/bulkeditsave'), ['ids' => [$person->id], 'jobtitle' => 'After', 'end_date' => '2026-01-01'])
            ->assertSessionHas('error');

        $this->assertSame('Before', $person->refresh()->jobtitle);
    }

    public function test_priority_person_is_saved_on_create(): void
    {
        $this->actingAs(User::factory()->superuser()->create())
            ->post(route('users.store'), ['first_name' => 'Vip', 'username' => 'vip.person', 'vip' => 1])
            ->assertSessionHasNoErrors();

        $this->assertTrue((bool) User::where('username', 'vip.person')->firstOrFail()->vip);
    }
}
