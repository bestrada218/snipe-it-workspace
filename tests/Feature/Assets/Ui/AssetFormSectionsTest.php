<?php

namespace Tests\Feature\Assets\Ui;

use App\Models\Asset;
use App\Models\Setting;
use App\Models\User;
use Tests\TestCase;

class AssetFormSectionsTest extends TestCase
{
    /**
     * @return list<string>
     */
    private function openSections(string $html): array
    {
        preg_match_all('/id="section-(\w+)" class="form-section"\s*>/', $html, $open);

        return $open[1];
    }

    public function test_optional_sections_start_hidden_for_a_new_asset(): void
    {
        $html = $this->actingAs(User::factory()->superuser()->create())->get(route('hardware.create'))
            ->assertOk()
            ->assertSee(trans('asset-form.more_question'))
            ->assertSee('name="notes"', false)
            ->getContent();

        $this->assertSame([], $this->openSections($html));
        foreach (['assignment', 'purchase', 'shipment', 'replacement', 'image', 'more'] as $section) {
            $this->assertStringContainsString('data-section="'.$section.'"', $html);
        }
    }

    public function test_sections_with_data_are_open_when_editing(): void
    {
        $asset = Asset::factory()->create(['purchase_cost' => 900, 'replacement_due_on' => today()->addYear()]);

        $html = $this->actingAs(User::factory()->superuser()->create())->get(route('hardware.edit', $asset))->assertOk()->getContent();

        $this->assertContains('purchase', $this->openSections($html));
        $this->assertContains('replacement', $this->openSections($html));
        $this->assertStringNotContainsString('data-section="assignment"', $html);
    }

    public function test_the_shipment_link_opens_its_section(): void
    {
        $html = $this->actingAs(User::factory()->superuser()->create())->get(route('hardware.create', ['shipment' => 1]))->assertOk()->getContent();

        $this->assertSame(['shipment'], $this->openSections($html));
    }

    public function test_an_asset_is_created_with_only_the_basic_fields(): void
    {
        $template = Asset::factory()->make();

        $this->actingAs(User::factory()->superuser()->create())->post(route('hardware.store'), [
            'asset_tags' => [1 => 'HQ-701-LP'],
            'model_id' => $template->model_id,
            'status_id' => $template->status_id,
            'notes' => 'Charger replaced in May',
        ])->assertSessionHasNoErrors();

        $asset = Asset::where('asset_tag', 'HQ-701-LP')->firstOrFail();
        $this->assertSame('Charger replaced in May', $asset->notes);
        $this->assertNull($asset->replacement_due_on);
        $this->actingAs(User::factory()->superuser()->create())->get(route('hardware.show', $asset))->assertOk()->assertSee('Charger replaced in May');
    }

    public function test_the_requestable_option_can_be_turned_off(): void
    {
        $this->actingAs(User::factory()->superuser()->create());
        $forms = ['hardware.create', 'models.create', 'accessories.create', 'licenses.create'];
        foreach ($forms as $form) {
            $this->get(route($form))->assertOk()->assertSee('name="requestable"', false);
        }

        $this->settings->set(['requests_enabled' => false]);
        foreach ($forms as $form) {
            $this->get(route($form))->assertOk()->assertDontSee('name="requestable"', false);
        }

        // Turning it off keeps what was already recorded.
        $asset = Asset::factory()->create(['requestable' => 1]);
        $this->get(route('hardware.edit', $asset))->assertSee('<input type="hidden" name="requestable" value="1">', false);
        $this->assertFalse((bool) Setting::first()->requests_enabled);
    }
}
