<?php

declare(strict_types=1);

namespace RentalManager\Modules\Reporting\Presentation;

use RentalManager\Kernel\Errors\NotFound;
use RentalManager\Kernel\Errors\ValidationFailed;
use RentalManager\Kernel\Http\BaseController;
use RentalManager\Kernel\Http\FileResponse;
use RentalManager\Kernel\Http\Request;
use RentalManager\Kernel\Http\Response;
use RentalManager\Modules\Reporting\Application\ReportFiles;
use RentalManager\Modules\Reporting\Application\Reports;
use RentalManager\Modules\Reporting\Application\UnitStatement;
use RuntimeException;

/**
 * The MVP reports (PLAN T10.2), each as JSON and as CSV and PDF files with the same filters:
 * overdue (`renter_id`, `unit_id`), income (`from`, `to` as YYYY-MM), receipts (`from`, `to` dates, `status`,
 * `renter_id`) and deposits held (no filters).
 */
final class ReportsController extends BaseController
{
    private const ULID = '/^[0-9A-HJKMNP-TV-Z]{26}$/D';
    private const YEAR_MIN = 2000;
    private const YEAR_MAX = 2100;
    private const MONTH = '/^\d{4}-(0[1-9]|1[0-2])$/D';

    public function __construct(
        private readonly Reports $reports,
        private readonly ReportFiles $files,
        private readonly UnitStatement $units
    ) {
    }

    public function overdue(Request $request): Response
    {
        return $this->ok($this->view('overdue', $request));
    }

    public function overdueCsv(Request $request): FileResponse
    {
        return $this->csv('overdue', $request);
    }

    public function overduePdf(Request $request): FileResponse
    {
        return $this->pdf('overdue', $request);
    }

    public function income(Request $request): Response
    {
        return $this->ok($this->view('income', $request));
    }

    public function incomeCsv(Request $request): FileResponse
    {
        return $this->csv('income', $request);
    }

    public function incomePdf(Request $request): FileResponse
    {
        return $this->pdf('income', $request);
    }

    public function receipts(Request $request): Response
    {
        return $this->ok($this->view('receipts', $request));
    }

    public function receiptsCsv(Request $request): FileResponse
    {
        return $this->csv('receipts', $request);
    }

    public function receiptsPdf(Request $request): FileResponse
    {
        return $this->pdf('receipts', $request);
    }

    public function deposits(Request $request): Response
    {
        return $this->ok($this->view('deposits', $request));
    }

    public function depositsCsv(Request $request): FileResponse
    {
        return $this->csv('deposits', $request);
    }

    public function depositsPdf(Request $request): FileResponse
    {
        return $this->pdf('deposits', $request);
    }

    public function unit(Request $request): Response
    {
        return $this->ok($this->view('unit', $request));
    }

    public function unitCsv(Request $request): FileResponse
    {
        return $this->csv('unit', $request);
    }

    public function unitPdf(Request $request): FileResponse
    {
        return $this->pdf('unit', $request);
    }

    /** @return array<string, mixed> */
    private function view(string $report, Request $request): array
    {
        $query = $request->query();
        if ($report === 'overdue') {
            $input = $this->input($query)->only('renter_id', 'unit_id');
            $renter = $input->string('renter_id', false, 26);
            $unit = $input->string('unit_id', false, 26);
            $input->validate();
            return $this->reports->overdue(self::id($renter), self::id($unit));
        }
        if ($report === 'income') {
            $input = $this->input($query)->only('from', 'to');
            $from = $input->string('from', false, 7);
            $to = $input->string('to', false, 7);
            $input->validate();
            $errors = [];
            foreach (['from' => $from, 'to' => $to] as $field => $month) {
                if ($month !== null && preg_match(self::MONTH, $month) !== 1) {
                    $errors[$field] = 'invalid';
                }
            }
            if ($errors !== []) {
                throw ValidationFailed::fields($errors);
            }
            return $this->reports->income($from, $to);
        }
        if ($report === 'receipts') {
            $input = $this->input($query)->only('from', 'to', 'status', 'renter_id');
            $from = $input->date('from', false);
            $to = $input->date('to', false);
            $status = $input->enum('status', ['issued', 'voided'], false);
            $renter = $input->string('renter_id', false, 26);
            $input->validate();
            return $this->reports->receipts($from, $to, $status, self::id($renter));
        }
        if ($report === 'unit') {
            $input = $this->input($query)->only('year');
            $year = $input->int('year', false, self::YEAR_MIN, self::YEAR_MAX);
            $input->validate();
            return $this->units->show((string) self::id($request->param('id') ?? ''), $year);
        }
        $this->input($query)->only()->validate();
        return $this->reports->deposits();
    }

    private function csv(string $report, Request $request): FileResponse
    {
        [$content, $filename] = $this->files->csv($report, $this->view($report, $request));
        return self::file($content, 'text/csv; charset=utf-8', $filename);
    }

    private function pdf(string $report, Request $request): FileResponse
    {
        [$content, $filename] = $this->files->pdf($report, $this->view($report, $request));
        return self::file($content, 'application/pdf', $filename);
    }

    /** A filter id that cannot be a public id names nothing in this account, so it is a 404 like a foreign one. */
    private static function id(?string $value): ?string
    {
        if ($value !== null && preg_match(self::ULID, $value) !== 1) {
            throw new NotFound('not_found', 'Unknown resource id.');
        }
        return $value;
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
