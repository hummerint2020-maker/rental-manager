<?php

declare(strict_types=1);

namespace RentalManager\Modules\Platform\Infrastructure;

use DateTimeImmutable;
use DateTimeZone;
use RentalManager\Kernel\Export\AccountExportSource;
use RentalManager\Kernel\Storage\StorageInterface;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Kernel\Tenancy\AccountPublicIds;
use RentalManager\Modules\Platform\Application\ExportArchiver;
use RentalManager\Modules\Platform\Domain\CsvLine;
use RuntimeException;
use ZipArchive;

/**
 * Writes the export ZIP (PLAN T9.5) through temporary files, so large tables never sit in memory: one UTF-8 CSV per
 * table (with a byte-order mark for spreadsheet apps), a README in Arabic and English, and the documents' files when
 * asked. The finished ZIP is copied into the account's private storage and every temporary file is removed.
 */
final class ZipExportArchiver implements ExportArchiver
{
    private const README = <<<'TXT'
        تصدير بيانات حسابك من Rental Manager.
        - كل ملف CSV فيه جدول واحد، والصف الأول أسماء الأعمدة.
        - المبالغ بأصغر وحدة للعملة (مثلاً قرش)، والأوقات بتوقيت UTC.
        - id وأعمدة *_id أرقام داخلية تربط الجداول ببعض داخل هذا التصدير.
        - رقم الهوية الكامل لا يُصدَّر؛ آخر أربعة أرقام فقط.
        - مجلد documents فيه ملفات المستندات إن طلبتها.

        Your Rental Manager account data.
        - Each CSV file holds one table; the first row names the columns.
        - Amounts are in the currency's minor unit (for example piasters or cents); times are UTC.
        - id and *_id columns are internal numbers that link the tables within this export.
        - Full national ids are not exported, only their last four digits.
        - The documents folder holds the documents' files when you asked for them.
        TXT;

    public function __construct(
        private readonly AccountExportSource $source,
        private readonly StorageInterface $storage,
        private readonly AccountContext $context,
        private readonly AccountPublicIds $accounts
    ) {
    }

    public function build(bool $includeDocuments, DateTimeImmutable $now): array
    {
        if (!class_exists(ZipArchive::class)) {
            throw new RuntimeException('The PHP zip extension is required for data exports.');
        }
        $temporary = [];
        try {
            $zipPath = $this->temporary($temporary);
            $zip = new ZipArchive();
            if ($zip->open($zipPath, ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('The export ZIP could not be created.');
            }
            $folder = 'rental-manager-export-' . $now->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d') . '/';
            $zip->addFromString($folder . 'README.txt', self::README . "\n");
            foreach ($this->source->tables() as $table) {
                $zip->addFile($this->csv($table, $temporary), $folder . $table . '.csv');
            }
            if ($includeDocuments) {
                $this->source->documents(function (string $path, $stream) use ($zip, $folder, &$temporary): void {
                    $copy = $this->temporary($temporary);
                    $target = fopen($copy, 'wb');
                    if ($target === false) {
                        throw new RuntimeException('A document could not be copied into the export.');
                    }
                    try {
                        stream_copy_to_stream($stream, $target);
                    } finally {
                        fclose($target);
                    }
                    $zip->addFile($copy, $folder . $path);
                });
            }
            if (!$zip->close()) {
                throw new RuntimeException('The export ZIP could not be written.');
            }
            $key = $this->storage->store($this->accounts->publicId($this->context->accountId), $zipPath);
            return ['key' => $key, 'size' => $this->storage->size($key)];
        } finally {
            foreach ($temporary as $path) {
                if (is_file($path)) {
                    unlink($path);
                }
            }
        }
    }

    /** @param list<string> $temporary */
    private function csv(string $table, array &$temporary): string
    {
        $path = $this->temporary($temporary);
        $handle = fopen($path, 'wb');
        if ($handle === false) {
            throw new RuntimeException('The export could not write ' . $table . '.csv.');
        }
        try {
            fwrite($handle, "\u{FEFF}");
            foreach ($this->source->rows($table) as $row) {
                fwrite($handle, CsvLine::format($row));
            }
        } finally {
            fclose($handle);
        }
        return $path;
    }

    /** @param list<string> $temporary */
    private function temporary(array &$temporary): string
    {
        $path = tempnam(get_temp_dir(), 'rm-export-');
        if ($path === false) {
            throw new RuntimeException('No temporary file is available for the export.');
        }
        $temporary[] = $path;
        return $path;
    }
}
