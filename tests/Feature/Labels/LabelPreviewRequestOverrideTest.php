<?php

namespace Tests\Feature\Labels;

use App\Models\Setting;
use App\Models\User;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Regression tests for two defects in the label-preview endpoint:
 *
 *   1. The `settings[key]=value` override loop used to mutate the live
 *      `Setting::getSettings()` singleton, poisoning the static cache for
 *      every subsequent request on the same PHP-FPM worker. A clone keeps
 *      preview overrides request-scoped. An allowlist on the label2_ prefix
 *      bounds the attack surface to the keys the Settings UI actually sends.
 *
 *   2. The label2 renderer called `range(1, $settings->label2_empty_row_count)`
 *      and materialized the full result before `->take()` truncated it to
 *      the template's physical capacity. An unbounded request value therefore
 *      scaled CPU and memory with user input (CWE-400 / CWE-1284).
 */
class LabelPreviewRequestOverrideTest extends TestCase
{
    /**
     * Every test here hits the label preview endpoint which routes
     * through App\View\Label::render(), which calls TCPDF's Output()
     * with destination='I' (inline). TCPDF's 'I' mode `print`s the
     * PDF bytes, and PHPUnit's HTTP test harness doesn't always
     * capture those cleanly, so without a buffer the PDF stream
     * bleeds into CI stdout and interleaves with the progress line.
     * Save the outer OB level so we only clean down to our own.
     */
    private int $outerObLevel = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->outerObLevel = ob_get_level();
        ob_start();
    }

    protected function tearDown(): void
    {
        while (ob_get_level() > $this->outerObLevel) {
            ob_end_clean();
        }
        parent::tearDown();
    }

    #[Test]
    public function non_label2_override_does_not_mutate_the_setting_singleton(): void
    {
        $this->settings->set(['per_page' => 20]);

        $this->actingAs(User::factory()->create())
            ->get(route('labels.show', ['labelName' => 'DefaultLabel']).'?settings[per_page]=1');

        $this->assertSame(
            20,
            (int) Setting::getSettings()->per_page,
            'A non-allowlisted override must not reach Setting::getSettings().'
        );
    }

    #[Test]
    public function label2_override_does_not_mutate_the_setting_singleton(): void
    {
        $this->settings->set(['label2_title' => 'ORIGINAL']);

        $this->actingAs(User::factory()->create())
            ->get(route('labels.show', ['labelName' => 'DefaultLabel']).'?settings[label2_title]=HACKED');

        $this->assertSame(
            'ORIGINAL',
            Setting::getSettings()->label2_title,
            'Even an allowlisted override must stay scoped to the clone, not the singleton.'
        );
    }

    #[Test]
    public function preview_does_not_amplify_memory_when_label2_empty_row_count_is_a_large_integer(): void
    {
        // The clamp inside Label::materializeFieldsForAsset bounds the request
        // value to the template's physical capacity before range() runs. The
        // bench compares a baseline request (empty_row_count=1) against the
        // attacker scenario (500000). If the clamp works, both need the same
        // peak memory because both runs materialize at most
        // DefaultLabel::getSupportFields() rows. Without it, the attacker
        // scenario needs about 25 MB more; much smaller values stay hidden
        // under the memory the PDF itself uses.
        $this->settings->set([
            'label2_enable' => 1,
            'label2_template' => 'DefaultLabel',
            'label2_fields' => 'Asset Tag=asset_tag',
        ]);

        // The first render loads fonts and classes that stay in memory.
        $this->measurePreviewPeak(1);

        $delta = $this->measurePreviewPeak(500000) - $this->measurePreviewPeak(1);
        $this->assertLessThan(
            1 * 1024 * 1024,
            $delta,
            'Clamp failed. Attacker scenario grew peak memory by '.$delta.' bytes over the baseline.'
        );
    }

    /**
     * Peak memory one preview needs on top of what was already in use.
     *
     * Each rendered PDF leaves a few MB of circular references behind until
     * PHP's garbage collector runs, so they are collected before measuring.
     */
    private function measurePreviewPeak(int $emptyRowCount): int
    {
        $user = User::factory()->create();

        gc_collect_cycles();
        memory_reset_peak_usage();
        $memoryBefore = memory_get_usage();

        // TCPDF echoes bytes to the output stream, so isolate each render.
        ob_start();
        $this->actingAs($user)
            ->get(route('labels.show', ['labelName' => 'DefaultLabel']).'?settings[label2_empty_row_count]='.$emptyRowCount)
            ->assertOk();
        ob_end_clean();

        return memory_get_peak_usage() - $memoryBefore;
    }

    #[Test]
    public function preview_renders_a_pdf_when_label2_empty_row_count_is_negative(): void
    {
        // range(1, -1) throws a ValueError in PHP 8, so a negative override
        // used to blow the request. The clamp drops anything below 0 to 0.
        $this->settings->set([
            'label2_enable' => 1,
            'label2_template' => 'DefaultLabel',
            'label2_fields' => 'Asset Tag=asset_tag',
        ]);

        $this->actingAs(User::factory()->create())
            ->get(route('labels.show', ['labelName' => 'DefaultLabel']).'?settings[label2_empty_row_count]=-5')
            ->assertOk();
    }

    #[Test]
    public function preview_renders_a_pdf_when_label2_empty_row_count_is_non_numeric(): void
    {
        // `(int) 'banana'` is 0 in PHP, so the clamp also handles junk input.
        $this->settings->set([
            'label2_enable' => 1,
            'label2_template' => 'DefaultLabel',
            'label2_fields' => 'Asset Tag=asset_tag',
        ]);

        $this->actingAs(User::factory()->create())
            ->get(route('labels.show', ['labelName' => 'DefaultLabel']).'?settings[label2_empty_row_count]=banana')
            ->assertOk();
    }
}
