<?php

namespace Tests\Unit\Labels;

use App\Models\Asset;
use App\Models\Company;
use App\Models\Labels\Label as LabelTemplate;
use App\Models\Labels\Sheet;
use App\Models\Labels\Sheets\Avery\_5267_A;
use App\Models\Labels\Sheets\Avery\L4736_A;
use App\Models\Setting;
use App\View\Label;
use Illuminate\Support\Collection;
use TCPDF;
use Tests\TestCase;

class LabelTemplateRenderTest extends TestCase
{
    public function test_every_label_template_renders_one_label_per_asset(): void
    {
        $this->settings->set([
            'label2_enable' => 1,
            'label2_2d_type' => 'QRCODE',
            'label2_1d_type' => 'C128',
            'label2_title' => '{COMPANY}',
            'label2_fields' => 'Tag=asset_tag;Name=name;Serial=serial',
        ]);
        $assets = Asset::factory()->count(2)->for(Company::factory())->create();

        foreach (LabelTemplate::find() as $template) {
            $pdf = $this->render($template, $assets);

            $this->assertStringStartsWith('%PDF-', $pdf, $template->getName());
            $this->assertSame(
                $template instanceof Sheet ? 1 : 2,
                preg_match_all('#/Type\s*/Page\b#', $pdf),
                $template->getName()
            );
        }
    }

    public function test_sheets_keep_their_paper_size(): void
    {
        $this->assertEqualsWithDelta(210, (new L4736_A)->getWidth(), 0.5);
        $this->assertEqualsWithDelta(297, (new L4736_A)->getHeight(), 0.5);
        $this->assertEqualsWithDelta(8.5, (new _5267_A)->getWidth(), 0.01);
        $this->assertEqualsWithDelta(11, (new _5267_A)->getHeight(), 0.01);
    }

    public function test_barcodes_keep_their_exact_size_in_inches(): void
    {
        $pdf = $this->createPartialMock(TCPDF::class, ['Rect']);
        $right = $bottom = 0;
        $pdf->method('Rect')->willReturnCallback(function ($x, $y, $width, $height) use (&$right, &$bottom) {
            $right = max($right, $x + $width);
            $bottom = max($bottom, $y + $height);
        });

        (new _5267_A)->write2DBarcode($pdf, 'https://example.com/hardware/1', 'QRCODE', 0.1, 0.2, 0.39, 0.39);

        $this->assertEqualsWithDelta(0.49, $right, 0.001);
        $this->assertEqualsWithDelta(0.59, $bottom, 0.001);
    }

    public function test_pdf_library_reads_uploads_and_nothing_remote(): void
    {
        $this->assertContains(config('filesystems.disks.public.root'), K_ALLOWED_PATHS);
        $this->assertSame([], K_ALLOWED_HOSTS);
    }

    private function render(LabelTemplate $template, Collection $assets): string
    {
        $label = (new Label)
            ->with('assets', $assets)
            ->with('settings', Setting::getSettings())
            ->with('template', $template)
            ->with('bulkedit', false)
            ->with('count', $assets->count());

        ob_start();

        try {
            $label->render();

            return (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }
    }
}
