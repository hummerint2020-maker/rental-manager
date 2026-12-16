<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Application;

use DateTimeZone;
use RentalManager\Kernel\Audit\AuditLog;
use RentalManager\Kernel\Clock\Clock;
use RentalManager\Kernel\Db\UnitOfWork;
use RentalManager\Kernel\Errors\NotFound;
use RentalManager\Kernel\Errors\ValidationFailed;
use RentalManager\Kernel\Money\Money;
use RentalManager\Kernel\Outbox\EventRecorder;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Kernel\Time\LocalDate;
use RentalManager\Modules\Billing\Domain\Charge;
use RentalManager\Modules\Billing\Domain\ChargeStatus;
use RentalManager\Modules\Billing\Domain\Party;
use RentalManager\Modules\Billing\Domain\PaymentMethod;
use RentalManager\Modules\Billing\Domain\Submission;
use RentalManager\Modules\Billing\Domain\SubmissionStatus;
use RentalManager\Modules\Documents\Api\DocumentLinker;
use RentalManager\Modules\Settings\Api\AccountRules;

/**
 * A renter tells staff they paid (PLAN T6.1, DOMAIN §9): a claim with proof, not money. The renter names the
 * charges they meant to pay (only their own, open ones; anyone else's answers 404) and attaches proof files they
 * uploaded themselves, required unless they paid in cash. They may correct the claim only after staff ask for a
 * clarification, and withdraw it until staff decide. Every action appends an event. Returns the public id.
 */
final class PaymentSubmissions
{
    public const OWNER_TYPE = 'payment_submission';
    public const PROOF_TYPE = 'payment_proof';
    public const MAX_CHARGES = 50;
    public const MAX_DOCUMENTS = 5;
    public const REFERENCE_MAX = Submission::REFERENCE_MAX;
    public const NOTE_MAX = Submission::NOTE_MAX;

    public function __construct(
        private readonly UnitOfWork $work,
        private readonly SubmissionStore $submissions,
        private readonly ChargeStore $charges,
        private readonly Parties $parties,
        private readonly DocumentLinker $documents,
        private readonly AuditLog $audit,
        private readonly EventRecorder $events,
        private readonly AccountContext $context,
        private readonly AccountRules $rules,
        private readonly Clock $clock
    ) {
    }

    /** @return list<string> */
    public static function methods(): array
    {
        return PaymentMethod::values();
    }

    /**
     * @param list<string> $chargeIds
     * @param list<string> $documentIds
     */
    public function submit(
        Money $amount,
        LocalDate $paidOn,
        string $method,
        ?string $reference,
        ?string $note,
        array $chargeIds,
        array $documentIds
    ): string {
        return $this->work->run(function () use (
            $amount,
            $paidOn,
            $method,
            $reference,
            $note,
            $chargeIds,
            $documentIds
        ): string {
            $renter = $this->renter();
            $charges = $this->intended($renter, $chargeIds);
            $how = PaymentMethod::from($method);
            $errors = $this->claimErrors($amount, $paidOn);
            if ($how !== PaymentMethod::Cash && $documentIds === []) {
                $errors['document_ids'] = 'required';
            }
            self::fail($errors);
            $now = $this->clock->now();
            $submission = $this->submissions->add(
                $renter->id,
                $amount,
                $paidOn,
                $how,
                $reference,
                $note,
                $this->context->userId,
                $now
            );
            $chargeIds = array_map(static fn (Charge $c): int => $c->id, $charges);
            $this->submissions->setItems($submission->id, $chargeIds, $now);
            $documents = $this->attach($submission, $documentIds);
            $snapshot = $submission->snapshot() + [
                'status' => SubmissionStatus::Pending->value,
                'charge_ids' => array_map(static fn (Charge $c): string => $c->publicId, $charges),
                'document_ids' => $documents,
            ];
            $this->submissions->addEvent(
                $submission->id,
                $this->context->userId,
                $this->context->role,
                'submitted',
                null,
                null,
                $snapshot,
                $now
            );
            $this->audit->record('submission.submitted', 'payment_submission', $submission->id, [], $snapshot);
            $this->events->record('submission.created', [
                'submission_id' => $submission->publicId,
                'renter_id' => $renter->publicId,
                'amount' => $amount->amount,
                'currency' => $amount->currency,
            ]);
            return $submission->publicId;
        });
    }

