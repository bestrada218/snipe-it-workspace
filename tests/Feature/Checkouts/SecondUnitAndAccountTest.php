<?php

namespace Tests\Feature\Checkouts;

use App\Models\Accessory;
use App\Models\Category;
use App\Models\Location;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SecondUnitAndAccountTest extends TestCase
{
    public function test_bulk_accessory_checkout_does_not_give_a_second_unit_of_a_category(): void
    {
        $category = Category::factory()->create(['category_type' => 'accessory']);
        [$first, $second] = Accessory::factory()->count(2)->create(['category_id' => $category->id, 'qty' => 5]);
        $person = User::factory()->create();

        $this->actingAs(User::factory()->superuser()->create())
            ->post(route('accessories.bulkcheckout.store'), [
                'ids' => [$first->id, $second->id],
                'checkout_to_type' => 'user',
                'assigned_user' => $person->id,
            ]);

        $this->assertSame(1, $first->checkouts()->count() + $second->checkouts()->count());
    }

    public function test_a_language_that_is_not_a_code_is_refused(): void
    {
        $person = User::factory()->create(['locale' => 'en-US']);

        $this->actingAsForApi(User::factory()->superuser()->create())
            ->patchJson(route('api.users.update', $person), ['locale' => 'Español'])
            ->assertStatusMessageIs('error');

        $this->assertSame('en-US', $person->refresh()->locale);
    }

    public function test_a_stored_bad_language_does_not_break_the_pages(): void
    {
        $person = User::factory()->create();
        DB::table('users')->where('id', $person->id)->update(['locale' => 'en/US']);

        $this->actingAs($person)->get(route('profile'))->assertOk();
    }

    public function test_an_api_token_needs_a_name_that_fits(): void
    {
        $this->actingAsForApi(User::factory()->superuser()->create())
            ->postJson(route('api.personal-access-token.create'), ['name' => str_repeat('a', 192)])
            ->assertStatusMessageIs('error');

        $this->assertDatabaseCount('oauth_access_tokens', 0);
    }

    public function test_a_parent_change_cannot_leave_a_location_code_outside_a_state(): void
    {
        $state = Location::factory()->create(['tag_code' => 'NY']);
        $site = Location::factory()->create(['tag_code' => 'PSN', 'parent_id' => $state->id]);

        $this->actingAsForApi(User::factory()->superuser()->create())
            ->patchJson(route('api.locations.update', $site), ['parent_id' => null])
            ->assertStatusMessageIs('error');

        $this->assertSame($state->id, $site->refresh()->parent_id);
    }
}
