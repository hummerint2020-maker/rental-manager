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
            'GET /submissions/(?P<id>[^/]+)',
            'PUT /submissions/(?P<id>[^/]+)',
            'POST /submissions/(?P<id>[^/]+)/withdraw',
        ];
    }

    /**
     * A payment submission of account B waiting on a clarification, addressed from account A. Only renters change
     * or withdraw submissions, so those calls come from account A's renter.
     */
    public function attempt(Route $route, World $world): IsolationAttempt
    {
        global $wpdb;
        $now = gmdate('Y-m-d H:i:s');
        $submission = '01BBBS' . strtoupper(bin2hex(random_bytes(10)));
        $wpdb->insert($wpdb->prefix . 'rm_payment_submissions', [
            'public_id' => $submission, 'account_id' => $world->b->id, 'renter_id' => $world->b->renterId,
            'status' => 'clarification_requested', 'claimed_amount' => 100000, 'currency' => 'EGP',
            'paid_on' => '2026-03-01', 'method' => 'cash', 'created_at' => $now, 'updated_at' => $now,
        ]);
        $body = match ($route->method) {
            'PUT' => [
                'amount' => ['amount' => 100000, 'currency' => 'EGP'],
                'paid_on' => '2026-03-01',
                'method' => 'cash',
            ],
            'POST' => ['note' => 'غلطة'],
            default => [],
        };
        return new IsolationAttempt(['id' => $submission], $body, $route->method === 'GET' ? 'owner' : 'renter');
    }
};
