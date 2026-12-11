<?php

declare(strict_types=1);

namespace RentalManager\Tests\Unit;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use RentalManager\Kernel\Container\Container;
use RentalManager\Kernel\Container\ModuleDefinition;
use RentalManager\Kernel\Jobs\JobRunner;
use RentalManager\Kernel\Outbox\ListenerRegistry;

final class OutboxRegistrationTest extends TestCase
{
    public function testRejectsDuplicateListenerIdentityAcrossModules(): void
    {
        $binding = ['event' => 'payment.approved', 'service' => 'timeline.post'];
        $this->expectException(InvalidArgumentException::class);
        new ListenerRegistry([
            'Billing' => new ModuleDefinition('Billing', listeners: [$binding]),
            'Activity' => new ModuleDefinition('Activity', listeners: [$binding]),
        ]);
    }

    public function testJobRequiresPositiveAccountIdBeforeResolvingAnyService(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new JobRunner(new Container()))->run(['event_id' => 1]);
    }
}
