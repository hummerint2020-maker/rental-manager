<?php

declare(strict_types=1);

namespace RentalManager\Modules\Documents\Domain;

/** Document types (DOMAIN §15). `receipt_pdf` is made by the system (T5.3) and is never uploaded. */
enum DocumentType: string
{
    case Contract = 'contract';
    case RenterId = 'renter_id';
    case UnitImage = 'unit_image';
    case PaymentProof = 'payment_proof';
    case ReceiptPdf = 'receipt_pdf';
    case MaintenancePhoto = 'maintenance_photo';
    case ExpenseInvoice = 'expense_invoice';
    case AccountLogo = 'account_logo';
    case Other = 'other';

    /** @return list<string> */
    public static function uploadable(): array
    {
        $values = [];
        foreach (self::cases() as $type) {
            if ($type !== self::ReceiptPdf) {
                $values[] = $type->value;
            }
        }
        return $values;
    }

    public function sensitive(): bool
    {
        return $this === self::RenterId || $this === self::PaymentProof;
    }

    public function accepts(FileFormat $format): bool
    {
        return match ($this) {
            self::UnitImage, self::MaintenancePhoto, self::AccountLogo => $format->isImage(),
            self::ReceiptPdf => $format === FileFormat::Pdf,
            default => true,
        };
    }
}
