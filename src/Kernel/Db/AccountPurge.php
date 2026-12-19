<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Db;

use DateTimeImmutable;
use DateTimeZone;
use RentalManager\Kernel\Clock\Clock;
use RentalManager\Kernel\Storage\StorageInterface;

/**
 * Removes one account for good (PLAN T11.5, the right to erasure): every rm_* row that carries its account_id, its
 * stored files, the sign-in users that belonged only to it, and finally the account row. Tables are found by their
 * account_id column, so a module's new table is covered without being listed here. Only an account that a platform
 * admin has already suspended or closed can be purged, and each purge is written to rm_account_purges, because the
 * account's own audit log goes with it. A purge that stops halfway can be run again: the account row goes last.
 *
 * A purge waits WAIT_DAYS after the account stopped being active, so the owner has time to take their records out
 * with the data export (shown on the suspended screen) before they are gone: the owner, not the platform, keeps the
 * books that the law asks a landlord to keep.
 */
final class AccountPurge
{
    public const WAIT_DAYS = 30;
    private const CHUNK = 1000;
    private const CLIENT_ROLE = 'rm_client';

    public function __construct(
        private readonly Connection $db,
        private readonly TablePrefix $prefix,
        private readonly StorageInterface $storage,
        private readonly Clock $clock
    ) {
    }

    /**
     * @return array{account_id: int, rows: array<string, int>, files: int, users: int}
     * @throws PurgeRefused when the account is missing, still active or stopped less than WAIT_DAYS ago, or the
     *     reason is empty
     */
    public function purge(string $accountPublicId, int $byUserId, string $reason): array
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw new PurgeRefused('A reason is required.');
        }
        $account = $this->db->fetchRow(
            'SELECT id, public_id, admin_status, updated_at FROM %i WHERE public_id = %s',
            $this->prefix->table('accounts'),
            $accountPublicId
        );
        if ($account === null) {
            throw new PurgeRefused('No account has that public id.');
        }
        if ((string) $account['admin_status'] === 'active') {
            throw new PurgeRefused('Suspend or close the account before purging it.');
        }
        $accountId = (int) $account['id'];
        $this->assertWaited($accountId, (string) $account['admin_status'], (string) $account['updated_at']);
        $publicId = (string) $account['public_id'];
        $memberships = $this->prefix->table('memberships');
        $userIds = array_map('intval', array_column($this->db->fetchAll(
            'SELECT DISTINCT user_id FROM %i WHERE account_id = %d',
            $memberships,
            $accountId
        ), 'user_id'));

        $rows = [];
        foreach ($this->accountTables() as $table) {
            $removed = 0;
            do {
                $batch = $this->db->execute(
                    'DELETE FROM %i WHERE account_id = %d LIMIT %d',
                    $table,
                    $accountId,
                    self::CHUNK
                );
                $removed += $batch;
            } while ($batch === self::CHUNK);
            if ($removed > 0) {
                $rows[substr($table, strlen($this->base()))] = $removed;
            }
        }
        $files = $this->storage->deleteAccountFolder($publicId);
        $users = 0;
        foreach ($userIds as $userId) {
            $users += $this->deleteUserIfOrphaned($userId, $memberships) ? 1 : 0;
        }
        $this->db->execute('DELETE FROM %i WHERE id = %d', $this->prefix->table('accounts'), $accountId);
        $rows['accounts'] = 1;
        ksort($rows);
        $result = ['account_id' => $accountId, 'rows' => $rows, 'files' => $files, 'users' => $users];
        $this->db->execute(
            'INSERT INTO %i (account_id, account_public_id, purged_by_user_id, reason, counts_json, purged_at) '
                . 'VALUES (%d, %s, %d, %s, %s, %s)',
            $this->prefix->table('account_purges'),
            $accountId,
            $publicId,
            $byUserId,
            mb_substr($reason, 0, 500),
            (string) wp_json_encode(['rows' => $rows, 'files' => $files, 'users' => $users]),
            $this->clock->now()->format('Y-m-d H:i:s')
        );
        return $result;
    }

    /**
     * The account stopped being active when it was last suspended (its audit log says when); a closed account, or one
     * whose suspension left no audit entry, counts from the last change to its row, which is never earlier.
     */
    private function assertWaited(int $accountId, string $status, string $updatedAt): void
    {
        $since = $status === 'suspended' ? $this->db->fetchValue(
            'SELECT MAX(created_at) FROM %i WHERE account_id = %d AND entity_type = %s AND entity_id = %d '
                . 'AND action = %s',
            $this->prefix->table('audit_log'),
            $accountId,
            'account',
            $accountId,
            'account.suspended'
        ) : null;
        $utc = new DateTimeZone('UTC');
        $from = (new DateTimeImmutable($since ?? $updatedAt, $utc))->modify('+' . self::WAIT_DAYS . ' days');
        if ($this->clock->now()->setTimezone($utc) < $from) {
            throw new PurgeRefused(sprintf(
                'The account stopped on %s UTC. It can be purged %d days later, from %s UTC, so the owner has time to '
                    . 'export their records.',
                $from->modify('-' . self::WAIT_DAYS . ' days')->format('Y-m-d H:i'),
                self::WAIT_DAYS,
                $from->format('Y-m-d H:i')
            ));
        }
    }

    /** @return list<string> every rm_* table of this site with an account_id column, except the purge record */
    private function accountTables(): array
    {
        $names = array_column($this->db->fetchAll(
            'SELECT TABLE_NAME AS name FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() '
                . 'AND COLUMN_NAME = %s ORDER BY TABLE_NAME',
            'account_id'
        ), 'name');
        $keep = $this->prefix->table('account_purges');
        $tables = [];
        foreach ($names as $name) {
            $name = (string) $name;
            $suffix = substr($name, strlen($this->base()));
            if (
                $name !== $keep && str_starts_with($name, $this->base())
                && preg_match('/^[a-z][a-z0-9_]*$/D', $suffix) === 1
            ) {
                $tables[] = $name;
            }
        }
        return $tables;
    }

    /** The full prefix of this site's rm_* tables, e.g. `wp_rm_`. */
    private function base(): string
    {
        return substr($this->prefix->table('accounts'), 0, -strlen('accounts'));
    }

    /**
     * Deletes a WordPress user that only ever signed in to Rental Manager and no longer belongs to any account. A
     * user with any other role (an editor, a platform admin) keeps their WordPress login.
     */
    private function deleteUserIfOrphaned(int $userId, string $memberships): bool
    {
        if ((int) $this->db->fetchValue('SELECT COUNT(*) FROM %i WHERE user_id = %d', $memberships, $userId) > 0) {
            return false;
        }
        $user = get_userdata($userId);
        if (
            $user === false
            || array_values($user->roles) !== [self::CLIENT_ROLE]
            || user_can($user, 'manage_options')
        ) {
            return false;
        }
        if (!function_exists('wp_delete_user')) {
            require_once ABSPATH . 'wp-admin/includes/user.php';
        }
        if (!wp_delete_user($userId)) {
            return false;
        }
        $this->db->execute('DELETE FROM %i WHERE user_id = %d', $this->prefix->table('login_identifiers'), $userId);
        return true;
    }
}
