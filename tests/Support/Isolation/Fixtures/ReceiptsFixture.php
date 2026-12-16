<?php

declare(strict_types=1);

use RentalManager\Kernel\Http\Route;
use RentalManager\Tests\Support\Isolation\IsolationAttempt;
use RentalManager\Tests\Support\Isolation\IsolationFixture;
use RentalManager\Tests\Support\World;

return new class implements IsolationFixture {
    public function routes(): array
    {
        return ['GET /receipts/(?P<id>[^/]+)', 'GET /receipts/(?P<id>[^/]+)/pdf'];
    }

    /** A receipt of account B, addressed from account A. */
    public function attempt(Route $route, World $world): IsolationAttempt
    {
        global $wpdb;
        $now = gmdate('Y-m-d H:i:s');
        $publicId = '01BBBG' . strtoupper(bin2hex(random_bytes(10)));
        $wpdb->insert($wpdb->prefix . 'rm_receipts', [
            'public_id' => $publicId, 'account_id' => $world->b->id, 'transaction_id' => random_int(1000000, 9999999),
            'renter_id' => $world->b->renterId, 'receipt_number' => 'RCPT-2026-' . random_int(100000, 999999),
            'status' => 'issued', 'received_on' => '2026-03-01', 'amount' => 100000, 'currency' => 'EGP',
            'snapshot' => '{"renter":{"name":"B"}}', 'issued_at' => $now, 'created_at' => $now, 'updated_at' => $now,
        ]);
        return new IsolationAttempt(['id' => $publicId], []);
    }
};
