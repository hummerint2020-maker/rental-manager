<?php

declare(strict_types=1);

use RentalManager\Kernel\Http\Route;
use RentalManager\Tests\Support\Isolation\IsolationAttempt;
use RentalManager\Tests\Support\Isolation\IsolationFixture;
use RentalManager\Tests\Support\World;

return new class implements IsolationFixture {
    public function routes(): array
    {
        return ['POST /charges/(?P<id>[^/]+)/waive'];
    }

    /** An open charge of account B, addressed from account A. */
    public function attempt(Route $route, World $world): IsolationAttempt
    {
        global $wpdb;
        $now = gmdate('Y-m-d H:i:s');
        $publicId = '01BBBH' . strtoupper(bin2hex(random_bytes(10)));
        $wpdb->insert($wpdb->prefix . 'rm_charges', [
            'public_id' => $publicId, 'account_id' => $world->b->id, 'renter_id' => $world->b->renterId,
            'type' => 'other', 'status' => 'open', 'due_date' => '2026-03-01', 'grace_days' => 0,
            'amount' => 100000, 'currency' => 'EGP', 'paid_amount_cache' => 0, 'created_at' => $now,
            'updated_at' => $now,
        ]);
        return new IsolationAttempt(['id' => $publicId], ['reason' => 'خطأ']);
    }
};
