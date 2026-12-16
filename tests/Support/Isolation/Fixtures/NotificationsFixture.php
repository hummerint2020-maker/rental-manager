<?php

declare(strict_types=1);

use RentalManager\Kernel\Http\Route;
use RentalManager\Tests\Support\Isolation\IsolationAttempt;
use RentalManager\Tests\Support\Isolation\IsolationFixture;
use RentalManager\Tests\Support\World;

return new class implements IsolationFixture {
    public function routes(): array
    {
        return ['POST /notifications/(?P<id>[^/]+)/read'];
    }

    /** A notification for account B's owner, marked read from account A's owner. */
    public function attempt(Route $route, World $world): IsolationAttempt
    {
        global $wpdb;
        $now = gmdate('Y-m-d H:i:s');
        $id = '01BBBQ' . strtoupper(bin2hex(random_bytes(10)));
        $wpdb->insert($wpdb->prefix . 'rm_notifications', [
            'public_id' => $id, 'account_id' => $world->b->id, 'user_id' => $world->b->user('owner'),
            'type' => 'maintenance_created', 'entity_type' => 'maintenance_request', 'entity_id' => $id,
            'dedupe_key' => 'maintenance_created:' . $id, 'data' => '{}', 'created_at' => $now, 'updated_at' => $now,
        ]);
        return new IsolationAttempt(['id' => $id], []);
    }
};
