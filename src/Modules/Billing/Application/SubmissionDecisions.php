<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Application;

use DateTimeImmutable;
use DateTimeZone;
use RentalManager\Kernel\Audit\AuditLog;
use RentalManager\Kernel\Clock\Clock;
use RentalManager\Kernel\Db\UnitOfWork;
use RentalManager\Kernel\Errors\Conflict;
use RentalManager\Kernel\Errors\NotFound;
use RentalManager\Kernel\Errors\ValidationFailed;
use RentalManager\Kernel\Money\Money;
use RentalManager\Kernel\Outbox\EventRecorder;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Kernel\Time\LocalDate;
use RentalManager\Modules\Billing\Domain\Ledger\Allocation;
use RentalManager\Modules\Billing\Domain\Submission;
use RentalManager\Modules\Billing\Domain\SubmissionStatus;
use RentalManager\Modules\Settings\Api\AccountRules;

/**
 * Staff decide on a renter's payment submission (PLAN T6.2, DOMAIN §9). Approving is one unit of work: a
 * conditional update from `pending` (so of two approvals at once only one posts; the other gets 409
 * `submission_not_pending`), then the same payment core as a manual payment (PLAN T5.2) with the amount and date
 * staff confirm and their split, or the renter's oldest charges first, a receipt, audit and events. Rejecting and
 * asking for a clarification post no money. Each decision appends a submission event.
 */
final class SubmissionDecisions
{
    public const REJECT_REASONS = [
        'amount_mismatch',
        'not_received',
        'invalid_proof',
        'wrong_period',
        'duplicate',
        'other',
    ];
    public const NOTE_MAX = Submission::NOTE_MAX;

    public function __construct(
        private readonly UnitOfWork $work,
        private readonly SubmissionStore $submissions,
        private readonly PaymentPosting $posting,
        private readonly ChargeStore $charges,
        private readonly Parties $parties,
        private readonly AuditLog $audit,
        private readonly EventRecorder $events,
        private readonly AccountContext $context,
        private readonly AccountRules $rules,
        private readonly Clock $clock
    ) {
    }

    /**
     * @param Money|null $amount null to confirm what the renter claimed
     * @param LocalDate|null $receivedOn null to keep the day the renter said they paid
     * @param list<array{charge_id: string, amount: Money}>|null $split null for the oldest charges first
     */
    public function approve(string $publicId, ?Money $amount, ?LocalDate $receivedOn, ?array $split): string
    {
        return $this->work->run(function () use ($publicId, $amount, $receivedOn, $split): string {
            $submission = $this->pending($publicId);
            $amount ??= $submission->amount();
            $receivedOn ??= $submission->paidOn();
            $rules = $this->rules->current();
            $errors = [];
            if ($amount->currency !== $rules->currency) {
                $errors['amount'] = 'currency_mismatch';
            }
            if ($receivedOn->compare($this->clock->today(new DateTimeZone($rules->timezone))) > 0) {
                $errors['received_on'] = 'too_large';
            }
            $lines = [];
            foreach ($split ?? [] as $index => $line) {
                $charge = $this->charges->find($line['charge_id']);
                if ($charge === null) {
                    $errors['allocations.' . $index . '.charge_id'] = 'not_found';
                } elseif ($line['amount']->currency !== $rules->currency) {
                    $errors['allocations.' . $index . '.amount'] = 'currency_mismatch';
                } else {
                    $lines[] = ['charge' => $charge->id, 'amount' => $line['amount']];
                }
            }
            self::fail($errors);
            $now = $this->clock->now();
            $this->decide($submission, SubmissionStatus::Approved);
            $renter = $this->parties->byId($submission->renterId)
                ?? throw new NotFound('not_found', 'Renter not found.');
            [$payment, $allocations, $credit, $receipt] = $this->posting->post(
                $renter,
                $amount,
                $receivedOn,
                $submission->method(),
                $submission->reference(),
                $split === null ? null : $lines,
                null,
                $submission->id
            );
            $this->submissions->linkTransaction($submission->id, $payment->id);
            $paid = [];
            $chargeIds = array_map(static fn (Allocation $a): int => $a->chargeId, $allocations);
            foreach ($this->charges->byIds($chargeIds) as $charge) {
                $paid[$charge->id] = $charge->publicId;
            }
            $snapshot = [
                'status' => SubmissionStatus::Approved->value,
                'confirmed_amount' => $amount->amount,
                'currency' => $amount->currency,
                'received_on' => $receivedOn->value,
                'payment_id' => $payment->publicId,
                'receipt_number' => $receipt->number,
                'allocations' => array_map(static fn (Allocation $a): array => [
                    'charge_id' => $paid[$a->chargeId] ?? null,
                    'amount' => $a->amount->amount,
                ], $allocations),
                'credit' => $credit->amount,
            ];
            $this->record($submission, 'approved', null, null, $snapshot, $now);
            return $submission->publicId;
        });
    }

