<?php

declare(strict_types=1);

use RentalManager\Kernel\Http\Route;
use RentalManager\Tests\Support\Isolation\IsolationAttempt;
use RentalManager\Tests\Support\Isolation\IsolationFixture;
use RentalManager\Tests\Support\World;

return new class implements IsolationFixture {
    public function routes(): array
    {
        return ['PATCH /members/(?P<id>[^/]+)', 'DELETE /members/(?P<id>[^/]+)'];
    }

    /** Account B's manager membership, addressed from account A. */
    public function attempt(Route $route, World $world): IsolationAttempt
    {
        global $wpdb;
        $publicId = (string) $wpdb->get_var($wpdb->prepare(
            'SELECT public_id FROM %i WHERE id = %d',
            $wpdb->prefix . 'rm_memberships',
            $world->b->memberships['manager']
        ));
        return new IsolationAttempt(['id' => $publicId], $route->method === 'PATCH' ? ['role' => 'owner'] : []);
    }
};
