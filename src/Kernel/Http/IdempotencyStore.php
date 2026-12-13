<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Http;

use JsonException;
use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Errors\Conflict;
use RentalManager\Kernel\Tenancy\AccountContext;
use RuntimeException;

/**
 * Idempotency-Key bookkeeping for one account. A key is claimed before the handler runs, outside the
 * business transaction, so two concurrent requests with one key cannot both execute.
 * A claim that never completes (for example a crash after commit) keeps answering 409 instead of re-running.
 */
final class IdempotencyStore
{
    public function __construct(
        private readonly Connection $db,
        private readonly AccountContext $context,
        private readonly string $table
    ) {
    }

    /**
     * Claim the key, or return the stored response of an earlier identical request.
     *
     * Returns [status, body] to replay, or null when the caller now owns the key.
     *
     * @return array{int, array<string, mixed>|null}|null
     */
    public function claim(int $userId, string $key, string $fingerprint): ?array
    {
        $hash = hash('sha256', $key);
        $inserted = $this->db->execute(
            'INSERT INTO %i (account_id, user_id, key_hash, fingerprint, state, created_at) '
                . "VALUES (%d, %d, %s, %s, 'processing', UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE id = id",
            $this->table,
            $this->context->accountId,
            $userId,
            $hash,
            $fingerprint
        );
        if ($inserted === 1) {
            return null;
        }
        $row = $this->db->fetchRow(
            'SELECT fingerprint, state, response_status, response_body FROM %i '
                . 'WHERE account_id = %d AND user_id = %d AND key_hash = %s',
            $this->table,
            $this->context->accountId,
            $userId,
            $hash
        );
        if ($row === null) {
            throw new RuntimeException('Idempotency key vanished while being claimed.');
        }
        if (!hash_equals((string) $row['fingerprint'], $fingerprint)) {
            throw new Conflict('idempotency_key_reused', 'The key was used with a different request.');
        }
        if ($row['state'] !== 'completed') {
            throw new Conflict('idempotency_in_progress', 'The first request with this key has not finished.');
        }
        $body = $row['response_body'] === null ? null : self::decode((string) $row['response_body']);
        return [(int) $row['response_status'], $body];
    }

    /** @param array<string, mixed>|null $body */
    public function complete(int $userId, string $key, int $status, ?array $body): void
    {
        $this->db->execute(
            "UPDATE %i SET state = 'completed', response_status = %d, response_body = %s, "
                . 'completed_at = UTC_TIMESTAMP() '
                . "WHERE account_id = %d AND user_id = %d AND key_hash = %s AND state = 'processing'",
            $this->table,
            $status,
            $body === null ? 'null' : json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            $this->context->accountId,
            $userId,
            hash('sha256', $key)
        );
    }

    /** Free a claim whose request failed before a response was produced, so the client may retry. */
    public function release(int $userId, string $key): void
    {
        $this->db->execute(
            "DELETE FROM %i WHERE account_id = %d AND user_id = %d AND key_hash = %s AND state = 'processing'",
            $this->table,
            $this->context->accountId,
            $userId,
            hash('sha256', $key)
        );
    }

    /** @return array<string, mixed>|null */
    private static function decode(string $json): ?array
    {
        try {
            // Objects stay objects so an empty {} (such as meta) is replayed as {}, not [].
            $value = json_decode($json, false, 64, JSON_THROW_ON_ERROR);
        } catch (JsonException $error) {
            throw new RuntimeException('Stored idempotent response is corrupt.', 0, $error);
        }
        if ($value === null) {
            return null;
        }
        if (!$value instanceof \stdClass) {
            throw new RuntimeException('Stored idempotent response is corrupt.');
        }
        /** @var array<string, mixed> $body */
        $body = get_object_vars($value);
        return $body;
    }
}
