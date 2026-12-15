<?php

namespace Tests\Unit\Models;

use App\Models\CheckoutAcceptance;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CheckoutAcceptancePdfTest extends TestCase
{
    /**
     * Widths are in CSS pixels, so an image of 120 pixels is printed 120 points wide.
     */
    public static function images(): array
    {
        return [
            'svg with a size' => ['<svg xmlns="http://www.w3.org/2000/svg" width="120" height="40"></svg>', '160.00', '53.33'],
            'svg with only a viewBox' => ['<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 120 40"></svg>', '160.00', '53.33'],
            'svg wider than the page' => ['<svg xmlns="http://www.w3.org/2000/svg" width="1076" height="200"></svg>', '717.33', '133.33'],
        ];
    }

    #[DataProvider('images')]
    public function test_images_are_printed_at_their_size_and_fit_the_page(string $image, string $width, string $height): void
    {
        $this->assertStringContainsString(
            'width="'.$width.'" height="'.$height.'"',
            $this->imageTag($image)
        );
    }

    public function test_signature_png_gets_an_explicit_size(): void
    {
        $png = imagecreatetruecolor(300, 90);
        ob_start();
        imagepng($png);

        $this->assertStringContainsString('width="400.00" height="120.00"', $this->imageTag((string) ob_get_clean()));
    }

    private function imageTag(string $image): string
    {
        return (fn () => $this->pdfImageTag(base64_encode($image)))->call(new CheckoutAcceptance);
    }
}