    /**
     * Replaces the claim after staff asked for a clarification and sends it back to them. A null `chargeIds`
     * keeps the charges named before; `documentIds` adds proof to what is already attached.
     *
     * @param list<string>|null $chargeIds
     * @param list<string> $documentIds
     */
    public function resubmit(
        string $publicId,
        Money $amount,
        LocalDate $paidOn,
        string $method,
        ?string $reference,
        ?string $note,
        ?array $chargeIds,
        array $documentIds
    ): string {
        return $this->work->run(function () use (
            $publicId,
            $amount,
            $paidOn,
            $method,
            $reference,
            $note,
            $chargeIds,
            $documentIds
        ): string {
            $renter = $this->renter();
            $submission = $this->own($renter, $publicId);
            $submission->assertEditable();
            $charges = $chargeIds === null ? null : $this->intended($renter, $chargeIds);
            $how = PaymentMethod::from($method);
            $errors = $this->claimErrors($amount, $paidOn);
            $proofs = count($this->documents->attachedTo(self::OWNER_TYPE, $submission->id));
            if ($how !== PaymentMethod::Cash && $proofs === 0 && $documentIds === []) {
                $errors['document_ids'] = 'required';
            } elseif ($proofs + count($documentIds) > self::MAX_DOCUMENTS) {
                $errors['document_ids'] = 'too_large';
            }
            self::fail($errors);
            $now = $this->clock->now();
            $changes = $submission->resubmit($amount, $paidOn, $how, $reference, $note, $now);
            $this->submissions->save($submission);
            $snapshot = [];
            foreach ($changes as $field => [, $after]) {
                $snapshot[$field] = $after;
            }
            if ($charges !== null) {
                $before = $this->submissions->items([$submission->id])[$submission->id] ?? [];
                $after = array_map(static fn (Charge $c): int => $c->id, $charges);
                sort($after);
                if ($before !== $after) {
                    $this->submissions->setItems($submission->id, $after, $now);
                    $snapshot['charge_ids'] = array_map(static fn (Charge $c): string => $c->publicId, $charges);
                }
            }
            $added = $this->attach($submission, $documentIds);
            if ($added !== []) {
                $snapshot['added_document_ids'] = $added;
            }
            $this->submissions->addEvent(
                $submission->id,
                $this->context->userId,
                $this->context->role,
                'resubmitted',
                null,
                null,
                $snapshot,
                $now
            );
            $this->audit->record(
                'submission.resubmitted',
                'payment_submission',
                $submission->id,
                array_map(static fn (array $change): mixed => $change[0], $changes),
                $snapshot
            );
            $this->events->record('submission.resubmitted', [
                'submission_id' => $submission->publicId,
                'renter_id' => $renter->publicId,
            ]);
            return $submission->publicId;
        });
    }

    public function withdraw(string $publicId, ?string $note): string
    {
        return $this->work->run(function () use ($publicId, $note): string {
            $renter = $this->renter();
            $submission = $this->own($renter, $publicId);
            $before = $submission->status()->value;
            $now = $this->clock->now();
            $submission->withdraw($now);
            $this->submissions->save($submission);
            $snapshot = ['status' => SubmissionStatus::Withdrawn->value];
            $this->submissions->addEvent(
                $submission->id,
                $this->context->userId,
                $this->context->role,
                'withdrawn',
                null,
                $note,
                $snapshot,
                $now
            );
            $this->audit->record('submission.withdrawn', 'payment_submission', $submission->id, [
                'status' => $before,
            ], $snapshot + ['note' => $note]);
            $this->events->record('submission.withdrawn', [
                'submission_id' => $submission->publicId,
                'renter_id' => $renter->publicId,
            ]);
            return $submission->publicId;
        });
    }

    /** The renter the signed-in portal user is; only renters submit (payments.submit). */
    private function renter(): Party
    {
        $renter = $this->context->role === 'renter' && $this->context->renterId !== null
            ? $this->parties->byId($this->context->renterId)
            : null;
        return $renter ?? throw new NotFound('not_found', 'Renter not found.');
    }

    private function own(Party $renter, string $publicId): Submission
    {
        $submission = $this->submissions->find($publicId, true);
        if ($submission === null || $submission->renterId !== $renter->id) {
            throw new NotFound('not_found', 'Submission not found.');
        }
        return $submission;
    }

    /**
     * The renter's own charges by public id, in the order given; anyone else's or an unknown one answers 404.
     * A charge that is no longer open can't be paid, so it is a field error.
     *
     * @param list<string> $publicIds
     * @return list<Charge>
     */
    private function intended(Party $renter, array $publicIds): array
    {
        $charges = [];
        $errors = [];
        foreach (array_values(array_unique($publicIds)) as $index => $publicId) {
            $charge = $this->charges->find($publicId);
            if ($charge === null || $charge->renterId !== $renter->id) {
                throw new NotFound('not_found', 'Charge not found.');
            }
            if ($charge->status() !== ChargeStatus::Open) {
                $errors['charge_ids.' . $index] = 'not_open';
                continue;
            }
            $charges[] = $charge;
        }
        self::fail($errors);
        return $charges;
    }

    /** @return array<string, string> */
    private function claimErrors(Money $amount, LocalDate $paidOn): array
    {
        $rules = $this->rules->current();
        $errors = [];
        if ($amount->currency !== $rules->currency) {
            $errors['amount'] = 'currency_mismatch';
        }
        if ($paidOn->compare($this->clock->today(new DateTimeZone($rules->timezone))) > 0) {
            $errors['paid_on'] = 'too_large';
        }
        return $errors;
    }

    /**
     * Attaches the renter's own pending proof uploads to the submission.
     *
     * @param list<string> $documentIds
     * @return list<string> the attached ids
     */
    private function attach(Submission $submission, array $documentIds): array
    {
        $attached = [];
        foreach (array_values(array_unique($documentIds)) as $documentId) {
            $attached[] = $this->documents->attach(
                $documentId,
                self::OWNER_TYPE,
                $submission->id,
                $submission->renterId,
                false,
                self::PROOF_TYPE,
                $this->context->userId ?? 0
            )->id;
        }
        return $attached;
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
