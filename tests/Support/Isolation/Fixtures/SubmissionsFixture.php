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
            'POST /submissions/(?P<id>[^/]+)/approve',
            'POST /submissions/(?P<id>[^/]+)/reject',
            'POST /submissions/(?P<id>[^/]+)/clarify',
        ];
    }

    /**
     * A pending payment submission of account B, addressed from account A. Only renters change or withdraw
     * submissions, so those calls come from account A's renter; staff calls come from the owner.
     */
    public function attempt(Route $route, World $world): IsolationAttempt
    {
        global $wpdb;
        $now = gmdate('Y-m-d H:i:s');
        $submission = '01BBBS' . strtoupper(bin2hex(random_bytes(10)));
        $wpdb->insert($wpdb->prefix . 'rm_payment_submissions', [
            'public_id' => $submission, 'account_id' => $world->b->id, 'renter_id' => $world->b->renterId,
            'status' => $route->method === 'PUT' ? 'clarification_requested' : 'pending',
            'claimed_amount' => 100000, 'currency' => 'EGP',
            'paid_on' => '2026-03-01', 'method' => 'cash', 'created_at' => $now, 'updated_at' => $now,
        ]);
        $tail = substr($route->path, (int) strrpos($route->path, '/') + 1);
        $body = match (true) {
            $route->method === 'PUT' => [
                'amount' => ['amount' => 100000, 'currency' => 'EGP'],
                'paid_on' => '2026-03-01',
                'method' => 'cash',
            ],
            $tail === 'reject' => ['reason_code' => 'not_received'],
            $tail === 'withdraw', $tail === 'clarify' => ['note' => 'غلطة'],
            default => [],
        };
        $byRenter = $route->method === 'PUT' || $tail === 'withdraw';
        return new IsolationAttempt(['id' => $submission], $body, $byRenter ? 'renter' : 'owner');
    }
};
