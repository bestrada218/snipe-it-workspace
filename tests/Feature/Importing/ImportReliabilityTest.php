<?php

namespace Tests\Feature\Importing;

use App\Models\Asset;
use App\Models\Category;
use App\Models\CustomField;
use App\Models\Import;
use App\Models\Statuslabel;
use App\Models\User;
use App\Services\AssetTagSequence;
use Illuminate\Testing\TestResponse;
use Tests\Support\Importing\CleansUpImportFiles;
use Tests\TestCase;

/** What an import may never do: change what the file does not mention, or claim what it did not save. */
class ImportReliabilityTest extends TestCase
{
    use CleansUpImportFiles;

    public function test_updating_by_id_without_a_tag_column_keeps_the_tag(): void
    {
        $this->settings->enableAutoIncrement();
        $asset = Asset::factory()->create(['asset_tag' => 'KEEP-007']);

        $this->import("id,item name\n{$asset->id},Renamed\n", ['id' => 'id', 'item name' => 'item_name'], ['import-update' => true])
            ->assertSuccessful();

        $this->assertSame('KEEP-007', $asset->refresh()->asset_tag);
        $this->assertSame('Renamed', $asset->name);
    }

    public function test_an_update_that_cannot_be_saved_is_reported_as_an_error(): void
    {
        $asset = Asset::factory()->create(['asset_tag' => 'KEEP-008', 'name' => 'Before']);

        $response = $this->import("asset tag,item name\nKEEP-008,".str_repeat('a', 300)."\n", ['asset tag' => 'asset_tag', 'item name' => 'item_name'], ['import-update' => true]);

        $this->assertSame('Before', $asset->refresh()->name);
        $response->assertJsonPath('status', 'import-errors');
    }

    public function test_values_that_cannot_be_read_do_not_erase_what_was_there(): void
    {
        $asset = Asset::factory()->create(['asset_tag' => 'KEEP-009', 'purchase_cost' => 50, 'purchase_date' => '2024-02-01']);

        $response = $this->import("asset tag,purchase cost,purchase date\nKEEP-009,abc,31/31/2024\n", ['asset tag' => 'asset_tag', 'purchase cost' => 'purchase_cost', 'purchase date' => 'purchase_date'], ['import-update' => true]);

        $asset->refresh();
        $this->assertEquals(50, $asset->purchase_cost);
        $this->assertSame('2024-02-01', $asset->purchase_date->format('Y-m-d'));
        $response->assertJsonPath('status', 'import-errors');
    }

    public function test_keeping_blank_cells_also_keeps_custom_fields_and_applies_zero_and_no(): void
    {

        $field = CustomField::factory()->create(['name' => 'Dock code']);
        $asset = Asset::factory()->create(['asset_tag' => 'KEEP-010', 'requestable' => 1, 'warranty_months' => 12]);
        $asset->forceFill([$field->db_column_name() => 'D-1'])->save();

        $this->import("asset tag,requestable,warranty months,Dock code\nKEEP-010,no,0,\n", ['asset tag' => 'asset_tag', 'requestable' => 'requestable', 'warranty months' => 'warranty_months', 'dock code' => $field->db_column_name()], ['import-update' => true, 'import-preserve-blanks' => true])
            ->assertSuccessful();

        $asset->refresh();
        $this->assertSame('D-1', $asset->{$field->db_column_name()});
        $this->assertEquals(0, $asset->requestable);
        $this->assertEquals(0, $asset->warranty_months);
    }

    public function test_a_custom_field_is_read_from_the_column_it_was_mapped_to(): void
    {

        $field = CustomField::factory()->create(['name' => 'Dock code']);
        $asset = Asset::factory()->create(['asset_tag' => 'KEEP-011']);

        $this->import("asset tag,Dock\nKEEP-011,D-2\n", ['asset tag' => 'asset_tag', 'dock' => $field->db_column_name()], ['import-update' => true])
            ->assertSuccessful();

        $this->assertSame('D-2', $asset->refresh()->{$field->db_column_name()});
    }

    public function test_a_western_windows_file_is_not_read_as_cyrillic(): void
    {
        $asset = Asset::factory()->create(['asset_tag' => 'KEEP-012']);
        $csv = mb_convert_encoding("asset tag,item name\nKEEP-012,Peña Ibáñez Muñoz\n", 'Windows-1252', 'UTF-8');

        $this->import($csv, ['asset tag' => 'asset_tag', 'item name' => 'item_name'], ['import-update' => true])->assertSuccessful();

        $this->assertSame('Peña Ibáñez Muñoz', $asset->refresh()->name);
    }

    public function test_a_rejected_tag_does_not_stop_the_rows_after_it(): void
    {
        $this->settings->set(['asset_tag_format' => AssetTagSequence::FORMAT_LOCATION]);
        $template = Asset::factory()->make();
        $status = Statuslabel::find($template->status_id);
        $model = $template->model;
        $rows = "asset tag,model name,category,status\n"
            ."QZ-001-LP,{$model->name},{$model->category->name},{$status->name}\n"
            ."GOOD-2,{$model->name},{$model->category->name},{$status->name}\n";

        $response = $this->import($rows, ['asset tag' => 'asset_tag', 'model name' => 'asset_model', 'category' => 'category', 'status' => 'status']);

        $response->assertJsonPath('status', 'import-errors');
        $this->assertFalse(Asset::where('asset_tag', 'QZ-001-LP')->exists());
        $this->assertTrue(Asset::where('asset_tag', 'GOOD-2')->exists());
    }

    public function test_an_import_cannot_change_the_type_of_a_category_in_use(): void
    {
        $asset = Asset::factory()->create();
        $category = $asset->model->category;

        $this->import("name,category type\n{$category->name},accessory\n", ['name' => 'name', 'category type' => 'category_type'], ['import-type' => 'category', 'import-update' => true]);

        $this->assertSame('asset', Category::find($category->id)->category_type);
    }

    public function test_an_item_with_a_status_that_is_not_deployable_is_not_checked_out(): void
    {
        $pending = Statuslabel::factory()->pending()->create();
        $asset = Asset::factory()->create(['asset_tag' => 'KEEP-013', 'status_id' => $pending->id]);
        $person = User::factory()->create();

        $this->import("asset tag,username\nKEEP-013,{$person->username}\n", ['asset tag' => 'asset_tag', 'username' => 'username'], ['import-update' => true]);

        $this->assertNull($asset->refresh()->assigned_to);
    }

    public function test_an_unknown_import_type_is_refused(): void
    {
        $this->import("name\nx\n", ['name' => 'name'], ['import-type' => 'bogus'])->assertJsonPath('status', 'error');
        $this->import("name\nx\n", 'name', ['import-type' => 'category'])->assertJsonPath('status', 'error');
    }

    private function import(string $csv, array|string $mappings, array $options = []): TestResponse
    {
        $this->actingAsForApi(User::factory()->superuser()->create())
            ->postJson(route('api.imports.store'), ['files' => [$this->tempUploadedFile('test.csv', $csv)]])
            ->assertSuccessful();

        return $this->postJson(route('api.imports.importFile', Import::latest('id')->first()->id), $options + [
            'import-type' => 'asset',
            'column-mappings' => $mappings,
        ]);
    }
}
