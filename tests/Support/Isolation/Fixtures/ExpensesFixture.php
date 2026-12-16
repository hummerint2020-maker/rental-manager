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
            'GET /expenses/(?P<id>[^/]+)',
            'PUT /expenses/(?P<id>[^/]+)',
            'DELETE /expenses/(?P<id>[^/]+)',
            'POST /expenses/(?P<id>[^/]+)/archive',
            'POST /expenses/(?P<id>[^/]+)/restore',
        ];
    }

    /** An owner-paid expense on account B's unit (archived for the restore), addressed from account A's owner. */
    public function attempt(Route $route, World $world): IsolationAttempt
    {
        global $wpdb;
        $now = gmdate('Y-m-d H:i:s');
        $wpdb->insert($wpdb->prefix . 'rm_units', [
            'public_id' => '01BBBL' . strtoupper(bin2hex(random_bytes(10))), 'account_id' => $world->b->id,
            'name' => 'B expense unit', 'type' => 'apartment', 'availability_flag' => 'available',
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $unit = (int) $wpdb->insert_id;
        $expense = '01BBBM' . strtoupper(bin2hex(random_bytes(10)));
        $wpdb->insert($wpdb->prefix . 'rm_expenses', [
            'public_id' => $expense, 'account_id' => $world->b->id, 'unit_id' => $unit,
            'spent_on' => '2026-01-05', 'category' => 'cleaning', 'amount' => 25000, 'currency' => 'EGP',
            'responsibility' => 'owner',
            'archived_at' => str_ends_with($route->path, '/restore') ? $now : null,
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $body = $route->method === 'PUT' ? [
            'unit_id' => '01AAAAAAAAAAAAAAAAAAAAAAAA',
            'spent_on' => '2026-01-05', 'category' => 'cleaning',
            'amount' => ['amount' => 30000, 'currency' => 'EGP'], 'responsibility' => 'owner',
        ] : [];
        return new IsolationAttempt(['id' => $expense], $body);
    }
};
