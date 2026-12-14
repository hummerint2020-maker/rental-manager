<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Api;

use RentalManager\Kernel\Errors\DomainRuleException;

/** Records a contract's opening balance inside the caller's unit of work, after its charges exist (PLAN T4.4). */
interface OpeningBalances
{
    /**
     * Arrears become opening_balance charges; a held deposit is allocated to the contract's deposit charge; credit
     * stays unallocated. No receipt is issued and no receipt number is used.
     *
     * @throws DomainRuleException opening_deposit_without_charge, or allocation_exceeds_charge when the held amount
     *     is more than the deposit charge
     */
    public function record(ContractChargeLinks $links, ContractOpening $opening): void;
}
