<?php

namespace Tests\Feature\Checkouts;

use App\Models\Accessory;
use App\Models\Asset;
use App\Models\StatusLabel;
use App\Models\User;
use Tests\TestCase;

class StockAndLimitsTest extends TestCase
{
    public function test_a_quantity_that_is_not_a_number_does_not_empty_the_stock(): void
    {
        $accessory = Accessory::factory()->create(['qty' => 7, 'name' => 'Before']);

        foreach (['', 'abc', null] as $qty) {
            $this->actingAsForApi(User::factory()->superuser()->create())
                ->patchJson(route('api.accessories.update', $accessory), ['qty' => $qty, 'name' => 'After'])
                ->assertStatusMessageIs('error');
        }

        $this->assertSame(7, (int) $accessory->refresh()->qty);
        $this->assertSame('Before', $accessory->name);
    }

    public function test_a_deleted_status_is_not_given_to_an_asset(): void
    {
        $status = StatusLabel::factory()->readyToDeploy()->create();
        $status->delete();
        $asset = Asset::factory()->create();

        $this->actingAsForApi(User::factory()->superuser()->create())
            ->patchJson(route('api.assets.update', $asset), ['status_id' => $status->id])
            ->assertStatusMessageIs('error');

        $this->assertNotSame($status->id, $asset->refresh()->status_id);
    }

    public function test_a_huge_zero_fill_count_is_refused(): void
    {
        $this->actingAs(User::factory()->superuser()->create())
            ->post(route('settings.asset_tags.save'), ['zerofill_count' => 999999999999])
            ->assertSessionHasErrors('zerofill_count');
    }
}
