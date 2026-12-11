<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Outbox;

use Closure;
use LogicException;
use RentalManager\Kernel\Clock\Clock;
use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Db\TenantRepository;
use RentalManager\Kernel\Tenancy\AccountContext;
use RuntimeException;
use Throwable;

final class OutboxRepository extends TenantRepository
{
    private const MAX_ATTEMPTS = 5;

    public function __construct(
        private readonly Connection $db,
        AccountContext $context,
        private readonly string $table,
        private readonly Clock $clock
    ) {
        parent::__construct($db, $context);
    }

    /** @param list<object> $events */
    public function append(array $events, ListenerRegistry $registry): void
    {
        foreach ($events as $event) {
            if (!$event instanceof OutboxEvent) {
                throw new LogicException('Unexpected buffered outbox event.');
            }
            $time = $this->time();
            $this->insert($this->table, [
                'public_id' => $event->id, 'event_name' => $event->name, 'payload_json' => $event->payloadJson,
                'listeners_json' => json_encode($registry->forEvent($event->name), JSON_THROW_ON_ERROR),
                'status' => 'pending', 'available_at' => $time, 'created_at' => $time, 'updated_at' => $time,
            ]);
        }
    }

    /**
     * The advisory lock serializes live deliveries even when a listener outlasts its crash-recovery delay.
     * No business transaction stays open during a callback. A lost session releases its lock automatically.
     * @param Closure(string, string, string, array<string, mixed>): void $notify
     */
    public function deliver(int $id, Closure $notify): void
    {
        $lock = $this->db->fetchValue('SELECT SHA2(CONCAT(DATABASE(), %s), 256)', ':' . $this->table . ':' . $id);
        if ($lock === null) {
            throw new RuntimeException('Cannot identify the outbox dispatch lock.');
        }
        $acquired = $this->db->fetchValue(
            'SELECT IF(IS_USED_LOCK(%s) = CONNECTION_ID(), 0, GET_LOCK(%s, 0))',
            $lock,
            $lock
        );
        if ($acquired !== '1') {
            return;
        }
        try {
            // This committed claim also refuses dispatch inside the caller's open transaction.
            $row = $this->db->transaction(fn (): ?array => $this->claim($id, $lock));
            if ($row !== null) {
                $this->notifyListeners($row, $notify, $lock);
            }
        } finally {
            $this->db->fetchValue('SELECT RELEASE_LOCK(%s)', $lock);
        }
    }

    /** @return array<string, mixed>|null */
    private function claim(int $id, string $lock): ?array
    {
        $row = $this->db->fetchRow(
            "SELECT * FROM %i WHERE account_id = %d AND id = %d AND status IN ('pending','processing') "
                . 'AND available_at <= %s AND IS_USED_LOCK(%s) = CONNECTION_ID()',
            $this->table,
            $this->context->accountId,
            $id,
            $this->time(),
            $lock
        );
        if ($row === null) {
            return null;
        }
        $attempt = (int) $row['attempts'] + 1;
        if ($attempt > self::MAX_ATTEMPTS) {
            $this->progress($id, $lock, 'dead', (int) $row['next_listener'], $attempt - 1, 0);
            return null;
        }
        $this->progress($id, $lock, 'processing', (int) $row['next_listener'], $attempt, 300);
        $row['attempts'] = $attempt;
        return $row;
    }

    /**
     * @param array<string, mixed> $row
     * @param Closure(string, string, string, array<string, mixed>): void $notify
     */
    private function notifyListeners(array $row, Closure $notify, string $lock): void
    {
        $id = (int) $row['id'];
        $attempt = (int) $row['attempts'];
        $next = (int) $row['next_listener'];
        try {
            $listeners = json_decode($row['listeners_json'], true, 512, JSON_THROW_ON_ERROR);
            $payload = json_decode($row['payload_json'], true, 512, JSON_THROW_ON_ERROR);
            while (isset($listeners[$next])) {
                $notify($listeners[$next], $row['public_id'], $row['event_name'], $payload);
                ++$next;
                $this->progress($id, $lock, 'processing', $next, $attempt, 300);
            }
        } catch (Throwable) {
            $this->progress(
                $id,
                $lock,
                $attempt === self::MAX_ATTEMPTS ? 'dead' : 'pending',
                $next,
                $attempt,
                60 * (2 ** ($attempt - 1))
            );
            return;
        }
        $this->progress($id, $lock, 'delivered', $next, $attempt, 0);
    }

    private function progress(int $id, string $lock, string $status, int $next, int $attempt, int $delay): void
    {
        $updated = $this->db->execute(
            'UPDATE %i SET status = %s, next_listener = %d, attempts = %d, available_at = %s, updated_at = %s '
                . 'WHERE account_id = %d AND id = %d AND IS_USED_LOCK(%s) = CONNECTION_ID()',
            $this->table,
            $status,
            $next,
            $attempt,
            $this->time($delay),
            $this->time(),
            $this->context->accountId,
            $id,
            $lock
        );
        if ($updated !== 1) {
            throw new RuntimeException('Lost ownership of an outbox delivery.');
        }
    }

    private function time(int $delay = 0): string
    {
        return $this->clock->now()->modify('+' . $delay . ' seconds')->format('Y-m-d H:i:s');
    }
}
