<?php

namespace Tests\Feature\AssetTags;

use App\Livewire\AssetAdditionalTags;
use App\Models\Accessory;
use App\Models\Asset;
use App\Models\User;
use App\Services\AssetTagSequence;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class AssetTagSequenceTest extends TestCase
{
    public function test_a_sequence_used_by_an_asset_cannot_be_reused_by_an_accessory(): void
    {
        Asset::factory()->create(['asset_tag' => 'HQ-017-LP-W11']);

        try {
            Accessory::factory()->create(['asset_tag' => 'BR-017-HS']);
            $this->fail('The repeated sequence was accepted.');
        } catch (ValidationException $error) {
            $this->assertStringContainsString('HQ-017-LP-W11', $error->errors()['asset_tag'][0]);
        }

        $this->assertFalse(Accessory::where('asset_tag', 'BR-017-HS')->exists());
    }

    public function test_the_create_form_rejects_a_repeated_sequence(): void
    {
        Asset::factory()->create(['asset_tag' => 'HQ-018-LP-W11']);
        $template = Asset::factory()->make();

        $this->actingAs(User::factory()->superuser()->create())
            ->post(route('hardware.store'), [
                'asset_tags' => [1 => 'BR-018-DT-LNX'],
                'model_id' => $template->model_id,
                'status_id' => $template->status_id,
            ])
            ->assertSessionHasErrors('asset_tag');

        $this->assertFalse(Asset::where('asset_tag', 'BR-018-DT-LNX')->exists());
    }

    public function test_a_record_can_be_saved_again_with_its_own_sequence(): void
    {
        $asset = Asset::factory()->create(['asset_tag' => 'HQ-019-LP-W11']);

        $asset->name = 'Reception laptop';
        $asset->save();
        $asset->asset_tag = 'HQ-019-LP-MAC';
        $asset->save();

        $this->assertSame('HQ-019-LP-MAC', $asset->fresh()->asset_tag);
    }

    public function test_changing_the_tag_frees_the_old_sequence(): void
    {
        $asset = Asset::factory()->create(['asset_tag' => 'HQ-020-LP-W11']);
        $asset->update(['asset_tag' => 'HQ-021-LP-W11']);

        Accessory::factory()->create(['asset_tag' => 'HQ-020-HS']);

        $this->assertTrue(Accessory::where('asset_tag', 'HQ-020-HS')->exists());
    }

    public function test_a_deleted_record_keeps_its_sequence(): void
    {
        Asset::factory()->create(['asset_tag' => 'HQ-022-LP-W11'])->delete();

        $this->expectException(ValidationException::class);
        Accessory::factory()->create(['asset_tag' => 'HQ-022-KB']);
    }

    public function test_tags_outside_the_format_are_not_restricted(): void
    {
        Asset::factory()->create(['asset_tag' => 'LEGACY-0001']);
        Asset::factory()->create(['asset_tag' => 'LEGACY-0002']);

        $this->assertSame(2, Asset::where('asset_tag', 'like', 'LEGACY-%')->count());
    }

    public function test_the_next_sequence_follows_the_highest_one_in_use(): void
    {
        Asset::factory()->create(['asset_tag' => 'HQ-041-LP-W11']);
        Accessory::factory()->create(['asset_tag' => 'BR-045-HS']);

        $this->assertSame('046', AssetTagSequence::next());
    }

    public function test_the_report_lists_repeated_sequences(): void
    {
        Asset::factory()->create(['asset_tag' => 'HQ-030-LP-W11']);
        $accessory = Accessory::factory()->create(['asset_tag' => 'HQ-031-HS']);
        DB::table('accessories')->where('id', $accessory->id)->update(['asset_tag' => 'BR-030-HS']);

        $this->artisan('snipeit:asset-tag-duplicates')
            ->expectsOutputToContain('BR-030-HS')
            ->assertFailed();
    }

    public function test_a_record_is_not_created_when_its_number_is_claimed_meanwhile(): void
    {
        $holder = Asset::factory()->create(['asset_tag' => 'LEGACY-HOLDER']);
        // Runs after the availability check: another save claims 500 first.
        Accessory::saving(function (Accessory $accessory) use ($holder) {
            if ($accessory->asset_tag === 'BR-500-HS' && ! DB::table('asset_tag_sequences')->where('sequence', 500)->exists()) {
                DB::table('asset_tag_sequences')->insert(['sequence' => 500, 'item_type' => Asset::class, 'item_id' => $holder->id, 'created_at' => now(), 'updated_at' => now()]);
            }
        });

        try {
            Accessory::factory()->create(['asset_tag' => 'BR-500-HS']);
            $this->fail('The claimed number was accepted.');
        } catch (ValidationException) {
        }

        $this->assertFalse(Accessory::where('asset_tag', 'BR-500-HS')->exists());
    }

    public function test_a_tag_from_the_builder_takes_the_next_free_number(): void
    {
        Asset::factory()->create(['asset_tag' => 'HQ-501-LP-W11']);
        $template = Asset::factory()->make();

        $this->actingAs(User::factory()->superuser()->create())
            ->post(route('hardware.store'), [
                'asset_tags' => [1 => 'BR-501-DT-W11'],
                'asset_tag_from_builder' => 1,
                'model_id' => $template->model_id,
                'status_id' => $template->status_id,
            ])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('warning');

        $this->assertTrue(Asset::where('asset_tag', 'BR-502-DT-W11')->exists());
        $this->assertFalse(Asset::where('asset_tag', 'BR-501-DT-W11')->exists());
    }

    public function test_the_changed_number_is_only_announced_when_the_item_is_saved(): void
    {
        Accessory::factory()->create(['asset_tag' => 'HQ-501-HS']);

        $this->actingAs(User::factory()->superuser()->create())
            ->post(route('accessories.store'), ['asset_tag' => 'BR-501-HS', 'asset_tag_from_builder' => 1])
            ->assertSessionHasErrors('name')
            ->assertSessionMissing('warning');
    }

    public function test_builder_saves_take_turns_and_free_the_turn(): void
    {
        $template = Asset::factory()->make();
        $during = null;
        Asset::created(function () use (&$during) {
            $during ??= Cache::lock('asset-tag-numbering', 5)->get();
        });

        $this->actingAs(User::factory()->superuser()->create())
            ->post(route('hardware.store'), [
                'asset_tags' => [1 => 'BR-001-LP-W11'],
                'asset_tag_from_builder' => 1,
                'model_id' => $template->model_id,
                'status_id' => $template->status_id,
            ])->assertSessionHasNoErrors();

        $this->assertFalse($during, 'Another save could choose a number at the same time.');
        $this->assertTrue(Cache::lock('asset-tag-numbering', 5)->get(), 'The turn was not freed.');
    }

    public function test_two_people_building_the_same_tag_get_consecutive_numbers(): void
    {
        $template = Asset::factory()->make();
        $this->actingAs(User::factory()->superuser()->create());

        foreach (['BR-001-LP-W11', 'BR-002-LP-W11'] as $expected) {
            $this->post(route('hardware.store'), [
                'asset_tags' => [1 => 'BR-001-LP-W11'],
                'asset_tag_from_builder' => 1,
                'model_id' => $template->model_id,
                'status_id' => $template->status_id,
            ])->assertSessionHasNoErrors();

            $this->assertTrue(Asset::where('asset_tag', $expected)->exists(), "$expected was not created.");
        }
    }

    public function test_a_batch_moves_together_when_its_first_number_was_taken(): void
    {
        Asset::factory()->create(['asset_tag' => 'BR-010-LP-W11']);
        $template = Asset::factory()->make();

        $this->actingAs(User::factory()->superuser()->create())
            ->post(route('hardware.store'), [
                'asset_tags' => [1 => 'BR-010-LP-W11', 2 => 'BR-011-LP-W11', 3 => 'BR-012-LP-W11'],
                'serials' => [1 => 'SN-A', 2 => 'SN-B', 3 => 'SN-C'],
                'asset_tag_from_builder' => 1,
                'model_id' => $template->model_id,
                'status_id' => $template->status_id,
            ])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('warning');

        $this->assertSame(
            ['SN-A' => 'BR-011-LP-W11', 'SN-B' => 'BR-012-LP-W11', 'SN-C' => 'BR-013-LP-W11'],
            Asset::whereIn('serial', ['SN-A', 'SN-B', 'SN-C'])->orderBy('serial')->pluck('asset_tag', 'serial')->all(),
        );
    }

    public function test_rows_added_before_the_tag_was_built_get_their_number(): void
    {
        $template = Asset::factory()->make();

        // Row 2 was removed in the form, so the keys have a gap.
        $this->actingAs(User::factory()->superuser()->create())
            ->post(route('hardware.store'), [
                'asset_tags' => [1 => 'BR-020-LP-W11', 3 => ''],
                'serials' => [1 => 'SN-D', 3 => 'SN-E'],
                'asset_tag_from_builder' => 1,
                'model_id' => $template->model_id,
                'status_id' => $template->status_id,
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame('BR-021-LP-W11', Asset::where('serial', 'SN-E')->value('asset_tag'));
    }

    public function test_a_typed_tag_that_exists_is_still_rejected(): void
    {
        Asset::factory()->create(['asset_tag' => 'BR-030-LP-W11']);
        $template = Asset::factory()->make();

        $this->actingAs(User::factory()->superuser()->create())
            ->post(route('hardware.store'), [
                'asset_tags' => [1 => 'BR-030-LP-W11'],
                'model_id' => $template->model_id,
                'status_id' => $template->status_id,
            ])
            ->assertSessionHasErrors('asset_tags.1');
    }

    public function test_extra_rows_in_the_form_follow_the_first_tag(): void
    {
        Livewire::test(AssetAdditionalTags::class)
            ->dispatch('addTagRow', firstTag: '')
            ->assertSet('rows.2.asset_tag', '')
            ->dispatch('firstTagChanged', firstTag: 'BR-040-LP')
            ->assertSet('rows.2.asset_tag', 'BR-041-LP')
            ->dispatch('addTagRow', firstTag: 'BR-040-LP')
            ->assertSet('rows.3.asset_tag', 'BR-042-LP')
            ->call('removeRow', 2)
            ->assertSet('rows.3.asset_tag', 'BR-041-LP')
            ->dispatch('firstTagChanged', firstTag: 'HQ-040-DT-LNX')
            ->assertSet('rows.3.asset_tag', 'HQ-041-DT-LNX');
    }

    public function test_a_builder_tag_retries_when_the_number_is_claimed_meanwhile(): void
    {
        $holder = Asset::factory()->create(['asset_tag' => 'LEGACY-HOLDER']);
        Accessory::saving(function (Accessory $accessory) use ($holder) {
            if ($accessory->asset_tag === 'BR-600-HS' && ! DB::table('asset_tag_sequences')->where('sequence', 600)->exists()) {
                DB::table('asset_tag_sequences')->insert(['sequence' => 600, 'item_type' => Asset::class, 'item_id' => $holder->id, 'created_at' => now(), 'updated_at' => now()]);
            }
        });
        request()->merge(['asset_tag_from_builder' => 1]);

        $accessory = Accessory::factory()->create(['asset_tag' => 'BR-600-HS']);

        $this->assertSame('BR-601-HS', $accessory->fresh()->asset_tag);
        $this->assertSame(1, Accessory::where('asset_tag', 'like', 'BR-60%')->count());
    }

    public function test_the_builder_only_puts_a_suffix_on_laptops_and_desktops(): void
    {
        $template = Asset::factory()->make();
        $actor = User::factory()->superuser()->create();
        $post = fn (string $tag) => $this->actingAs($actor)->post(route('hardware.store'), [
            'asset_tags' => [1 => $tag],
            'asset_tag_from_builder' => 1,
            'model_id' => $template->model_id,
            'status_id' => $template->status_id,
        ]);

        $post('BR-700-HS-W11')->assertSessionHasErrors('asset_tag');
        $this->assertFalse(Asset::where('asset_tag', 'BR-700-HS-W11')->exists());

        $post('BR-701-LP-W11')->assertSessionHasNoErrors();
        $post('BR-702-DT-MAC')->assertSessionHasNoErrors();
        $post('BR-703-HS')->assertSessionHasNoErrors();

        $this->assertSame(3, Asset::whereIn('asset_tag', ['BR-701-LP-W11', 'BR-702-DT-MAC', 'BR-703-HS'])->count());
    }

    public function test_imports_and_api_keep_existing_suffixed_tags(): void
    {
        Accessory::factory()->create(['asset_tag' => 'HQ-704-HS-W11']);

        $this->assertTrue(Accessory::where('asset_tag', 'HQ-704-HS-W11')->exists());
    }
}
