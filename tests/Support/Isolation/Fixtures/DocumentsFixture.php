<?php

declare(strict_types=1);

use RentalManager\Kernel\Http\Route;
use RentalManager\Tests\Support\Isolation\IsolationAttempt;
use RentalManager\Tests\Support\Isolation\IsolationFixture;
use RentalManager\Tests\Support\World;

return new class implements IsolationFixture {
    public function routes(): array
    {
        $id = '/documents/(?P<id>[^/]+)';
        return ['GET ' . $id, 'GET ' . $id . '/download'];
    }

    /** An attached, sensitive document of account B, addressed from account A. */
    public function attempt(Route $route, World $world): IsolationAttempt
    {
        global $wpdb;
        $publicId = '01BBBB' . strtoupper(bin2hex(random_bytes(10)));
        $now = gmdate('Y-m-d H:i:s');
        $wpdb->insert($wpdb->prefix . 'rm_documents', [
            'public_id' => $publicId, 'account_id' => $world->b->id, 'type' => 'renter_id',
            'sensitivity' => 'sensitive', 'status' => 'attached',
            'storage_key' => $world->b->publicId . '/' . bin2hex(random_bytes(16)), 'mime' => 'application/pdf',
            'size_bytes' => 10, 'name' => 'B id', 'checksum' => str_repeat('0', 64), 'owner_type' => 'renter',
            'owner_id' => $world->b->renterId, 'renter_id' => $world->b->renterId, 'internal' => 0,
            'created_at' => $now, 'attached_at' => $now, 'updated_at' => $now,
        ]);
        return new IsolationAttempt(['id' => $publicId]);
    }
};
