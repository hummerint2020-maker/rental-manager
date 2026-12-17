<?php

declare(strict_types=1);

use RentalManager\Kernel\Http\Route;
use RentalManager\Tests\Support\Isolation\IsolationAttempt;
use RentalManager\Tests\Support\Isolation\IsolationFixture;
use RentalManager\Tests\Support\World;

return new class implements IsolationFixture {
    public function routes(): array
    {
        return ['GET /exports/(?P<id>[^/]+)/download'];
    }

    /** A ready export in account B, downloaded from account A. */
    public function attempt(Route $route, World $world): IsolationAttempt
    {
        global $wpdb;
        $publicId = '01EXP' . strtoupper(bin2hex(random_bytes(10))) . 'A';
        $now = gmdate('Y-m-d H:i:s');
        $inserted = $wpdb->insert($wpdb->prefix . 'rm_exports', [
            'account_id' => $world->b->id, 'public_id' => $publicId, 'requested_by' => $world->b->user('owner'),
            'include_documents' => 0, 'status' => 'ready',
            'storage_key' => $world->b->publicId . '/' . bin2hex(random_bytes(16)), 'size_bytes' => 10,
            'completed_at' => $now, 'expires_at' => gmdate('Y-m-d H:i:s', time() + 3600),
            'created_at' => $now, 'updated_at' => $now,
        ]);
        if ($inserted === false) {
            throw new RuntimeException($wpdb->last_error);
        }
        return new IsolationAttempt(['id' => $publicId]);
    }
};
