<?php

declare(strict_types=1);

namespace RentalManager\Tests\Integration;

use PHPUnit\Framework\TestCase;
use RentalManager\Kernel\Health\PdfRenderer;
use RuntimeException;

/** PDFs load nothing named in their HTML, from the web or from disk (PLAN T5.4: remote resources disabled). */
final class PdfAssetsTest extends TestCase
{
    public function testPlainHtmlRendersAndAnyOutsideResourceStopsTheRender(): void
    {
        $uploads = wp_upload_dir(null, false)['basedir'];
        wp_mkdir_p($uploads);
        $renderer = new PdfRenderer();
        self::assertStringStartsWith('%PDF-', $renderer->html($uploads, '<p>إيصال</p>', true));
        $outside = [
            '<p><img src="https://example.invalid/a.png"></p>',
            '<p><img src="' . ABSPATH . 'wp-includes/images/w-logo-blue.png"></p>',
            '<style>@import url(https://example.invalid/a.css);</style><p>x</p>',
            '<p style="background:url(https://example.invalid/b.png)">x</p>',
        ];
        foreach ($outside as $html) {
            try {
                $renderer->html($uploads, $html, true);
                self::fail('Rendered with an outside resource: ' . $html);
            } catch (RuntimeException $refused) {
                self::assertSame('PDF rendering does not load outside resources.', $refused->getMessage());
            }
        }
        self::assertSame([], glob($uploads . '/rm-health-pdf-*'), 'Every render cleans up its folder.');
    }
}
