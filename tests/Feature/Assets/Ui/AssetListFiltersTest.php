<?php

namespace Tests\Feature\Assets\Ui;

use App\Models\Asset;
use App\Models\Location;
use App\Models\Statuslabel;
use App\Models\User;
use Tests\TestCase;

class AssetListFiltersTest extends TestCase
{
    /**
     * @return array<string, Asset>
     */
    private function inventory(): array
    {
        $region = Location::factory()->create();
        $north = Location::factory()->create(['parent_id' => $region->id]);
        $south = Location::factory()->create();
        $ready = Statuslabel::factory()->rtd()->create();
        $broken = Statuslabel::factory()->outForRepair()->create();
        $person = User::factory()->create();
        $base = ['asset_eol_date' => null, 'location_id' => $north->id];

        return [
            'free' => Asset::factory()->create(['status_id' => $ready->id] + $base),
            'held' => Asset::factory()->create(['status_id' => $ready->id, 'assigned_to' => $person->id, 'assigned_type' => User::class] + $base),
            'broken' => Asset::factory()->create(['status_id' => $broken->id, 'location_id' => $south->id] + $base),
            'fixed' => Asset::factory()->create(['status_id' => $ready->id, 'assigned_to' => $north->id, 'assigned_type' => Location::class] + $base),
        ];
    }

    /**
     * @param  array<string, mixed>  $query
     * @param  list<Asset>  $expected
     */
    private function assertListed(array $query, array $expected): void
    {
        $this->actingAsForApi(User::factory()->superuser()->create());
        $ids = $this->getJson(route('api.assets.index', $query + ['limit' => 50]))->assertOk()->json('rows.*.id');

        $this->assertEqualsCanonicalizing(array_map(fn (Asset $asset) => $asset->id, $expected), $ids);
    }

    public function test_fixed_assets_are_left_out_only_when_asked(): void
    {
        ['free' => $free, 'held' => $held, 'broken' => $broken, 'fixed' => $fixed] = $this->inventory();

        $this->assertListed([], [$free, $held, $broken, $fixed]);
        $this->assertListed(['exclude_fixed' => 1], [$free, $held, $broken]);
        $this->assertListed(['inventory_view' => 'fixed-assets'], [$fixed]);
    }

    public function test_several_states_can_be_combined(): void
    {
        ['free' => $free, 'held' => $held, 'broken' => $broken, 'fixed' => $fixed] = $this->inventory();

        $this->assertListed(['states' => [$free->status_id]], [$free]);
        $this->assertListed(['states' => ['assigned']], [$held, $fixed]);
        $this->assertListed(['states' => ['assigned', $broken->status_id], 'exclude_fixed' => 1], [$held, $broken]);
    }

    public function test_locations_include_the_ones_inside_them(): void
    {
        ['free' => $free, 'held' => $held, 'broken' => $broken, 'fixed' => $fixed] = $this->inventory();
        $region = $free->location->parent_id;

        $this->assertListed(['locations' => [$free->location_id]], [$free, $held, $fixed]);
        $this->assertListed(['locations' => [$region]], [$free, $held, $fixed]);
        $this->assertListed(['locations' => [$region, $broken->location_id], 'exclude_fixed' => 1], [$free, $held, $broken]);
    }

    public function test_the_page_hides_fixed_assets_until_the_switch_is_on(): void
    {
        $items = $this->inventory();
        $this->actingAs(User::factory()->superuser()->create());

        $this->get(route('hardware.index'))->assertOk()
            ->assertSee(trans('asset-list.include_fixed'))
            ->assertSee('exclude_fixed=1', false)
            ->assertViewHas('statusFilters', fn (array $tabs) => $tabs[0]['count'] === 3);
        $this->get(route('hardware.index', ['include_fixed' => 1]))->assertOk()
            ->assertDontSee('exclude_fixed=1', false)
            ->assertViewHas('statusFilters', fn (array $tabs) => $tabs[0]['count'] === 4);

        // Chosen filters are shown, counted and kept by the tabs.
        $this->get(route('hardware.index', ['states' => ['assigned'], 'locations' => [$items['held']->location_id]]))->assertOk()
            ->assertSee(trans('asset-list.remove_filter', ['name' => $items['held']->location->name]))
            ->assertViewHas('statusFilters', fn (array $tabs) => $tabs[0]['count'] === 1 && str_contains($tabs[1]['url'], 'assigned'));

        $this->get(route('hardware.index', ['inventory_view' => 'fixed-assets']))->assertOk()
            ->assertDontSee(trans('asset-list.include_fixed'));
    }
}
