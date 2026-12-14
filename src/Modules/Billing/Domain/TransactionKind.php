<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Domain;

/** What a transaction is (DOMAIN §10). Only opening payments get no receipt; every incoming payment gets one. */
enum TransactionKind: string
{
    case Payment = 'payment';
    case Refund = 'refund';
    case Reversal = 'reversal';
    case DepositApplication = 'deposit_application';
    case OpeningDeposit = 'opening_deposit';
    case OpeningCredit = 'opening_credit';
}
