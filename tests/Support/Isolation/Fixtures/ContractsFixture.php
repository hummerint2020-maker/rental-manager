<?php

declare(strict_types=1);

use RentalManager\Kernel\Http\Route;
use RentalManager\Tests\Support\Isolation\IsolationAttempt;
use RentalManager\Tests\Support\Isolation\IsolationFixture;
use RentalManager\Tests\Support\World;

return new class implements IsolationFixture {
    public function routes(): array
    {
        $id = '/contracts/(?P<id>[^/]+)';
        return [
            'GET ' . $id, 'PATCH ' . $id, 'GET ' . $id . '/schedule', 'PUT ' . $id . '/opening-balance',
            'POST ' . $id . '/activate', 'POST ' . $id . '/terminate', 'POST ' . $id . '/amendments',
            'POST ' . $id . '/renew', 'POST ' . $id . '/close', 'POST ' . $id . '/discard',
        ];
    }

    /** An active contract of account B on its own unit and renter, addressed from account A with valid bodies. */
    public function attempt(Route $route, World $world): IsolationAttempt
    {
        global $wpdb;
        $now = gmdate('Y-m-d H:i:s');
        $wpdb->insert($wpdb->prefix . 'rm_units', [
            'public_id' => '01BBBC' . strtoupper(bin2hex(random_bytes(10))), 'account_id' => $world->b->id,
            'name' => 'B unit', 'type' => 'apartment', 'availability_flag' => 'available',
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $unit = (int) $wpdb->insert_id;
        $publicId = '01BBBD' . strtoupper(bin2hex(random_bytes(10)));
        $wpdb->insert($wpdb->prefix . 'rm_contracts', [
            'public_id' => $publicId, 'account_id' => $world->b->id, 'unit_id' => $unit,
            'renter_id' => $world->b->renterId, 'status' => 'active', 'start_date' => '2026-01-01',
            'end_date' => '2026-12-31', 'rent_amount' => 500000, 'currency' => 'EGP', 'frequency' => 1,
            'late_fee_type' => 'none', 'increase_type' => 'none', 'created_at' => $now, 'updated_at' => $now,
        ]);
        $money = ['amount' => 600000, 'currency' => 'EGP'];
        $body = match (true) {
            str_ends_with($route->path, '/terminate') => ['termination_date' => '2026-06-30'],
            str_ends_with($route->path, '/amendments') => ['effective_date' => '2026-06-01', 'rent' => $money],
            str_ends_with($route->path, '/renew') => [
                'start_date' => '2027-01-01', 'end_date' => '2027-12-31', 'rent' => $money, 'frequency' => 1,
            ],
            $route->method === 'PATCH' => ['rent' => $money],
            default => [],
        };
        return new IsolationAttempt(['id' => $publicId], $body);
    }
};
