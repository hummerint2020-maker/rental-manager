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
            'GET /maintenance/(?P<id>[^/]+)',
            'POST /maintenance/(?P<id>[^/]+)/updates',
            'POST /maintenance/(?P<id>[^/]+)/assign',
            'POST /maintenance/(?P<id>[^/]+)/start',
            'POST /maintenance/(?P<id>[^/]+)/resolve',
            'POST /maintenance/(?P<id>[^/]+)/close',
            'POST /maintenance/(?P<id>[^/]+)/cancel',
        ];
    }

    /** A request on account B's unit, in the status each step starts from, addressed from account A's owner. */
    public function attempt(Route $route, World $world): IsolationAttempt
    {
        global $wpdb;
        $now = gmdate('Y-m-d H:i:s');
        $wpdb->insert($wpdb->prefix . 'rm_units', [
            'public_id' => '01BBBN' . strtoupper(bin2hex(random_bytes(10))), 'account_id' => $world->b->id,
            'name' => 'B maintenance unit', 'type' => 'apartment', 'availability_flag' => 'available',
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $unit = (int) $wpdb->insert_id;
        $action = basename($route->path);
        $status = match ($action) {
            'start' => 'assigned',
            'resolve' => 'in_progress',
            'close' => 'resolved',
            default => 'open',
        };
        $request = '01BBBP' . strtoupper(bin2hex(random_bytes(10)));
        $wpdb->insert($wpdb->prefix . 'rm_maintenance_requests', [
            'public_id' => $request, 'account_id' => $world->b->id, 'unit_id' => $unit,
            'title' => 'Leaking tap', 'status' => $status, 'reporter_type' => 'staff',
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $body = match ($action) {
            'updates', 'cancel' => ['note' => 'From account A'],
            'assign' => ['assignee' => 'A plumber'],
            default => [],
        };
        return new IsolationAttempt(['id' => $request], $body);
    }
};
