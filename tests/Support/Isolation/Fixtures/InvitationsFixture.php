<?php

declare(strict_types=1);

use RentalManager\Kernel\Http\Route;
use RentalManager\Tests\Support\Isolation\IsolationAttempt;
use RentalManager\Tests\Support\Isolation\IsolationFixture;
use RentalManager\Tests\Support\World;

return new class implements IsolationFixture {
    public function routes(): array
    {
        return ['DELETE /invitations/(?P<id>[^/]+)'];
    }

    public function attempt(Route $route, World $world): IsolationAttempt
    {
        global $wpdb;
        $publicId = '01NV1TAT10N' . strtoupper(substr(bin2hex(random_bytes(8)), 0, 15));
        $now = gmdate('Y-m-d H:i:s');
        $inserted = $wpdb->insert($wpdb->prefix . 'rm_invitations', [
            'public_id' => $publicId, 'account_id' => $world->b->id, 'role' => 'manager',
            'email' => 'isolation@example.test', 'token_hash' => hash('sha256', random_bytes(32)),
            'status' => 'pending', 'expires_at' => gmdate('Y-m-d H:i:s', time() + 86400),
            'invited_by_user_id' => $world->b->user('owner'), 'created_at' => $now, 'updated_at' => $now,
        ]);
        if ($inserted === false) {
            throw new RuntimeException($wpdb->last_error);
        }
        return new IsolationAttempt(['id' => $publicId]);
    }
};
