<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Jobs;

use InvalidArgumentException;
use LogicException;
use RentalManager\Kernel\Container\Container;
use RentalManager\Kernel\Outbox\EventListener;
use RentalManager\Kernel\Outbox\OutboxRepository;
use RentalManager\Kernel\Tenancy\AccountContext;

final class JobRunner
{
    public function __construct(private readonly Container $root)
    {
    }

    /** @param array<string, mixed> $job */
    public function run(array $job): void
    {
        $account = $job['account_id'] ?? null;
        $event = $job['event_id'] ?? null;
        if (!is_int($account) || $account < 1 || !is_int($event) || $event < 1) {
            throw new InvalidArgumentException('Outbox job requires positive account and event IDs.');
        }
        $scope = $this->root->scope(new AccountContext($account, null, null, 'system', 'job'));
        /** @var OutboxRepository $outbox */
        $outbox = $scope->get(OutboxRepository::class);
        $notify = static function (string $id, string $eventId, string $name, array $payload) use ($scope): void {
            $listener = $scope->get($id);
            if (!$listener instanceof EventListener) {
                throw new LogicException('Outbox listener must implement EventListener.');
            }
            $listener->handle($eventId, $name, $payload);
        };
        $outbox->deliver($event, $notify);
    }
}
