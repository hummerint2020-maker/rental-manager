<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Presentation;

use RentalManager\Kernel\Http\BaseController;
use RentalManager\Kernel\Http\FileResponse;
use RentalManager\Kernel\Http\Request;
use RentalManager\Kernel\Http\Response;
use RentalManager\Kernel\Time\LocalDate;
use RentalManager\Modules\Billing\Application\RenterStatements;
use RuntimeException;

/** A renter's statement for a date range (PLAN T5.8), as JSON, CSV or PDF; `from` and `to` are optional dates. */
final class StatementsController extends BaseController
{
    public function __construct(private readonly RenterStatements $statements)
    {
    }

    public function show(Request $request): Response
    {
        [$from, $to] = $this->range($request);
        return $this->ok($this->statements->statement($this->publicId($request), $from, $to));
    }

    public function csv(Request $request): FileResponse
    {
        [$from, $to] = $this->range($request);
        [$content, $filename] = $this->statements->csv($this->publicId($request), $from, $to);
        return self::file($content, 'text/csv; charset=utf-8', $filename);
    }

    public function pdf(Request $request): FileResponse
    {
        [$from, $to] = $this->range($request);
        [$content, $filename] = $this->statements->pdf($this->publicId($request), $from, $to);
        return self::file($content, 'application/pdf', $filename);
    }

    /** @return array{?LocalDate, ?LocalDate} */
    private function range(Request $request): array
    {
        $input = $this->input($request->query())->only('from', 'to');
        $from = $input->date('from', false);
        $to = $input->date('to', false);
        $input->validate();
        return [$from, $to];
    }

    private static function file(string $content, string $mime, string $filename): FileResponse
    {
        $stream = fopen('php://temp', 'r+');
        if ($stream === false) {
            throw new RuntimeException('Could not open a temporary stream.');
        }
        fwrite($stream, $content);
        rewind($stream);
        return new FileResponse($stream, strlen($content), $mime, $filename);
    }
}
