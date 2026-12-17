<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Backup;

use WP_CLI;

/**
 * `wp rm restore:verify [--account=<id>]` (PLAN T11.3): runs the restore checks and fails when any check found a
 * problem, so a restore drill or a script can stop there. See docs/OPERATIONS.md.
 */
final class VerifyCommand
{
    public function __construct(private readonly RestoreVerifier $verifier)
    {
    }

    public static function register(RestoreVerifier $verifier): void
    {
        if (!class_exists(WP_CLI::class)) {
            return;
        }
        WP_CLI::add_command('rm restore:verify', [new self($verifier), 'run'], [
            'shortdesc' => 'Checks that a restored site has its schema, key, files and sealed values back.',
            'synopsis' => [['type' => 'assoc', 'name' => 'account', 'optional' => true]],
        ]);
    }

    /**
     * @param list<string> $args
     * @param array<string, string> $options
     */
    public function run(array $args, array $options): void
    {
        $account = null;
        if (isset($options['account'])) {
            $account = filter_var($options['account'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($account === false) {
                WP_CLI::error('--account must be an account id.');
            }
        }
        $failed = 0;
        foreach ($this->verifier->run($account) as $finding) {
            WP_CLI::log(sprintf(
                '%s %s: %d checked, %d problems',
                $finding->ok() ? '[ok]  ' : '[FAIL]',
                $finding->label,
                $finding->checked,
                $finding->problemCount
            ));
            foreach ($finding->problems as $problem) {
                WP_CLI::log('       - ' . $problem);
            }
            foreach ($finding->notes as $note) {
                WP_CLI::log('       note: ' . $note);
            }
            $failed += $finding->ok() ? 0 : 1;
        }
        if ($failed > 0) {
            WP_CLI::error(sprintf('%d restore checks failed.', $failed));
        }
        WP_CLI::success('The restored site passed every check.');
    }
}
