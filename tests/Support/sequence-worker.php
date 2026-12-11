<?php

declare(strict_types=1);

use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Db\TransactionalUnitOfWork;
use RentalManager\Kernel\Sequences\TransactionalSequences;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Tests\Support\WordPressTestInstaller;

if (PHP_SAPI !== 'cli' || count($argv) !== 2) {
    exit(1);
}
require dirname(__DIR__, 2) . '/vendor/autoload.php';
$tests = getenv('WP_TESTS_DIR') ?: sys_get_temp_dir() . '/rm-wp-tests-' . (getenv('WP_VERSION') ?: '7.1.4');
require $tests . '/wp-tests-config.php';
WordPressTestInstaller::assertDisposable(DB_NAME);
require $tests . '/includes/functions.php';
tests_reset__SERVER();
require ABSPATH . 'wp-settings.php';
/** @var wpdb $wpdb */
$wpdb = $GLOBALS['wpdb'];
$table = $argv[1];
if (!preg_match('/^' . preg_quote($wpdb->prefix, '/') . 'rm_test_migrations_[a-f0-9]{12}_sequences$/D', $table)) {
    throw new RuntimeException('Expected a committed test fixture table.');
}
$db = new Connection($wpdb);
$work = new TransactionalUnitOfWork($db, static function (): void {
});
$sequence = new TransactionalSequences($work, new AccountContext(7, null, null, 'system', 'job'), $table);
fwrite(STDOUT, $db->fetchValue('SELECT CONNECTION_ID() FROM DUAL WHERE %d = 1', 1) . "\n");
fflush(STDOUT);
if (fgets(STDIN) !== "allocate\n") {
    exit(1);
}
$value = $work->run(static fn (): int => $sequence->next('receipt', 2026));
fwrite(STDOUT, $value . "\n");
