<?php

namespace Tests\Feature\AssetTags;

use App\Models\Accessory;
use App\Models\Asset;
use App\Models\User;
use App\Services\AssetCsvImport;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class NumberingLimitsTest extends TestCase
{
    public function test_an_empty_tag_clears_it(): void
    {
        $accessory = Accessory::factory()->create(['asset_tag' => 'HQ-011-HS']);

        $this->actingAs(User::factory()->superuser()->create())
            ->put(route('accessories.update', $accessory), ['name' => $accessory->name, 'category_id' => $accessory->category_id, 'qty' => $accessory->qty, 'asset_tag' => ''])
            ->assertSessionHasNoErrors();

        $this->assertNull($accessory->refresh()->asset_tag);
    }

    public function test_a_file_with_an_open_quote_is_refused(): void
    {
        $this->expectException(ValidationException::class);

        AssetCsvImport::parse("Location code,Type,Model,Notes\nNY-LV,LP,X,\"oops\nNY-LV,LP,Y,fine\n");
    }

    public function test_an_api_checkin_with_a_date_that_is_not_one_is_refused(): void
    {
        $asset = Asset::factory()->assignedToUser()->create();

        $this->actingAsForApi(User::factory()->superuser()->create())
            ->postJson(route('api.asset.checkin', $asset->id), ['checkin_at' => 'garbage'])
            ->assertJsonPath('status', 'error');

        $this->assertNotNull($asset->refresh()->assigned_to);
    }
}
