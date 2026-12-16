<?php

declare(strict_types=1);

namespace RentalManager\Modules\Activity\Domain;

/**
 * Which outbox events make a timeline entry, and the display values each keeps (PLAN T8.4, DOMAIN §18). Events that
 * only feed notifications or bookkeeping (reminders, receipts, submissions, waivers, late fees) stay off the timeline.
 */
final class ActivityRules
{
    /** @return array<string, array{type: string, data: list<string>}> keyed by event name */
    public static function all(): array
    {
        return [
            'contract.activated' => self::rule(
                'contract_activated',
                ['contract_id', 'start_date', 'end_date', 'amount', 'currency']
            ),
            'contract.amended' => self::rule(
                'contract_amended',
                ['contract_id', 'effective_date', 'amount', 'currency']
            ),
            'contract.terminated' => self::rule('contract_terminated', ['contract_id', 'termination_date']),
            'contract.closed' => self::rule('contract_closed', ['contract_id']),
            'contract.renewal_created' => self::rule('contract_renewed', ['contract_id', 'renewal_id', 'start_date']),
            'charge.added' => self::rule('charge_added', ['charge_id', 'type', 'amount', 'currency']),
            'payment.recorded' => self::rule('payment_recorded', ['transaction_id', 'amount', 'currency']),
            'payment.reversed' => self::rule('payment_reversed', ['transaction_id', 'amount', 'currency']),
            'deposit.settled' => self::rule(
                'deposit_settled',
                ['settlement_id', 'contract_id', 'held', 'refund', 'shortfall', 'currency']
            ),
            'expense.created' => self::rule('expense_recorded', ['expense_id', 'category', 'amount', 'currency']),
            'maintenance.created' => self::rule('maintenance_reported', ['request_id', 'title']),
            'maintenance.updated' => self::rule('maintenance_updated', ['request_id', 'title', 'status']),
        ];
    }

    /** @return array{type: string, data: list<string>}|null */
    public static function for(string $event): ?array
    {
        return self::all()[$event] ?? null;
    }

    /**
     * The unit, renter and contract timelines an event belongs on, from the public ids in its payload.
     *
     * @param array<string, mixed> $payload
     * @return list<array{0: string, 1: string}> [scope, public id] pairs, without repeats
     */
    public static function scopes(array $payload): array
    {
        $scopes = [];
        foreach (ActivityScope::ALL as $scope) {
            $ids = $payload[$scope . '_ids'] ?? [];
            $ids = is_array($ids) ? $ids : [];
            $ids[] = $payload[$scope . '_id'] ?? null;
            foreach ($ids as $id) {
                if (is_string($id) && ActivityScope::isPublicId($id)) {
                    $scopes[$scope . ':' . $id] = [$scope, $id];
                }
            }
        }
        return array_values($scopes);
    }

    /**
     * @param list<string> $data
     * @return array{type: string, data: list<string>}
     */
    private static function rule(string $type, array $data): array
    {
        return ['type' => $type, 'data' => $data];
    }
}
