<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Application;

use DateTimeImmutable;
use RentalManager\Kernel\Errors\NotFound;
use RentalManager\Kernel\Money\Money;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Modules\Billing\Domain\Charge;
use RentalManager\Modules\Billing\Domain\Party;
use RentalManager\Modules\Billing\Domain\Submission;
use RentalManager\Modules\Billing\Domain\SubmissionEvent;
use RentalManager\Modules\Billing\Domain\SubmissionStatus;
use RentalManager\Modules\Documents\Api\DocumentLinker;

/**
 * What the API shows of payment submissions (PLAN T6.1). Staff see every submission of the account; a renter sees
 * only their own, and anyone else's answers 404. An approved submission names the payment it became, with its
 * receipt (PLAN T6.2). `duplicate` warns that the same reference, amount and method was
 * already approved or is claimed by another open submission (DOMAIN §9); it never blocks anything.
 */
final class SubmissionReads
{
    public function __construct(
        private readonly SubmissionStore $submissions,
        private readonly ChargeStore $charges,
        private readonly Parties $parties,
        private readonly DocumentLinker $documents,
        private readonly StaffNames $names,
        private readonly TransactionStore $transactions,
        private readonly ReceiptStore $receipts,
        private readonly AccountContext $context
    ) {
    }

    /** @return list<string> */
    public static function statuses(): array
    {
        return SubmissionStatus::values();
    }

    /** @return array{list<array<string, mixed>>, int} */
    public function search(?string $renterId, ?string $status, int $offset, int $limit): array
    {
        $renter = $this->scopedRenter();
        if ($renterId !== null) {
            $party = $this->parties->find($renterId);
            if ($party === null || ($renter !== null && $renter !== $party->id)) {
                return [[], 0];
            }
            $renter = $party->id;
        }
        $statuses = $status === null ? [] : [SubmissionStatus::from($status)];
        [$submissions, $total] = $this->submissions->search($renter, $statuses, $offset, $limit);
        $items = $this->submissions->items(array_map(static fn (Submission $s): int => $s->id, $submissions));
        $charges = $this->chargesById(array_merge([], ...array_values($items)));
        $parties = [];
        $views = [];
        foreach ($submissions as $submission) {
            $parties[$submission->renterId] ??= $this->parties->byId($submission->renterId);
            $views[] = $this->view(
                $submission,
                $parties[$submission->renterId],
                array_map(static fn (int $id): ?Charge => $charges[$id] ?? null, $items[$submission->id] ?? [])
            );
        }
        return [$views, $total];
    }

    /** @return array<string, mixed> one submission with its proof and history */
    public function submission(string $publicId): array
    {
        $submission = $this->submissions->find($publicId);
        $scoped = $this->scopedRenter();
        if ($submission === null || ($scoped !== null && $scoped !== $submission->renterId)) {
            throw new NotFound('not_found', 'Submission not found.');
        }
        $party = $this->parties->byId($submission->renterId);
        $items = $this->submissions->items([$submission->id])[$submission->id] ?? [];
        $charges = $this->chargesById($items);
        $lines = array_map(static fn (int $id): ?Charge => $charges[$id] ?? null, $items);
        $view = $this->view($submission, $party, $lines);
        $view['documents'] = [];
        foreach ($this->documents->attachedTo(PaymentSubmissions::OWNER_TYPE, $submission->id) as $document) {
            $view['documents'][] = ['id' => $document->id, 'type' => $document->type];
        }
        $view['events'] = array_map(
            fn (SubmissionEvent $event): array => $this->event($event, $party),
            $this->submissions->events($submission->id)
        );
        return $view;
    }

