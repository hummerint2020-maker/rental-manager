<?php

declare(strict_types=1);

use RentalManager\Kernel\Http\Route;
use RentalManager\Tests\Support\Isolation\IsolationAttempt;
use RentalManager\Tests\Support\Isolation\IsolationFixture;
use RentalManager\Tests\Support\World;

return new class implements IsolationFixture {
    public function routes(): array
    {
        return [
            'GET /contracts/(?P<id>[^/]+)/deposit',
            'POST /contracts/(?P<id>[^/]+)/deposit-settlement',
            'GET /deposit-settlements/(?P<id>[^/]+)',
            'PUT /deposit-settlements/(?P<id>[^/]+)',
            'POST /deposit-settlements/(?P<id>[^/]+)/finalize',
            'POST /deposit-settlements/(?P<id>[^/]+)/reverse',
        ];
    }

    /**
     * An ended contract of account B with a deposit settlement (a draft, or finalized for the reversal), addressed
     * from account A's owner with valid bodies.
     */
    public function attempt(Route $route, World $world): IsolationAttempt
    {
        global $wpdb;
        $now = gmdate('Y-m-d H:i:s');
        $wpdb->insert($wpdb->prefix . 'rm_units', [
            'public_id' => '01BBBH' . strtoupper(bin2hex(random_bytes(10))), 'account_id' => $world->b->id,
            'name' => 'B deposit unit', 'type' => 'apartment', 'availability_flag' => 'available',
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $unit = (int) $wpdb->insert_id;
        $contract = '01BBBJ' . strtoupper(bin2hex(random_bytes(10)));
        $wpdb->insert($wpdb->prefix . 'rm_contracts', [
            'public_id' => $contract, 'account_id' => $world->b->id, 'unit_id' => $unit,
            'renter_id' => $world->b->renterId, 'status' => 'ended', 'start_date' => '2025-01-01',
            'end_date' => '2025-12-31', 'rent_amount' => 500000, 'currency' => 'EGP', 'frequency' => 1,
            'deposit_amount' => 1000000, 'late_fee_type' => 'none', 'increase_type' => 'none',
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $contractId = (int) $wpdb->insert_id;
        if (str_starts_with($route->path, '/contracts/')) {
            return new IsolationAttempt(['id' => $contract], []);
        }
        $settlement = '01BBBK' . strtoupper(bin2hex(random_bytes(10)));
        $reverse = str_ends_with($route->path, '/reverse');
        $wpdb->insert($wpdb->prefix . 'rm_deposit_settlements', [
            'public_id' => $settlement, 'account_id' => $world->b->id, 'contract_id' => $contractId,
            'open_contract_id' => $contractId, 'renter_id' => $world->b->renterId,
            'status' => $reverse ? 'finalized' : 'draft', 'currency' => 'EGP', 'settled_on' => '2026-01-05',
            'refund_method' => 'cash', 'held_amount' => $reverse ? 0 : null,
            'refund_amount' => $reverse ? 0 : null, 'shortfall_amount' => $reverse ? 0 : null,
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $body = match (true) {
            $reverse => ['reason' => 'خطأ', 'password' => 'not-checked'],
            $route->method === 'PUT' => [
                'settled_on' => '2026-01-05',
                'lines' => [['type' => 'damage', 'amount' => ['amount' => 1000, 'currency' => 'EGP']]],
            ],
            default => [],
        };
        return new IsolationAttempt(['id' => $settlement], $body);
    }
};
