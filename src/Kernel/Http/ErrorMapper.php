<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Http;

use RentalManager\Kernel\Errors\ApplicationError;
use RentalManager\Kernel\Errors\Conflict;
use RentalManager\Kernel\Errors\DomainRuleException;
use RentalManager\Kernel\Errors\NotFound;
use RentalManager\Kernel\Errors\PermissionDenied;
use RentalManager\Kernel\Errors\RateLimited;
use RentalManager\Kernel\Errors\Unauthenticated;
use RentalManager\Kernel\Errors\ValidationFailed;
use Throwable;

/** Maps exceptions to {"error": {code, message, details, request_id}} with a localized message. */
final class ErrorMapper
{
    /** @return array{int, array<string, mixed>, array<string, string>} status, body, extra headers */
    public function map(Throwable $error, string $requestId): array
    {
        $headers = [];
        if ($error instanceof ApplicationError) {
            $status = self::status($error);
            $code = $error->errorCode();
            $details = $error->details();
            if ($error instanceof RateLimited) {
                $headers['Retry-After'] = (string) $error->retryAfter;
            }
        } else {
            $status = 500;
            $code = 'internal_error';
            $details = [];
            // Server-side log only; clients never see internal messages or traces.
            $line = sprintf('[rental-manager] request_id=%s %s: %s', $requestId, $error::class, $error->getMessage());
            error_log($line);
        }
        return [$status, self::envelope($code, $this->message($code, $status), $details, $requestId), $headers];
    }

    /**
     * @param array<string, mixed> $details
     * @return array<string, mixed>
     */
    public static function envelope(string $code, string $message, array $details, string $requestId): array
    {
        return ['error' => [
            'code' => $code, 'message' => $message, 'details' => (object) $details, 'request_id' => $requestId,
        ]];
    }

