<?php

declare(strict_types=1);

namespace RentalManager\Modules\Activity\Infrastructure;

use RentalManager\Kernel\Container\Container;
use RentalManager\Kernel\Jobs\ActiveAccounts;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Modules\Activity\Application\ActivityRebuild;
use WP_CLI;

/**
 * `wp rm activity:rebuild [--account=<id>]` (PLAN T8.4): rebuilds the timelines of one account, or of every active
 * account, from the events the outbox still keeps.
 */
final class RebuildCommand
{
    private const PAGE = 200;

    public function __construct(private readonly Container $root)
    {
    }

    public static function register(Container $root): void
    {
        if (!class_exists(WP_CLI::class)) {
            return;
        }
        $command = new self($root);
        WP_CLI::add_command('rm activity:rebuild', [$command, 'run'], [
            'shortdesc' => 'Rebuilds activity timelines from the events the outbox still keeps.',
            'synopsis' => [['type' => 'assoc', 'name' => 'account', 'optional' => true]],
        ]);
    }

    /**
     * @param list<string> $args
     * @param array<string, string> $options
     */
    public function run(array $args, array $options): void
    {
        if (isset($options['account'])) {
            $account = filter_var($options['account'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($account === false) {
                WP_CLI::error('--account must be an account id.');
            }
            $this->rebuild($account);
            return;
        }
        /** @var ActiveAccounts $accounts */
        $accounts = $this->root->get(ActiveAccounts::class);
        $after = 0;
        do {
            $ids = $accounts->after($after, self::PAGE);
            foreach ($ids as $id) {
                $this->rebuild($id);
                $after = $id;
            }
        } while (count($ids) === self::PAGE);
        WP_CLI::success('Activity rebuilt.');
    }

    private function rebuild(int $account): void
    {
        $scope = $this->root->scope(new AccountContext($account, null, null, 'system', 'job'));
        /** @var ActivityRebuild $rebuild */
        $rebuild = $scope->get(ActivityRebuild::class);
        WP_CLI::log(sprintf('Account %d: %d events replayed.', $account, $rebuild->run()));
    }
}
