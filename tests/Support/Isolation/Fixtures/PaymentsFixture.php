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
            'GET /payments/(?P<id>[^/]+)',
            'POST /payments/(?P<id>[^/]+)/reverse',
            'GET /renters/(?P<id>[^/]+)/credit',
        ];
    }

    /** A payment, or the renter who made it, of account B, addressed from account A. */
    public function attempt(Route $route, World $world): IsolationAttempt
    {
        global $wpdb;
        $now = gmdate('Y-m-d H:i:s');
        $renter = '01BBBE' . strtoupper(bin2hex(random_bytes(10)));
        $wpdb->insert($wpdb->prefix . 'rm_renters', [
            'public_id' => $renter, 'account_id' => $world->b->id, 'party_type' => 'individual',
            'full_name' => 'B payer', 'mobile' => '+201000000008', 'id_number_last4' => '1234',
            'id_number_enc' => 'v1.00000000.AAAA', 'created_at' => $now, 'updated_at' => $now,
        ]);
        $renterId = (int) $wpdb->insert_id;
        $payment = '01BBBF' . strtoupper(bin2hex(random_bytes(10)));
        $wpdb->insert($wpdb->prefix . 'rm_transactions', [
            'public_id' => $payment, 'account_id' => $world->b->id, 'renter_id' => $renterId,
            'direction' => 'in', 'kind' => 'payment', 'status' => 'posted', 'amount' => 100000,
            'currency' => 'EGP', 'received_on' => '2026-03-01', 'method' => 'cash',
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $body = str_ends_with($route->path, '/reverse') ? ['reason' => 'خطأ', 'password' => 'not-checked'] : [];
        return new IsolationAttempt(['id' => str_ends_with($route->path, '/credit') ? $renter : $payment], $body);
    }
};
