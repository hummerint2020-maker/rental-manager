<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Application;

use DateTimeImmutable;
use RentalManager\Kernel\Money\Money;
use RentalManager\Kernel\Time\LocalDate;
use RentalManager\Modules\Billing\Domain\PaymentMethod;
use RentalManager\Modules\Billing\Domain\Submission;
use RentalManager\Modules\Billing\Domain\SubmissionEvent;
use RentalManager\Modules\Billing\Domain\SubmissionStatus;

/** Payment submissions of the current account, their intended charges and history. Writes join the caller's unit of work. */
interface SubmissionStore
{
    public function add(
        int $renterId,
        Money $amount,
        LocalDate $paidOn,
        PaymentMethod $method,
        ?string $reference,
        ?string $note,
        ?int $createdBy,
        DateTimeImmutable $now
    ): Submission;

    public function find(string $publicId, bool $forUpdate = false): ?Submission;

    /** Writes the status and the claim's fields. */
    public function save(Submission $submission): void;

    /**
     * Staff's decision as one conditional update from `pending` (DOMAIN §9). False when the submission was no
     * longer pending, for instance because another approval got there first; the row is then left alone.
     */
    public function decide(int $submissionId, SubmissionStatus $to, ?int $decidedBy, DateTimeImmutable $now): bool;

    /** Records the payment an approval posted. */
    public function linkTransaction(int $submissionId, int $transactionId): void;

    /**
     * Replaces the charges the submission says it pays.
     *
     * @param list<int> $chargeIds
     */
    public function setItems(int $submissionId, array $chargeIds, DateTimeImmutable $now): void;

    /**
     * Intended charge ids by submission id, each list ascending.
     *
     * @param list<int> $submissionIds
     * @return array<int, list<int>>
     */
    public function items(array $submissionIds): array;

    /** @param array<string, mixed> $snapshot */
    public function addEvent(
        int $submissionId,
        ?int $actorId,
        string $actorRole,
        string $action,
        ?string $reasonCode,
        ?string $note,
        array $snapshot,
        DateTimeImmutable $now
    ): void;

    /** @return list<SubmissionEvent> oldest first */
    public function events(int $submissionId): array;

    /**
     * A page of submissions, newest first, with the total count.
     *
     * @param list<SubmissionStatus> $statuses empty for all
     * @return array{list<Submission>, int}
     */
    public function search(?int $renterId, array $statuses, int $offset, int $limit): array;

    /**
     * Submissions of one renter in the given states, oldest paid first.
     *
     * @param list<SubmissionStatus> $statuses
     * @return list<Submission>
     */
    public function ofRenter(int $renterId, array $statuses): array;

    /**
     * Whether a payment with this reference, amount and method was already approved, or another open submission
     * claims it (DOMAIN §9 duplicate warning; never a block).
     */
    public function looksDuplicate(Submission $submission): bool;
}