    public function reject(string $publicId, string $reasonCode, ?string $note): string
    {
        return $this->work->run(function () use ($publicId, $reasonCode, $note): string {
            $submission = $this->pending($publicId);
            if ($reasonCode === 'other' && $note === null) {
                self::fail(['note' => 'required']);
            }
            $this->decide($submission, SubmissionStatus::Rejected);
            $snapshot = ['status' => SubmissionStatus::Rejected->value];
            $this->record($submission, 'rejected', $reasonCode, $note, $snapshot, $this->clock->now());
            return $submission->publicId;
        });
    }

    /** Sends the submission back to the renter with what staff need to know; the renter then corrects it. */
    public function clarify(string $publicId, string $note): string
    {
        return $this->work->run(function () use ($publicId, $note): string {
            $submission = $this->pending($publicId);
            $this->decide($submission, SubmissionStatus::ClarificationRequested);
            $snapshot = ['status' => SubmissionStatus::ClarificationRequested->value];
            $this->record($submission, 'clarification_requested', null, $note, $snapshot, $this->clock->now());
            return $submission->publicId;
        });
    }

    private function pending(string $publicId): Submission
    {
        $submission = $this->submissions->find($publicId) ?? throw new NotFound('not_found', 'Submission not found.');
        if ($submission->status() !== SubmissionStatus::Pending) {
            throw self::notPending($submission->status());
        }
        return $submission;
    }

    private function decide(Submission $submission, SubmissionStatus $to): void
    {
        if (!$this->submissions->decide($submission->id, $to, $this->context->userId, $this->clock->now())) {
            throw self::notPending(null);
        }
    }

    /** @param array<string, mixed> $snapshot */
    private function record(
        Submission $submission,
        string $action,
        ?string $reasonCode,
        ?string $note,
        array $snapshot,
        DateTimeImmutable $now
    ): void {
        $this->submissions->addEvent(
            $submission->id,
            $this->context->userId,
            $this->context->role,
            $action,
            $reasonCode,
            $note,
            $snapshot,
            $now
        );
        $this->audit->record(
            'submission.' . $action,
            'payment_submission',
            $submission->id,
            ['status' => SubmissionStatus::Pending->value],
            $snapshot + array_filter(['reason_code' => $reasonCode, 'note' => $note], static fn ($v) => $v !== null)
        );
        $this->events->record('submission.' . $action, array_filter([
            'submission_id' => $submission->publicId,
            'renter_id' => $this->parties->byId($submission->renterId)?->publicId,
            'renter_ref' => $submission->renterId,
            'reason_code' => $reasonCode,
            'payment_id' => $snapshot['payment_id'] ?? null,
        ], static fn ($v) => $v !== null));
    }

    /** @param SubmissionStatus|null $status null when another request decided it a moment ago */
    private static function notPending(?SubmissionStatus $status): Conflict
    {
        return new Conflict(
            'submission_not_pending',
            'Only a pending submission can be decided.',
            $status === null ? [] : ['status' => $status->value]
        );
    }

    /** @param array<string, string> $errors */
    private static function fail(array $errors): void
    {
        if ($errors !== []) {
            ksort($errors);
            throw ValidationFailed::fields($errors);
        }
    }
}