    /**
     * The renter's submissions staff have not decided yet, for the statement (PLAN T5.8): shown apart from the
     * balance because they are not money yet.
     *
     * @return list<array<string, mixed>>
     */
    public function unverified(int $renterId, string $currency): array
    {
        $open = [SubmissionStatus::Pending, SubmissionStatus::ClarificationRequested];
        $lines = [];
        foreach ($this->submissions->ofRenter($renterId, $open) as $submission) {
            if ($submission->amount()->currency !== $currency) {
                continue;
            }
            $lines[] = [
                'id' => $submission->publicId,
                'status' => $submission->status()->value,
                'paid_on' => $submission->paidOn()->value,
                'amount' => self::money($submission->amount()),
                'method' => $submission->method()->value,
                'reference' => $submission->reference(),
            ];
        }
        return $lines;
    }

    /**
     * @param list<Charge|null> $charges
     * @return array<string, mixed>
     */
    private function view(Submission $submission, ?Party $party, array $charges): array
    {
        $lines = [];
        foreach ($charges as $charge) {
            if ($charge === null) {
                continue;
            }
            $lines[] = [
                'id' => $charge->publicId,
                'type' => $charge->type->value,
                'status' => $charge->status()->value,
                'period_start' => $charge->periodStart?->value,
                'period_end' => $charge->periodEnd()?->value,
                'due_date' => $charge->dueDate->value,
                'description' => $charge->description,
                'amount' => self::money($charge->amount()),
                'remaining' => self::money($charge->remaining()),
            ];
        }
        return [
            'id' => $submission->publicId,
            'status' => $submission->status()->value,
            'renter' => $party === null ? null : ['id' => $party->publicId, 'name' => $party->name],
            'amount' => self::money($submission->amount()),
            'paid_on' => $submission->paidOn()->value,
            'method' => $submission->method()->value,
            'reference' => $submission->reference(),
            'note' => $submission->note(),
            'duplicate' => $this->submissions->looksDuplicate($submission),
            'charges' => $lines,
            'payment' => $this->payment($submission),
            'decided_at' => $submission->decidedAt === null ? null : self::time($submission->decidedAt),
            'created_at' => self::time($submission->createdAt),
            'updated_at' => self::time($submission->updatedAt()),
        ];
    }

    /** @return array<string, mixed>|null the payment an approval posted, with its receipt */
    private function payment(Submission $submission): ?array
    {
        $payment = $submission->transactionId === null ? null : $this->transactions->byId($submission->transactionId);
        if ($payment === null) {
            return null;
        }
        $receipt = $this->receipts->byTransaction($payment->id);
        return [
            'id' => $payment->publicId,
            'status' => $payment->status()->value,
            'amount' => self::money($payment->amount),
            'received_on' => $payment->receivedOn->value,
            'receipt' => $receipt === null ? null : ['id' => $receipt->publicId, 'number' => $receipt->number],
        ];
    }

    /** @return array<string, mixed> */
    private function event(SubmissionEvent $event, ?Party $party): array
    {
        $name = $event->actorRole === 'renter'
            ? $party?->name
            : ($event->actorId === null ? null : $this->names->name($event->actorId));
        return [
            'action' => $event->action,
            'actor' => ['role' => $event->actorRole, 'name' => $name],
            'reason_code' => $event->reasonCode,
            'note' => $event->note,
            'changes' => (object) $event->snapshot,
            'at' => self::time($event->createdAt),
        ];
    }

    /**
     * @param list<int> $ids
     * @return array<int, Charge>
     */
    private function chargesById(array $ids): array
    {
        $charges = [];
        foreach ($this->charges->byIds(array_values(array_unique($ids))) as $charge) {
            $charges[$charge->id] = $charge;
        }
        return $charges;
    }

    private function scopedRenter(): ?int
    {
        return $this->context->role === 'renter' ? ($this->context->renterId ?? 0) : null;
    }

    /** @return array{amount: int, currency: string} */
    private static function money(Money $money): array
    {
        return ['amount' => $money->amount, 'currency' => $money->currency];
    }

    private static function time(DateTimeImmutable $time): string
    {
        return $time->format('Y-m-d\TH:i:s\Z');
    }
}