    public function message(string $code, int $status): string
    {
        return match ($code) {
            'validation_failed' => __('Some fields are missing or invalid.', 'rental-manager'),
            'account_id_not_allowed' => __('The account is chosen by the app, not by request data.', 'rental-manager'),
            'idempotency_key_required' => __('This request needs an Idempotency-Key header.', 'rental-manager'),
            'idempotency_key_reused' => __('This request key was already used with different data.', 'rental-manager'),
            'idempotency_in_progress' => __(
                'The same request is still being processed. Please wait.',
                'rental-manager'
            ),
            'invitation_invalid' => __('This invitation link is invalid or has expired.', 'rental-manager'),
            'invitation_not_pending' => __('This invitation is no longer pending.', 'rental-manager'),
            'sign_in_required' => __(
                'You already have an account. Sign in first, then open the invitation link again.',
                'rental-manager'
            ),
            'already_member' => __('You are already a member of this account.', 'rental-manager'),
            'invalid_credentials' => __('The mobile number, email or password is incorrect.', 'rental-manager'),
            'invalid_code' => __('The code is wrong or has expired. Ask for a new one.', 'rental-manager'),
            'sms_unavailable' => __(
                'Codes by text message are not available yet. Use your email or your password.',
                'rental-manager'
            ),
            'last_owner' => __('An account needs at least one owner.', 'rental-manager'),
            'own_role' => __('You cannot change your own role.', 'rental-manager'),
            'own_membership' => __('You cannot remove yourself from the account.', 'rental-manager'),
            'role_change_not_allowed' => __('A renter\'s role cannot be changed here.', 'rental-manager'),
            'limit_reached' => __('Your plan\'s limit for this item has been reached.', 'rental-manager'),
            'unit_has_active_contract' => __('A unit with an active contract cannot be archived.', 'rental-manager'),
            'renter_has_active_contract' => __(
                'A renter with an active contract cannot be archived.',
                'rental-manager'
            ),
            'renter_archived' => __('Restore this renter before inviting them.', 'rental-manager'),
            'renter_already_linked' => __('This renter already has portal access.', 'rental-manager'),
            'unsupported_file' => __('Upload a JPG, PNG or WebP image, or a PDF file.', 'rental-manager'),
            'file_too_large' => __(
                'The file is too large. Images can be up to 10 MB and PDFs up to 20 MB.',
                'rental-manager'
            ),
            'image_too_large' => __(
                'The image is too large. Use one up to 6000 pixels on each side.',
                'rental-manager'
            ),
            'document_type_mismatch' => __(
                'This file type is not allowed for this kind of document.',
                'rental-manager'
            ),
            'document_already_attached' => __('This document is already attached elsewhere.', 'rental-manager'),
            'charge_already_exists' => __('This period already has a charge.', 'rental-manager'),
            'charge_type_not_addable' => __(
                'Rent, deposits and late fees come from the contract and cannot be added by hand.',
                'rental-manager'
            ),
            'invalid_charge_type' => __('Choose a valid charge type.', 'rental-manager'),
            'deposit_not_waivable' => __('A deposit cannot be waived.', 'rental-manager'),
            'charge_not_open' => __('Only an open charge with an amount left can be changed.', 'rental-manager'),
            'waive_reason_required' => __('Write a reason for the waiver.', 'rental-manager'),
            'charge_has_payments' => __('This charge has payments, so it cannot be cancelled.', 'rental-manager'),
            'charge_paid_beyond_period' => __(
                'More was paid on this charge than the new period allows.',
                'rental-manager'
            ),
            'allocation_exceeds_charge' => __('The payment is more than what is left on the charge.', 'rental-manager'),
            'charge_closed' => __('This charge is closed and cannot take payments.', 'rental-manager'),
            'allocation_other_renter' => __('A payment can only pay its own renter\'s charges.', 'rental-manager'),
            'allocation_exceeds_transaction' => __('The split is more than the payment.', 'rental-manager'),
            'duplicate_allocation' => __('Each charge can appear only once in a split.', 'rental-manager'),
            'insufficient_credit' => __('The renter does not have this much credit.', 'rental-manager'),
            'password_incorrect' => __('The password is incorrect.', 'rental-manager'),
            'transaction_already_reversed' => __('This payment is already reversed.', 'rental-manager'),
            'reversal_waived_charge' => __(
                'A charge this payment went to was waived since. It cannot be reversed.',
                'rental-manager'
            ),
            'reversal_credit_refunded' => __(
                'Part of this payment was already refunded to the renter as credit.',
                'rental-manager'
            ),
            'submission_not_editable' => __(
                'Only a payment report waiting for a clarification can be changed.',
                'rental-manager'
            ),
            'submission_not_withdrawable' => __(
                'This payment report was already decided, so it cannot be withdrawn.',
                'rental-manager'
            ),
            'settlement_exists' => __(
                'This contract already has a deposit settlement.',
                'rental-manager'
            ),
            'settlement_not_draft' => __(
                'A finalized deposit settlement cannot change.',
                'rental-manager'
            ),
            'settlement_not_finalized' => __(
                'Only a finalized deposit settlement can be reversed.',
                'rental-manager'
            ),
            'contract_not_settleable' => __(
                'Only an active, ended or terminated contract has a deposit to settle.',
                'rental-manager'
            ),
            'deposit_transferred' => __(
                'This deposit moved to the renewal contract.',
                'rental-manager'
            ),
            'deposit_settled' => __(
                'This payment went to a deposit that was settled. Reverse the settlement first.',
                'rental-manager'
            ),
            'expense_charge_paid' => __(
                'The renter already paid or was let off the charge for this expense. Archive the expense instead.',
                'rental-manager'
            ),
            'maintenance_wrong_status' => __(
                'This maintenance request is not in a state that allows this step.',
                'rental-manager'
            ),
            'submission_not_pending' => __(
                'This payment report was already decided or is waiting for the renter.',
                'rental-manager'
            ),
            'contract_not_draft' => __('Only a draft contract can be changed this way.', 'rental-manager'),
            'contract_not_active' => __('Only an active contract can be changed this way.', 'rental-manager'),
            'contract_not_finished' => __('A contract can be closed after its end date.', 'rental-manager'),
            'contract_not_renewable' => __('Only an active or ended contract can be renewed.', 'rental-manager'),
            'contract_already_renewed' => __('This contract already has a renewal.', 'rental-manager'),
            'contract_overlap' => __('Another contract holds this unit for some of these dates.', 'rental-manager'),
            'contract_unit_unavailable' => __(
                'The unit is archived. Restore it before activating the contract.',
                'rental-manager'
            ),
            'contract_renter_unavailable' => __(
                'The renter is archived. Restore them before activating the contract.',
                'rental-manager'
            ),
            'invalid_termination_date' => __(
                'The termination day must fall between the start and end dates.',
                'rental-manager'
            ),
            'invalid_effective_date' => __(
                'The effective date must fall between the start and end dates.',
                'rental-manager'
            ),
            'amendment_paid_period' => __(
                'A period from the effective date is already paid. Reverse the payment first.',
                'rental-manager'
            ),
            'renewal_unit_fixed' => __('A renewal stays on the unit it renews.', 'rental-manager'),
            'deposit_already_transferred' => __('This deposit already moved to another contract.', 'rental-manager'),
            'opening_deposit_without_charge' => __(
                'The contract has no deposit charge to hold this amount.',
                'rental-manager'
            ),
            'account_required' => __('Choose an account to continue.', 'rental-manager'),
            'account_read_only' => __(
                'This account is read-only. You can view data but not change it.',
                'rental-manager'
            ),
            'account_blocked' => __(
                'This account is suspended. Please contact support.',
                'rental-manager'
            ),
            'support_read_only' => __(
                'Support access is read-only here, so this is not available.',
                'rental-manager'
            ),
            'support_grant_closed' => __('This support request is no longer open.', 'rental-manager'),
            'export_in_progress' => __('An export is already being prepared. Wait for it to finish.', 'rental-manager'),
            'schema_unavailable' => __(
                'Rental Manager is being updated. Please try again in a minute.',
                'rental-manager'
            ),
            default => match ($status) {
                400 => __('Some fields are missing or invalid.', 'rental-manager'),
                401 => __('Please sign in to continue.', 'rental-manager'),
                403 => __('You do not have permission to do this.', 'rental-manager'),
                404 => __('The requested item was not found.', 'rental-manager'),
                409 => __('This action conflicts with the current state. Refresh and try again.', 'rental-manager'),
                422 => __('This action is not allowed by the account rules.', 'rental-manager'),
                429 => __('Too many requests. Please wait and try again.', 'rental-manager'),
                default => __(
                    'Something went wrong. Please try again, and share the request id with support if it continues.',
                    'rental-manager'
                ),
            },
        };
    }

    private static function status(ApplicationError $error): int
    {
        return match (true) {
            $error instanceof ValidationFailed => 400,
            $error instanceof Unauthenticated => 401,
            $error instanceof PermissionDenied => 403,
            $error instanceof NotFound => 404,
            $error instanceof Conflict => 409,
            $error instanceof DomainRuleException => 422,
            $error instanceof RateLimited => 429,
            default => 500,
        };
    }
}
