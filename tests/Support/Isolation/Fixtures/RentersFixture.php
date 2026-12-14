<?php

declare(strict_types=1);

use RentalManager\Kernel\Http\Route;
use RentalManager\Tests\Support\Isolation\IsolationAttempt;
use RentalManager\Tests\Support\Isolation\IsolationFixture;
use RentalManager\Tests\Support\World;

return new class implements IsolationFixture {
    public function routes(): array
    {
        $id = '/renters/(?P<id>[^/]+)';
        return [
            'GET ' . $id, 'PATCH ' . $id, 'POST ' . $id . '/archive', 'POST ' . $id . '/restore',
            'POST ' . $id . '/reveal-id', 'POST ' . $id . '/invite',
        ];
    }

    /** A renter of account B, addressed from account A; the restore attempt targets an archived one. */
    public function attempt(Route $route, World $world): IsolationAttempt
    {
        global $wpdb;
        $publicId = '01BBBB' . strtoupper(bin2hex(random_bytes(10)));
        $now = gmdate('Y-m-d H:i:s');
        $wpdb->insert($wpdb->prefix . 'rm_renters', [
            'public_id' => $publicId, 'account_id' => $world->b->id, 'party_type' => 'individual',
            'full_name' => 'B renter', 'mobile' => '+201000000009', 'id_number_last4' => '1234',
            'id_number_enc' => 'v1.00000000.AAAA',
            'archived_at' => str_ends_with($route->path, '/restore') ? $now : null,
            'created_at' => $now, 'updated_at' => $now,
        ]);
        return new IsolationAttempt(['id' => $publicId], $route->method === 'PATCH' ? ['full_name' => 'taken'] : []);
    }
};
