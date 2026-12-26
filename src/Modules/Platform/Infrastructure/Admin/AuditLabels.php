<?php

declare(strict_types=1);

namespace RentalManager\Modules\Platform\Infrastructure\Admin;

/** Audit actions and actors in words, for the System Admin's account page. An unknown one keeps its code. */
final class AuditLabels
{
    public static function action(string $action): string
    {
        return match ($action) {
            'account.created' => __('Account created', 'rental-manager'),
            'account.suspended' => __('Account suspended', 'rental-manager'),
            'account.reactivated' => __('Account reactivated', 'rental-manager'),
            'subscription.started' => __('Subscription started', 'rental-manager'),
            'subscription.extended' => __('Subscription extended', 'rental-manager'),
            'subscription.plan_changed' => __('Plan changed', 'rental-manager'),
            'override.granted' => __('Exception granted', 'rental-manager'),
            'override.revoked' => __('Exception revoked', 'rental-manager'),
            'support.requested' => __('Support access requested', 'rental-manager'),
            'support.approved' => __('Support access approved', 'rental-manager'),
            'support.rejected' => __('Support access rejected', 'rental-manager'),
            'support.revoked' => __('Support access ended', 'rental-manager'),
            'settings.updated' => __('Account settings changed', 'rental-manager'),
            'membership.created' => __('Member joined', 'rental-manager'),
            'membership.role_changed' => __('Member role changed', 'rental-manager'),
            'membership.removed' => __('Member removed', 'rental-manager'),
            'membership.reactivated' => __('Member returned', 'rental-manager'),
            'invitation.created' => __('Invitation created', 'rental-manager'),
            'invitation.accepted' => __('Invitation accepted', 'rental-manager'),
            'invitation.revoked' => __('Invitation revoked', 'rental-manager'),
            'unit.created' => __('Unit added', 'rental-manager'),
            'unit.updated' => __('Unit changed', 'rental-manager'),
            'unit.archived' => __('Unit archived', 'rental-manager'),
            'unit.restored' => __('Unit restored', 'rental-manager'),
            'renter.created' => __('Renter added', 'rental-manager'),
            'renter.updated' => __('Renter changed', 'rental-manager'),
            'renter.archived' => __('Renter archived', 'rental-manager'),
            'renter.restored' => __('Renter restored', 'rental-manager'),
            'renter.id_revealed' => __('Id number shown', 'rental-manager'),
            'contract.created' => __('Contract drafted', 'rental-manager'),
            'contract.updated' => __('Contract changed', 'rental-manager'),
            'contract.activated' => __('Contract activated', 'rental-manager'),
            'contract.amended' => __('Rent changed', 'rental-manager'),
            'contract.terminated' => __('Contract ended early', 'rental-manager'),
            'contract.closed' => __('Contract closed', 'rental-manager'),
            'contract.discarded' => __('Draft contract dropped', 'rental-manager'),
            'contract.renewal_created' => __('Renewal drafted', 'rental-manager'),
            'contract.opening_balance_set' => __('Earlier amounts entered', 'rental-manager'),
            'opening_balance.recorded' => __('Earlier amounts recorded', 'rental-manager'),
            'charge.added' => __('Charge added', 'rental-manager'),
            'charge.waived' => __('Charge waived', 'rental-manager'),
            'charge.cancelled' => __('Charge cancelled', 'rental-manager'),
            'charge.shortened' => __('Charge shortened', 'rental-manager'),
            'charge.late_fee_added' => __('Late fee added', 'rental-manager'),
            'charges.generated' => __('Charges created', 'rental-manager'),
            'charges.amended' => __('Charges changed', 'rental-manager'),
            'charges.cancelled' => __('Charges cancelled', 'rental-manager'),
            'payment.recorded' => __('Payment recorded', 'rental-manager'),
            'payment.reversed' => __('Payment reversed', 'rental-manager'),
            'receipt.issued' => __('Receipt issued', 'rental-manager'),
            'credit.allocated' => __('Credit used', 'rental-manager'),
            'credit.refunded' => __('Credit refunded', 'rental-manager'),
            'submission.submitted' => __('Payment reported', 'rental-manager'),
            'submission.approved' => __('Payment report approved', 'rental-manager'),
            'submission.rejected' => __('Payment report rejected', 'rental-manager'),
            'submission.clarification_requested' => __('Question about a payment', 'rental-manager'),
            'submission.withdrawn' => __('Payment report withdrawn', 'rental-manager'),
            'deposit.transferred' => __('Deposit moved to a renewal', 'rental-manager'),
            'deposit_settlement.opened' => __('Deposit settlement started', 'rental-manager'),
            'deposit_settlement.edited' => __('Deposit settlement changed', 'rental-manager'),
            'deposit_settlement.finalized' => __('Deposit settled', 'rental-manager'),
            'deposit_settlement.reversed' => __('Deposit settlement reversed', 'rental-manager'),
            'expense.created' => __('Expense recorded', 'rental-manager'),
            'expense.updated' => __('Expense changed', 'rental-manager'),
            'expense.archived' => __('Expense archived', 'rental-manager'),
            'expense.restored' => __('Expense restored', 'rental-manager'),
            'expense.deleted' => __('Expense deleted', 'rental-manager'),
            'maintenance.created' => __('Maintenance requested', 'rental-manager'),
            'maintenance.assigned' => __('Maintenance assigned', 'rental-manager'),
            'document.uploaded' => __('File uploaded', 'rental-manager'),
            'document.attached' => __('File attached', 'rental-manager'),
            'document.downloaded' => __('File opened', 'rental-manager'),
            'document.generated' => __('File prepared', 'rental-manager'),
            'document.discarded' => __('File dropped', 'rental-manager'),
            'document.purged' => __('File deleted', 'rental-manager'),
            'export.requested' => __('Data export requested', 'rental-manager'),
            'export.downloaded' => __('Data export downloaded', 'rental-manager'),
            default => $action,
        };
    }

    public static function actor(string $type): string
    {
        return match ($type) {
            'system' => __('System', 'rental-manager'),
            'system_admin' => __('System admin', 'rental-manager'),
            'support' => __('Support', 'rental-manager'),
            'user' => __('User', 'rental-manager'),
            default => $type,
        };
    }
}
