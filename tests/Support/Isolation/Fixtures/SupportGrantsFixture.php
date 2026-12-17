<?php

declare(strict_types=1);

use RentalManager\Kernel\Http\Route;
use RentalManager\Tests\Support\Isolation\IsolationAttempt;
use RentalManager\Tests\Support\Isolation\IsolationFixture;
use RentalManager\Tests\Support\World;

return new class implements IsolationFixture {
    public function routes(): array
    {
        $id = '/support-grants/(?P<id>[^/]+)';
        return ['POST ' . $id . '/approve', 'POST ' . $id . '/reject', 'POST ' . $id . '/revoke'];
    }

    /** A pending support request in account B, answered from account A. */
    public function attempt(Route $route, World $world): IsolationAttempt
    {
        global $wpdb;
        $publicId = '01S9PP' . strtoupper(bin2hex(random_bytes(10)));
        $now = gmdate('Y-m-d H:i:s');
        $inserted = $wpdb->insert($wpdb->prefix . 'rm_support_grants', [
            'account_id' => $world->b->id, 'public_id' => $publicId, 'admin_user_id' => $world->b->user('owner'),
            'scope' => 'read_only', 'hours' => 24, 'reason' => 'isolation', 'status' => 'pending',
            'created_at' => $now, 'updated_at' => $now,
        ]);
        if ($inserted === false) {
            throw new RuntimeException($wpdb->last_error);
        }
        return new IsolationAttempt(['id' => $publicId]);
    }
};
