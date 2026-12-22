<?php

namespace Tests\Feature\Assets\Ui;

use App\Models\Asset;
use App\Models\AssetModel;
use App\Models\AssetTagSite;
use App\Models\AssetTagState;
use App\Models\Location;
use App\Models\Manufacturer;
use App\Models\Supplier;
use App\Models\User;
use App\Services\AssetCsvImport;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class AssetCsvImportTest extends TestCase
{
    private AssetTagSite $site;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake();
        $this->settings->set(['asset_tag_format' => 'location']);
        $state = AssetTagState::create(['code' => 'CA', 'name' => 'California', 'active' => true]);
        $this->site = AssetTagSite::create(['state_id' => $state->id, 'code' => 'NC', 'location_id' => Location::factory()->create(['name' => 'North office'])->id, 'active' => true]);
        $this->actingAs(User::factory()->superuser()->create());
    }

    private function upload(string $content): TestResponse
    {
        return $this->post(route('hardware.csv.upload'), ['file' => UploadedFile::fake()->createWithContent('assets.csv', $content)]);
    }

    /**
     * @param  list<string>  $rows
     */
    private function results(array $rows, string $header = 'State,Location,Type,Model,Asset tag,Serial number,Manufacturer'): array
    {
        return AssetCsvImport::analyze(AssetCsvImport::parse(implode("\n", [$header, ...$rows])));
    }

    public function test_pages_render_and_need_permission(): void
    {
        $this->get(route('hardware.csv.create'))->assertOk()->assertSee('North office')->assertSee(trans('asset-csv.columns.warranty_months'));
        $this->get(route('hardware.csv.template'))->assertOk()->assertDownload(trans('asset-csv.template_name').'.csv');

        $this->actingAs(User::factory()->viewAssets()->create());
        $this->get(route('hardware.csv.create'))->assertForbidden();
        $this->upload('x')->assertForbidden();
    }

    public function test_the_template_says_which_columns_are_required_and_can_be_uploaded(): void
    {
        $template = AssetCsvImport::template();
        $this->assertStringContainsString('State (required)', $template);
        $this->assertStringContainsString('Asset tag (optional)', $template);

        $rows = AssetCsvImport::parse($template.'CA,NC,LP,Latitude,,,Dell,,,,,,,,,'."\n");
        $this->assertSame('Latitude', $rows[2]['model']);
    }

    public function test_importing_adds_to_what_exists_and_changes_nothing(): void
    {
        AssetModel::factory()->create(['name' => 'Latitude 5450', 'require_serial' => 0]);
        $existing = Asset::factory()->create(['asset_tag' => 'CA-NC-LP-001', 'serial' => 'SN-1', 'notes' => 'Original']);
        $before = $existing->fresh()->getAttributes();

        $this->upload(implode("\n", [
            'State,Location,Type,Model,Asset tag,Serial number,Manufacturer,Notes,Supplier,Purchase date,Purchase cost,Warranty in months,Operating system',
            'CA,NC,LP,Latitude 5450,,SN-2,,First,,2026-05-31,"1,250.50",36,Windows 11',
            'california,north office,Laptop,latitude 5450,CA-NC-LP-010,SN-3,,,,,,,',
            'CA,NC,AP,U6 Pro,,,Ubiquiti,,Local supplier,,,,',
            'CA,NC,LP,Latitude 5450,CA-NC-LP-001,SN-9,,Replaced?,,,,,',
            'CA,NC,LP,Latitude 5450,,sn-1,,,,,,,',
            'CA,NC,LP,Latitude 5450,,SN-2,,,,,,,',
        ]))->assertSessionHasNoErrors()->assertRedirect();
        $token = basename(Storage::files('private_uploads/asset-csv')[0], '.csv');
        $token = substr($token, strpos($token, '-') + 1);

        $this->assertSame(1, Asset::count());
        $this->get(route('hardware.csv.preview', $token))->assertOk()
            ->assertSee(trans_choice('asset-csv.will_add', 3, ['count' => 3]))
            ->assertSee(trans_choice('asset-csv.will_skip', 3, ['count' => 3]))
            ->assertSee('CA-NC-LP-002')->assertSee('CA-NC-AP-001');
        $this->get(route('hardware.csv.left_out', $token))->assertOk();

        $this->post(route('hardware.csv.store', $token))->assertRedirect(route('hardware.index'))->assertSessionHas('success')->assertSessionHas('warning');

        $this->assertSame(4, Asset::count());
        $this->assertSame($before, $existing->fresh()->getAttributes());
        $added = Asset::where('serial', 'SN-2')->firstOrFail();
        $this->assertSame('First', $added->notes);
        $this->assertSame('Windows 11', $added->operating_system);
        $this->assertSame('2026-05-31', $added->purchase_date->toDateString());
        $this->assertEquals(1250.5, $added->purchase_cost);
        $this->assertSame($this->site->location_id, (int) $added->location_id);
        $this->assertNull($added->assigned_to);
        $this->assertTrue(Asset::where('asset_tag', 'CA-NC-LP-010')->exists());
        $this->assertSame('Ubiquiti', AssetModel::where('name', 'U6 Pro')->firstOrFail()->manufacturer->name);
        $this->assertSame(1, Supplier::where('name', 'Local supplier')->count());

        // The same upload cannot be added twice.
        $this->post(route('hardware.csv.store', $token))->assertRedirect(route('hardware.csv.create'));
        $this->assertSame(4, Asset::count());
    }

    public function test_generated_tags_follow_the_highest_number(): void
    {
        AssetModel::factory()->create(['name' => 'Latitude', 'require_serial' => 0]);
        Asset::factory()->create(['asset_tag' => 'CA-NC-LP-004']);

        $results = $this->results(['CA,NC,LP,Latitude,,,', 'CA,NC,LP,Latitude,CA-NC-LP-006,,', 'CA,NC,AP,Latitude,,,']);

        $this->assertSame(['CA-NC-LP-005', 'CA-NC-LP-006', 'CA-NC-AP-001'], array_column($results, 'tag'));
    }

    public function test_a_tag_must_match_the_format_and_the_type_of_its_row(): void
    {
        AssetModel::factory()->create(['name' => 'Latitude', 'require_serial' => 0]);

        $results = $this->results(['CA,NC,LP,Latitude,CA-NC-AP-003,,', 'CA,NC,LP,Latitude,CA-003-LP,,', 'CA,NC,LP,Latitude,CA-NC-LP-003,,']);

        $this->assertSame([AssetCsvImport::ERROR, AssetCsvImport::ERROR, AssetCsvImport::ADD], array_column($results, 'result'));
        $this->assertSame([trans('asset-tags.old_format_rejected')], $results[1]['reasons']);
    }

    public function test_wrong_rows_say_what_to_fix(): void
    {
        AssetModel::factory()->create(['name' => 'Needs serial', 'require_serial' => 1]);

        $results = $this->results([
            'CA,ZZ,LP,Needs serial,,S1,',
            'CA,NC,XX,Needs serial,,S2,',
            'CA,NC,LP,Needs serial,,,',
            'CA,NC,LP,Brand new,,,',
            'CA,NC,LP,Needs serial,TX-NC-LP-001,S5,',
            ',,,,,S6,',
        ]);

        $this->assertSame(array_fill(0, 6, 'error'), array_column($results, 'result'));
        $this->assertSame([trans('asset-csv.errors.site_unknown', ['state' => 'CA', 'location' => 'ZZ'])], $results[0]['reasons']);
        $this->assertSame([trans('asset-csv.errors.type_unknown', ['type' => 'XX'])], $results[1]['reasons']);
        $this->assertSame([trans('asset-csv.errors.serial_required', ['model' => 'Needs serial'])], $results[2]['reasons']);
        $this->assertSame([trans('asset-csv.errors.manufacturer_required', ['model' => 'Brand new'])], $results[3]['reasons']);
        $this->assertCount(3, $results[5]['reasons']);

        $dates = $this->results(['CA,NC,LP,Needs serial,S7,03/04/2026,abc'], 'State,Location,Type,Model,Serial number,Purchase date,Purchase cost');
        $this->assertCount(2, $dates[0]['reasons']);
    }

    public function test_dangerous_values_are_refused(): void
    {
        AssetModel::factory()->create(['name' => 'Latitude', 'require_serial' => 0]);

        $results = $this->results([
            'CA,NC,LP,Latitude,,=1+1,',
            'CA,NC,LP,Latitude,,@SUM(A1),',
            'CA,NC,LP,Latitude,,-cmd|calc,',
            'CA,NC,LP,<script>alert(1)</script>,,,Dell',
            "CA,NC,LP,Latitude,,S\x07N,",
        ]);

        $this->assertSame(array_fill(0, 5, 'error'), array_column($results, 'result'));
        $this->assertSame('add', $this->results(["CA,NC,LP,Latitude,,SN-1'; DROP TABLE assets; --,"])[0]['result']);
    }

    public function test_other_kinds_of_files_are_refused(): void
    {
        foreach (["PK\x03\x04excel", "State,Location,Type,Model\n\0\0", '<html><body>State,Location</body></html>'] as $content) {
            $this->upload($content)->assertSessionHasErrors('file');
        }
        $this->upload("State,State,Location,Type,Model\nCA,CA,NC,LP,Latitude\n")->assertSessionHasErrors('file');
        $this->post(route('hardware.csv.upload'), ['file' => UploadedFile::fake()->create('assets.exe', 10)])->assertSessionHasErrors('file');
        $this->post(route('hardware.csv.upload'), ['file' => UploadedFile::fake()->create('assets.csv', 5000)])->assertSessionHasErrors('file');
    }

    public function test_everything_is_undone_when_a_row_fails_or_something_existing_changes(): void
    {
        AssetModel::factory()->create(['name' => 'Latitude', 'require_serial' => 0]);
        $existing = Asset::factory()->create(['asset_tag' => 'CA-NC-LP-001', 'serial' => 'SN-1']);
        $rows = AssetCsvImport::parse("State,Location,Type,Model,Serial number,Supplier\nCA,NC,LP,Latitude,SN-2,New supplier\nCA,NC,LP,Latitude,SN-3,\n");
        $attempts = [
            fn (Asset $asset) => $asset->serial === 'SN-3' ? throw ValidationException::withMessages(['serial' => 'Refused']) : null,
            fn (Asset $asset) => $asset->serial === 'SN-3' ? DB::table('assets')->where('id', $existing->id)->update(['serial' => 'CHANGED']) : null,
        ];
        $active = null;
        Asset::created(function (Asset $asset) use (&$active): void {
            $active && $active($asset);
        });

        foreach ($attempts as $active) {
            try {
                AssetCsvImport::run($rows, auth()->user());
                $this->fail('The import was not undone.');
            } catch (ValidationException) {
                $this->assertSame(1, Asset::count());
                $this->assertSame('SN-1', $existing->fresh()->serial);
                $this->assertSame(0, Supplier::where('name', 'New supplier')->count());
            }
        }
    }

    public function test_files_saved_by_excel_in_spanish_are_read(): void
    {
        AssetModel::factory()->create(['name' => 'Latitude', 'require_serial' => 0]);
        $content = mb_convert_encoding("Estado (obligatoria);Ubicación (obligatoria);Tipo (obligatoria);Modelo (obligatoria);Número de serie;Costo de compra\r\nCA;NC;LP;Latitude;ÑU-1;1.250,50\r\n", 'Windows-1252', 'UTF-8');

        $results = AssetCsvImport::analyze(AssetCsvImport::parse($content));

        $this->assertSame('add', $results[0]['result']);
        $this->assertSame('ÑU-1', $results[0]['row']['serial']);
        $this->assertSame(1250.5, $results[0]['data']['purchase_cost']);
    }

    public function test_a_file_without_the_required_columns_is_refused(): void
    {
        $this->upload("Name,Serial number\nLaptop,S1\n")->assertSessionHasErrors('file');
        $this->upload("State,Location,Type,Model\n")->assertSessionHasErrors('file');
        $this->assertSame([], Storage::files('private_uploads/asset-csv'));
    }

    public function test_an_upload_belongs_to_its_author_and_models_need_permission(): void
    {
        $this->upload("State,Location,Type,Model,Manufacturer\nCA,NC,LP,New model,Dell\n");
        $name = basename(Storage::files('private_uploads/asset-csv')[0], '.csv');
        $token = substr($name, strpos($name, '-') + 1);

        $this->actingAs(User::factory()->createAssets()->create());
        $this->get(route('hardware.csv.preview', $token))->assertRedirect(route('hardware.csv.create'));
        $this->assertSame('error', $this->results(['CA,NC,LP,New model,,,Dell'])[0]['result']);
        $this->assertSame(0, Manufacturer::where('name', 'Dell')->count());
    }
}
