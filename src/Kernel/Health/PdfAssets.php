<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Health;

use RentalManager\Vendor\Mpdf\File\LocalContentLoaderInterface;
use RentalManager\Vendor\Mpdf\Http\ClientInterface;
use RentalManager\Vendor\Psr\Http\Message\RequestInterface;
use RuntimeException;

/**
 * Remote resources are disabled for every PDF: mPDF's asset fetcher gets this in place of both its HTTP client and
 * its file loader, so no image, stylesheet or font named in the HTML is ever read, from a URL or from disk. The
 * bundled fonts still load, because mPDF reads its font folder without the fetcher.
 */
final class PdfAssets implements ClientInterface, LocalContentLoaderInterface
{
    /** @return never */
    public function sendRequest(RequestInterface $request)
    {
        throw new RuntimeException('PDF rendering does not load outside resources.');
    }

    /**
     * @param string $path
     * @return never
     */
    public function load($path)
    {
        throw new RuntimeException('PDF rendering does not load outside resources.');
    }
}
