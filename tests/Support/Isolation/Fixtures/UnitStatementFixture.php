<?php

declare(strict_types=1);

use RentalManager\Kernel\Http\Route;
use RentalManager\Tests\Support\Isolation\IsolationAttempt;
use RentalManager\Tests\Support\Isolation\IsolationFixture;
use RentalManager\Tests\Support\World;

return new class implements IsolationFixture {
    public function routes(): array
    {
        $statement = 'GET /units/(?P<id>[^/]+)/statement';
        return [$statement, $statement . '/csv', $statement . '/pdf'];
    }

    /** The statement of account B's unit, asked for from account A (PLAN T10.3). */
    public function attempt(Route $route, World $world): IsolationAttempt
    {
        global $wpdb;
        $publicId = '01BBBB' . strtoupper(bin2hex(random_bytes(10)));
        $now = gmdate('Y-m-d H:i:s');
        $wpdb->insert($wpdb->prefix . 'rm_units', [
            'public_id' => $publicId, 'account_id' => $world->b->id, 'name' => 'B unit', 'type' => 'apartment',
            'availability_flag' => 'available', 'created_at' => $now, 'updated_at' => $now,
        ]);
        return new IsolationAttempt(['id' => $publicId], []);
    }
};
