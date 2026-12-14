<?php

declare(strict_types=1);

use RentalManager\Kernel\Http\Route;
use RentalManager\Tests\Support\Isolation\IsolationAttempt;
use RentalManager\Tests\Support\Isolation\IsolationFixture;
use RentalManager\Tests\Support\World;

return new class implements IsolationFixture {
    public function routes(): array
    {
        $id = '/units/(?P<id>[^/]+)';
        return ['GET ' . $id, 'PATCH ' . $id, 'POST ' . $id . '/archive', 'POST ' . $id . '/restore'];
    }

    /** A unit of account B, addressed from account A; the restore attempt targets an archived one. */
    public function attempt(Route $route, World $world): IsolationAttempt
    {
        global $wpdb;
        $publicId = '01BBBB' . strtoupper(bin2hex(random_bytes(10)));
        $now = gmdate('Y-m-d H:i:s');
        $wpdb->insert($wpdb->prefix . 'rm_units', [
            'public_id' => $publicId, 'account_id' => $world->b->id, 'name' => 'B unit', 'type' => 'apartment',
            'availability_flag' => 'available',
            'archived_at' => str_ends_with($route->path, '/restore') ? $now : null,
            'created_at' => $now, 'updated_at' => $now,
        ]);
        return new IsolationAttempt(['id' => $publicId], $route->method === 'PATCH' ? ['name' => 'taken'] : []);
    }
};
