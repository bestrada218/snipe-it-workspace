<?php

namespace Tests\Feature\AssetTags;

use App\Models\Accessory;
use App\Models\Actionlog;
use App\Models\Asset;
use App\Models\Location;
use App\Models\User;
use App\Services\AssetTagCodes;
use App\Services\AssetTagMigration;
use App\Services\AssetTagSequence;
use App\Services\AssetTagSite;
use App\Services\AssetTagTypes;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class LocationAssetTagsTest extends TestCase
{
    private function site(string $state, string $code, ?Location $location = null): AssetTagSite
    {
        $around = Location::where('tag_code', $state)->first() ?? Location::factory()->create(['name' => 'State '.$state, 'tag_code' => $state]);
        $location ??= Location::factory()->create();
        $location->forceFill(['parent_id' => $around->id, 'tag_code' => $code])->save();

        return AssetTagCodes::sites()->get($location->id);
    }

    private function useLocationTags(): void
    {
        $this->settings->set(['asset_tag_format' => AssetTagSequence::FORMAT_LOCATION]);
    }

    private function createFromForm(array $tags): TestResponse
    {
        $template = Asset::factory()->make();

        return $this->post(route('hardware.store'), [
            'asset_tags' => $tags,
            'asset_tag_from_builder' => 1,
            'model_id' => $template->model_id,
            'status_id' => $template->status_id,
        ]);
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    private function saveInForm(?Location $location, array $changes): TestResponse
    {
        $location = $location?->fresh();
        $form = $changes + ['name' => $location?->name, 'parent_id' => $location?->parent_id, 'tag_code' => $location?->tag_code, 'tag_code_active' => 1];
        $this->actingAs(User::factory()->superuser()->create());

        return $location
            ? $this->put(route('locations.update', $location), $form)
            : $this->post(route('locations.store'), $form);
    }

    public function test_only_superusers_change_codes_and_migrate(): void
    {
        $site = $this->site('CA', 'NC');
        $editor = User::factory()->viewLocations()->editLocations()->create();
        $this->actingAs($editor);
        $this->get(route('settings.asset_tag_migration.index'))->assertForbidden();
        $this->get(route('locations.edit', $site->id))->assertOk()->assertSee('CA-NC')->assertDontSee('name="tag_code"', false);
        $this->put(route('locations.update', $site->id), ['name' => 'New name', 'parent_id' => $site->location->parent_id, 'tag_code' => 'XX'])->assertSessionHasNoErrors();
        $this->assertSame(['New name', 'NC'], [Location::find($site->id)->name, Location::find($site->id)->tag_code]);

        $this->actingAs(User::factory()->superuser()->create());
        foreach (['settings.asset_tag_migration.index', 'settings.asset_tags.index', 'guide.asset-tags', 'locations.index', 'locations.create'] as $route) {
            $this->get(route($route))->assertOk();
        }
        $this->get(route('locations.edit', $site->id))->assertOk()->assertSee('name="tag_code"', false);
        $this->get(route('clone/location', $site->id))->assertOk()->assertSee('name="tag_code" value=""', false);
    }

    public function test_codes_belong_to_the_locations_of_the_system(): void
    {
        $country = Location::factory()->create(['name' => 'USA']);
        $state = Location::factory()->create(['name' => 'California', 'parent_id' => $country->id]);

        $this->saveInForm($state, ['tag_code' => 'ca'])->assertSessionHasNoErrors();
        $this->saveInForm(null, ['name' => 'Main office', 'parent_id' => $state->id, 'tag_code' => 'NORTE'])->assertSessionHasNoErrors();
        $this->saveInForm(null, ['name' => 'Floor 2', 'parent_id' => $state->id])->assertSessionHasNoErrors();

        $office = Location::firstWhere('name', 'Main office');
        $this->assertEquals([$state->id => 'CA', $office->id => 'CA-NORTE'], AssetTagCodes::prefixes());
        // The name and the code are two different things.
        $this->saveInForm($state, ['name' => 'West region'])->assertSessionHasNoErrors();
        $this->assertSame(['West region', 'CA'], [$state->fresh()->name, $state->fresh()->tag_code]);

        $rows = collect($this->actingAsForApi(User::factory()->superuser()->create())->getJson(route('api.locations.index'))->json('rows'));
        $this->assertSame('CA-NORTE', $rows->firstWhere('id', $office->id)['tag_code']);
        $this->assertNull($rows->firstWhere('id', $country->id)['tag_code']);
    }

    public function test_codes_only_take_letters_and_a_state_two(): void
    {
        $state = Location::factory()->create(['tag_code' => 'CA']);
        $office = Location::factory()->create(['parent_id' => $state->id]);

        foreach (['N1', 'N-C', 'Ñ', 'N C'] as $code) {
            $this->saveInForm($office, ['tag_code' => $code])->assertSessionHasErrors('tag_code');
        }
        foreach (['C', 'CAL'] as $code) {
            $this->saveInForm($state, ['tag_code' => $code])->assertSessionHasErrors('tag_code');
        }

        $this->assertSame([$state->id => 'CA'], AssetTagCodes::prefixes());
    }

    public function test_the_same_location_code_can_only_repeat_in_another_state(): void
    {
        $california = $this->site('CA', 'NC')->location;
        $texas = Location::factory()->create(['name' => 'Texas', 'tag_code' => 'TX']);

        $this->saveInForm(null, ['name' => 'Two', 'parent_id' => $california->parent_id, 'tag_code' => 'NC'])->assertSessionHasErrors('tag_code');
        $this->assertFalse(Location::where('name', 'Two')->exists());
        $this->saveInForm(null, ['name' => 'Two', 'parent_id' => $texas->id, 'tag_code' => 'NC'])->assertSessionHasNoErrors();
    }

    public function test_changing_a_code_updates_its_tags(): void
    {
        $nc = $this->site('CA', 'NC');
        $sj = $this->site('CA', 'SJ');
        $first = Asset::factory()->create(['asset_tag' => 'CA-NC-LP-001']);
        $second = Accessory::factory()->create(['asset_tag' => 'CA-SJ-HS-001']);

        $this->saveInForm($nc->location, ['tag_code' => 'NO'])->assertSessionHasNoErrors();
        $this->assertSame(['CA-NO-LP-001', 'CA-SJ-HS-001'], [$first->fresh()->asset_tag, $second->fresh()->asset_tag]);
        $this->assertSame(1, Actionlog::where('item_type', Asset::class)->where('item_id', $first->id)->where('note', trans('asset-tag-codes.history_note', ['old' => 'CA-NC', 'new' => 'CA-NO']))->count());

        // The code of a state starts the tags of everything inside it.
        $this->saveInForm(Location::find($sj->location->parent_id), ['tag_code' => 'CF'])->assertSessionHasNoErrors();
        $this->assertSame(['CF-NO-LP-001', 'CF-SJ-HS-001'], [$first->fresh()->asset_tag, $second->fresh()->asset_tag]);
        $this->assertSame(['CA-NC-LP-001', 'CA-NO-LP-001'], $first->previousTags()->orderBy('id')->pluck('tag')->all());
        $this->assertSame('002', AssetTagSequence::next('CF-NO-LP'));
    }

    public function test_a_code_in_use_cannot_be_removed(): void
    {
        $site = $this->site('CA', 'NC');
        Asset::factory()->create(['asset_tag' => 'CA-NC-LP-001']);

        $this->saveInForm($site->location, ['tag_code' => ''])->assertSessionHasErrors('tag_code');
        // Without its state it would become one.
        $this->saveInForm(Location::find($site->location->parent_id), ['tag_code' => ''])->assertSessionHasErrors('tag_code');
        $this->assertSame('CA-NC', AssetTagCodes::prefixes()[$site->id]);

        $this->saveInForm($site->location, ['tag_code_active' => 0])->assertSessionHasNoErrors();
        $this->assertTrue(AssetTagCodes::offered()->isEmpty());
    }

    public function test_moving_a_location_to_another_state_updates_its_tags(): void
    {
        $site = $this->site('CA', 'NC');
        $texas = Location::factory()->create(['name' => 'Texas', 'tag_code' => 'TX']);
        $floor = Location::factory()->create(['parent_id' => $site->id]);
        $asset = Asset::factory()->create(['asset_tag' => 'CA-NC-LP-001']);

        // Only a superadministrator, and only through the form.
        $this->actingAs(User::factory()->viewLocations()->editLocations()->create())
            ->put(route('locations.update', $site->id), ['name' => $site->name(), 'parent_id' => $texas->id])->assertSessionHasErrors('parent_id');
        $this->assertSame('CA-NC-LP-001', $asset->fresh()->asset_tag);
        // A place without a code moves freely.
        $this->put(route('locations.update', $floor->id), ['name' => 'Floor', 'parent_id' => $texas->id])->assertSessionHasNoErrors();

        $this->saveInForm($site->location, ['parent_id' => $texas->id])->assertSessionHasNoErrors();
        $this->assertSame('TX-NC-LP-001', $asset->fresh()->asset_tag);
    }

    public function test_the_update_keeps_every_location_and_moves_the_codes_to_them(): void
    {
        $migration = require database_path('migrations/2026_12_21_150000_add_tag_codes_to_locations.php');
        $country = Location::factory()->create(['name' => 'USA']);
        $california = Location::factory()->create(['name' => 'CA', 'parent_id' => $country->id]);
        $office = Location::factory()->create(['name' => 'Main office', 'parent_id' => $california->id]);
        $loose = Location::factory()->create(['name' => 'San Jose']);
        $asset = Asset::factory()->create(['location_id' => $office->id, 'rtd_location_id' => $office->id]);
        $before = DB::table('locations')->orderBy('id')->get(['id', 'name', 'deleted_at'])->all();
        $states = [(object) ['id' => 1, 'code' => 'CA', 'name' => 'California', 'active' => 1], (object) ['id' => 2, 'code' => 'TX', 'name' => 'Texas', 'active' => 1]];
        $sites = [
            (object) ['state_id' => 1, 'code' => 'MO', 'location_id' => $office->id, 'active' => 1],
            (object) ['state_id' => 1, 'code' => 'SJ', 'location_id' => $loose->id, 'active' => 0],
        ];

        (fn () => $this->moveLists(collect($states), collect($sites)))->call($migration);

        $this->assertEquals($before, DB::table('locations')->whereIn('id', array_column($before, 'id'))->orderBy('id')->get(['id', 'name', 'deleted_at'])->all());
        $this->assertSame([$country->id, $california->id, $california->id], [$california->fresh()->parent_id, $office->fresh()->parent_id, $loose->fresh()->parent_id]);
        $this->assertSame($office->id, (int) $asset->fresh()->location_id);
        $texas = Location::firstWhere('name', 'Texas');
        $this->assertSame($country->id, $texas->parent_id);
        $this->assertEqualsCanonicalizing(['CA', 'CA-MO', 'CA-SJ', 'TX'], array_values(AssetTagCodes::prefixes()));
        $this->assertSame(['CA-MO'], AssetTagCodes::offered()->map->prefix()->all());
    }

    public function test_every_type_has_its_own_numbers_at_each_location(): void
    {
        Asset::factory()->create(['asset_tag' => 'HQ-001-LP-W11']);
        $this->useLocationTags();
        $this->site('CA', 'NC');
        $this->site('CA', 'SJ');
        $this->actingAs(User::factory()->superuser()->create());

        foreach (['CA-NC-LP-001', 'CA-SJ-LP-001', 'CA-NC-AP-001'] as $tag) {
            $this->createFromForm([1 => $tag])->assertSessionHasNoErrors();
            $this->assertTrue(Asset::where('asset_tag', $tag)->exists());
        }

        // Two people with the same preview, and a batch of two.
        $this->createFromForm([1 => 'CA-NC-AP-001', 2 => ''])->assertSessionHasNoErrors()->assertSessionHas('warning');
        $this->assertSame(['CA-NC-AP-001', 'CA-NC-AP-002', 'CA-NC-AP-003', 'CA-NC-LP-001'], Asset::where('asset_tag', 'like', 'CA-NC-%')->orderBy('asset_tag')->pluck('asset_tag')->all());
    }

    public function test_modules_share_the_numbers_of_a_type(): void
    {
        Asset::factory()->create(['asset_tag' => 'CA-NC-LP-001']);
        Accessory::factory()->create(['asset_tag' => 'CA-NC-HS-001']);

        try {
            Accessory::factory()->create(['asset_tag' => 'CA-NC-LP-001']);
            $this->fail('The repeated number was accepted.');
        } catch (ValidationException $error) {
            $this->assertStringContainsString('CA-NC-LP-001', $error->errors()['asset_tag'][0]);
        }
    }

    public function test_the_form_offers_the_active_locations(): void
    {
        $this->useLocationTags();
        $superuser = User::factory()->superuser()->create();

        $this->actingAs($superuser)->get(route('hardware.create'))
            ->assertOk()->assertSee(trans('asset-tags.no_locations'))->assertDontSee('data-tag-builder data-target', false);

        $this->site('CA', 'NC', Location::factory()->create(['name' => 'Main office']));
        $this->site('CA', 'OLD', Location::factory()->create(['name' => 'Closed office']));
        Location::where('tag_code', 'OLD')->update(['tag_code_active' => false]);
        Asset::factory()->create(['asset_tag' => 'CA-NC-LP-007']);

        foreach (['hardware.create', 'accessories.create', 'licenses.create'] as $route) {
            $this->get(route($route))->assertOk()
                ->assertSee('Main office')->assertDontSee('Closed office')
                ->assertSee(e('"next":{"LP":"008"}'), false);
        }

        $this->createFromForm([1 => 'CA-OLD-LP-001'])->assertSessionHasErrors('asset_tag');
        $this->createFromForm([1 => 'CA-ZZ-LP-001'])->assertSessionHasErrors('asset_tag');
    }

    public function test_the_format_needs_a_location_first(): void
    {
        $this->actingAs(User::factory()->superuser()->create());
        $this->post(route('settings.asset_tags.save'), ['asset_tag_format' => 'location'])->assertSessionHasErrors('asset_tag_format');

        $this->site('CA', 'NC');
        $this->post(route('settings.asset_tags.save'), ['asset_tag_format' => 'location'])
            ->assertSessionHasErrors(['asset_tag_format' => trans('asset-tag-migration.confirm_required')]);
        $this->assertFalse(AssetTagSequence::usesLocations());

        $this->post(route('settings.asset_tags.save'), ['asset_tag_format' => 'location', 'confirm_permanent' => 1])->assertSessionHasNoErrors();
        $this->assertTrue(AssetTagSequence::usesLocations());
    }

    /**
     * @return array{0: array<string, int>, 1: array<string, Asset|Accessory>}
     */
    private function oldInventory(): array
    {
        $north = Location::factory()->create(['name' => 'North']);
        $south = Location::factory()->create(['name' => 'South']);
        $items = [
            'laptop' => Asset::factory()->create(['asset_tag' => 'CA-014-LP-W11', 'rtd_location_id' => $north->id, 'notes' => 'Keep this note', 'serial' => 'SN-14']),
            'headset' => Accessory::factory()->create(['asset_tag' => 'CA-009-HS', 'location_id' => $north->id]),
            'camera' => Asset::factory()->create(['asset_tag' => 'CA-020-VC', 'rtd_location_id' => $south->id]),
            'lost' => Asset::factory()->create(['asset_tag' => 'ZZ-030-LP', 'rtd_location_id' => null, 'location_id' => null]),
            'deleted' => Asset::factory()->create(['asset_tag' => 'CA-031-LP', 'rtd_location_id' => $north->id]),
        ];
        $items['deleted']->delete();
        $this->site('CA', 'NO', $north);
        $this->site('CA', 'SO', $south);

        $groups = collect(AssetTagMigration::groups());
        $this->assertSame(4, $groups->sum('count'));
        $this->assertNull($groups->firstWhere('prefix', 'ZZ')['suggested']);

        return [$groups->whereNotNull('suggested')->pluck('suggested', 'key')->all(), $items];
    }

    public function test_the_migration_can_keep_the_numbers(): void
    {
        [$assignments, $items] = $this->oldInventory();
        $plan = AssetTagMigration::plan($assignments, AssetTagMigration::KEEP);
        $this->assertSame(1, $plan['skipped']);

        $this->assertSame(3, AssetTagMigration::run($assignments, AssetTagMigration::KEEP, $plan['fingerprint'], null));

        $laptop = $items['laptop']->fresh();
        $this->assertSame('CA-NO-LP-014', $laptop->asset_tag);
        $this->assertSame('Windows 11', $laptop->operating_system);
        $this->assertSame('Keep this note', $laptop->notes);
        $this->assertSame('SN-14', $laptop->serial);
        $this->assertSame('CA-NO-HS-009', $items['headset']->fresh()->asset_tag);
        $this->assertSame('CA-SO-VC-020', $items['camera']->fresh()->asset_tag);
        $this->assertSame('ZZ-030-LP', $items['lost']->fresh()->asset_tag);
        $this->assertSame('CA-031-LP', Asset::withTrashed()->find($items['deleted']->id)->asset_tag);
        $this->assertTrue(AssetTagSequence::usesLocations());
        $this->assertSame('015', AssetTagSequence::next('CA-NO-LP'));
    }

    public function test_the_migration_can_restart_the_numbers_in_order(): void
    {
        [$assignments, $items] = $this->oldInventory();
        Asset::factory()->create(['asset_tag' => 'CA-SO-VC-001']);
        Asset::factory()->create(['asset_tag' => 'CA-016-LP', 'rtd_location_id' => $items['laptop']->rtd_location_id]);
        $plan = AssetTagMigration::plan($assignments, AssetTagMigration::RESTART);

        AssetTagMigration::run($assignments, AssetTagMigration::RESTART, $plan['fingerprint'], null);

        $this->assertSame('CA-NO-HS-001', $items['headset']->fresh()->asset_tag);
        $this->assertSame('CA-NO-LP-001', $items['laptop']->fresh()->asset_tag);
        $this->assertTrue(Asset::where('asset_tag', 'CA-NO-LP-002')->exists());
        $this->assertSame('CA-SO-VC-002', $items['camera']->fresh()->asset_tag);
    }

    public function test_the_migration_stops_when_the_inventory_changed_or_the_backup_fails(): void
    {
        [$assignments, $items] = $this->oldInventory();
        $groups = [];
        foreach ($assignments as $key => $site) {
            $groups[] = ['key' => $key, 'site' => $site];
        }
        $this->actingAs(User::factory()->superuser()->create());
        $this->post(route('settings.asset_tag_migration.preview'), ['groups' => $groups, 'numbering' => 'keep'])
            ->assertOk()->assertSee('CA-014-LP-W11')->assertSee('CA-NO-LP-014');
        $fingerprint = AssetTagMigration::plan($assignments, 'keep')['fingerprint'];

        Artisan::shouldReceive('call')->twice()->andReturn(1, 0);
        // Without the confirmation not even the backup starts.
        $this->post(route('settings.asset_tag_migration.store'), ['groups' => $groups, 'numbering' => 'keep', 'fingerprint' => $fingerprint])
            ->assertSessionHas('error', trans('asset-tag-migration.confirm_required'));
        Artisan::shouldReceive('output')->andReturn('');

        $this->post(route('settings.asset_tag_migration.store'), ['groups' => $groups, 'numbering' => 'keep', 'fingerprint' => $fingerprint, 'confirm_permanent' => 1])
            ->assertSessionHas('error', trans('asset-tag-migration.backup_failed'));

        Asset::factory()->create(['asset_tag' => 'CA-040-LP', 'rtd_location_id' => $items['laptop']->rtd_location_id]);
        $this->post(route('settings.asset_tag_migration.store'), ['groups' => $groups, 'numbering' => 'keep', 'fingerprint' => $fingerprint, 'confirm_permanent' => 1])
            ->assertSessionHas('error', trans('asset-tag-migration.changed_meanwhile'));

        $this->assertSame('CA-014-LP-W11', $items['laptop']->fresh()->asset_tag);
    }

    public function test_an_old_label_still_finds_the_item(): void
    {
        [$assignments, $items] = $this->oldInventory();
        AssetTagMigration::run($assignments, 'keep', AssetTagMigration::plan($assignments, 'keep')['fingerprint'], null);
        $user = User::factory()->superuser()->create();

        $this->actingAs($user)->get(route('findbytag/hardware', ['any' => 'CA-014-LP-W11']))
            ->assertRedirect(route('hardware.show', $items['laptop']->id));
        $this->actingAsForApi($user)->getJson(route('api.assets.index', ['search' => 'CA-014-LP']))
            ->assertOk()->assertJsonPath('total', 1)->assertJsonPath('rows.0.asset_tag', 'CA-NO-LP-014');
        $this->actingAsForApi($user)->getJson(route('assets.show.bytag', ['tag' => 'CA-014-LP-W11']))
            ->assertOk()->assertJsonPath('id', $items['laptop']->id);
    }

    public function test_the_item_page_shows_the_previous_tag_and_the_operating_system(): void
    {
        $asset = Asset::factory()->create(['asset_tag' => 'CA-NC-LP-001', 'operating_system' => 'Windows 11']);
        $asset->previousTags()->create(['item_type' => Asset::class, 'tag' => 'CA-014-LP-W11']);

        $this->actingAs(User::factory()->superuser()->create())
            ->get(route('hardware.show', $asset))
            ->assertOk()->assertSee('CA-014-LP-W11')->assertSee('Windows 11');
    }

    public function test_the_guide_explains_the_new_format_and_leads_to_the_migration(): void
    {
        Asset::factory()->create(['asset_tag' => 'HQ-001-LP-W11']);
        $superuser = User::factory()->superuser()->create();

        // The new format is explained even before the installation uses it.
        $this->actingAs($superuser)->get(route('guide.asset-tags'))->assertOk()
            ->assertSeeInOrder(['XX-LL-PP-KKK', trans('asset-tags.steps_title'), 'XX-KKK-PP[-TTT]'])
            ->assertSee(trans('asset-tags.step_codes_action'))
            ->assertDontSee('href="'.route('settings.asset_tag_migration.index').'"', false);

        $this->site('CA', 'NC');
        foreach (['guide.asset-tags', 'settings.asset_tags.index'] as $page) {
            $this->get(route($page))->assertOk()
                ->assertSee(trans_choice('asset-tags.step_move_left', 1, ['count' => 1]))
                ->assertSee(route('settings.asset_tag_migration.index'));
        }

        $this->actingAs(User::factory()->create())->get(route('guide.asset-tags'))->assertOk()
            ->assertSee(trans('asset-tags.ask_admin'))
            ->assertDontSee(route('settings.asset_tag_migration.index'));
    }

    public function test_the_preview_shows_the_model_of_an_asset_without_a_name(): void
    {
        $this->site('CA', 'NC');
        $asset = Asset::factory()->create(['asset_tag' => 'CA-001-LP', 'name' => null]);
        $group = AssetTagMigration::groups()[0];

        $plan = AssetTagMigration::plan([$group['key'] => $group['suggested']], AssetTagMigration::KEEP);

        $this->assertSame($asset->model->name, $plan['changes'][0]['name']);
    }

    public function test_the_suggestion_to_migrate_can_be_hidden_and_shown_again(): void
    {
        $this->actingAs(User::factory()->create())->post(route('settings.asset_tag_migration.hide'))->assertForbidden();

        $this->actingAs(User::factory()->superuser()->create());
        $pages = [route('guide.asset-tags'), route('settings.asset_tags.index')];
        foreach ($pages as $page) {
            $this->get($page)->assertSee(trans('asset-tags.hide_suggestion'));
        }

        $this->from($pages[0])->post(route('settings.asset_tag_migration.hide'))->assertRedirect($pages[0]);
        foreach ($pages as $page) {
            $this->get($page)->assertOk()->assertDontSee(trans('asset-tags.steps_title'));
        }
        // The guide goes back to the format in use, and the migration stays in the settings.
        $this->get($pages[0])->assertSee('XX-KKK-PP[-TTT]')->assertDontSee('XX-LL-PP-KKK');
        $this->get($pages[1])->assertSee(route('settings.asset_tag_migration.index'));

        $this->post(route('settings.asset_tags.save'), ['tag_migration_suggested' => '1'])->assertSessionHasNoErrors();
        $this->get($pages[0])->assertSee(trans('asset-tags.steps_title'));
    }

    public function test_the_suggestion_to_migrate_ends_once_the_new_format_is_in_use(): void
    {
        $this->useLocationTags();
        $this->actingAs(User::factory()->superuser()->create());

        foreach (['guide.asset-tags', 'settings.asset_tags.index'] as $page) {
            $this->get(route($page))->assertOk()
                ->assertDontSee(trans('asset-tags.steps_title'))
                ->assertDontSee(trans('asset-tags.suggest_migration'));
        }
    }

    public function test_there_is_no_way_back_to_the_previous_format(): void
    {
        $old = Asset::factory()->create(['asset_tag' => 'CA-014-LP-W11']);
        $this->site('CA', 'NC');
        $this->useLocationTags();
        $this->actingAs(User::factory()->superuser()->create());

        $this->get(route('settings.asset_tags.index'))->assertOk()->assertDontSee('name="asset_tag_format"', false);
        $this->post(route('settings.asset_tags.save'), ['asset_tag_format' => 'global'])->assertSessionHasErrors('asset_tag_format');
        $this->assertTrue(AssetTagSequence::usesLocations());

        // From the form, the API or an import, no item gets an old tag.
        $this->createFromForm([1 => 'CA-015-LP'])->assertSessionHasErrors('asset_tag');
        $template = Asset::factory()->make();
        $this->actingAsForApi(User::factory()->superuser()->create())
            ->postJson(route('api.assets.store'), ['asset_tag' => 'CA-015-LP', 'model_id' => $template->model_id, 'status_id' => $template->status_id])
            ->assertJsonMissing(['status' => 'success']);
        $this->assertDatabaseMissing('assets', ['asset_tag' => 'CA-015-LP']);

        // An item left with its old tag can still be edited.
        $old->notes = 'Checked';
        $this->assertTrue($old->save());
        $this->assertSame('Checked', $old->fresh()->notes);
    }

    public function test_renaming_a_type_never_repeats_a_tag(): void
    {
        $laptop = Asset::factory()->create(['asset_tag' => 'CA-NC-LP-001']);
        // A type that is no longer in the list.
        $other = Asset::factory()->create(['asset_tag' => 'CA-NC-LT-001']);
        $types = array_map(fn (array $type) => ['original' => $type['code'], 'remove' => false] + $type, AssetTagTypes::all());
        $types[0]['code'] = 'LT';

        try {
            AssetTagTypes::save($types, null);
            $this->fail('Two items got the same tag.');
        } catch (ValidationException) {
            $this->assertSame('CA-NC-LP-001', $laptop->fresh()->asset_tag);
        }

        $other->forceDelete();
        DB::table('asset_tag_sequences')->where('scope', 'CA-NC-LT')->delete();
        AssetTagTypes::save($types, null);
        $this->assertSame('CA-NC-LT-001', $laptop->fresh()->asset_tag);
        $this->assertSame('002', AssetTagSequence::next('CA-NC-LT'));
    }

    public function test_tags_are_summarized_as_ranges(): void
    {
        $this->assertSame('CA-NC-LP-001 – CA-NC-LP-003, CA-NC-AP-001, CA-005-HS', AssetTagSequence::summarize(['CA-NC-LP-001', 'CA-NC-LP-002', 'CA-NC-LP-003', 'CA-NC-AP-001', 'CA-005-HS']));
        $this->assertSame('ONE, TWO…', AssetTagSequence::summarize(['ONE', 'TWO', 'THREE'], 2));
        $this->assertSame('', AssetTagSequence::summarize([]));
    }
}
