<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Db;

use RentalManager\Kernel\Container\Container;
use WP_CLI;

/**
 * `wp rm account:purge <public id> --confirm=<public id> --reason=<text> --user=<admin>` (PLAN T11.5): removes a
 * suspended or closed account and everything in it. See docs/OPERATIONS.md.
 */
final class PurgeCommand
{
    public function __construct(private readonly Container $container)
    {
    }

    public static function register(Container $container): void
    {
        if (!class_exists(WP_CLI::class)) {
            return;
        }
        WP_CLI::add_command('rm account:purge', [new self($container), 'run'], [
            'shortdesc' => 'Removes a suspended or closed account, its files and its client-only users for good.',
            'synopsis' => [
                ['type' => 'positional', 'name' => 'account', 'optional' => false],
                ['type' => 'assoc', 'name' => 'confirm', 'optional' => false],
                ['type' => 'assoc', 'name' => 'reason', 'optional' => false],
            ],
        ]);
    }

    /**
     * @param list<string> $args
     * @param array<string, string> $options
     */
    public function run(array $args, array $options): void
    {
        $account = $args[0] ?? '';
        if (!current_user_can('manage_options')) {
            WP_CLI::error('Run this as a site administrator, with --user=<admin>.');
        }
        if (($options['confirm'] ?? '') !== $account) {
            WP_CLI::error('--confirm must repeat the account public id.');
        }
        /** @var AccountPurge $purge */
        $purge = $this->container->get(AccountPurge::class);
        try {
            $result = $purge->purge($account, get_current_user_id(), (string) ($options['reason'] ?? ''));
        } catch (PurgeRefused $refused) {
            WP_CLI::error($refused->getMessage());
        }
        foreach ($result['rows'] as $table => $count) {
            WP_CLI::log(sprintf('  rm_%s: %d rows', $table, $count));
        }
        WP_CLI::log(sprintf('  files: %d, users: %d', $result['files'], $result['users']));
        WP_CLI::success('The account was purged.');
    }
}
