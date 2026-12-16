<?php

declare(strict_types=1);

use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Errors\ApplicationError;
use RentalManager\Tests\Support\ApprovalServices;
use RentalManager\Tests\Support\WordPressTestInstaller;

// Second session for SubmissionApprovalConcurrencyTest: approves one submission when told to and prints the outcome.
$arguments = $_SERVER['argv'] ?? [];
if (PHP_SAPI !== 'cli' || !is_array($arguments) || count($arguments) !== 4) {
    exit(1);
}
[, $prefix, $submission, $renter] = $arguments;
require dirname(__DIR__, 2) . '/vendor/autoload.php';
$tests = getenv('WP_TESTS_DIR') ?: sys_get_temp_dir() . '/rm-wp-tests-' . (getenv('WP_VERSION') ?: '7.1.4');
require $tests . '/wp-tests-config.php';
WordPressTestInstaller::assertDisposable(DB_NAME);
require $tests . '/includes/functions.php';
tests_reset__SERVER();
require ABSPATH . 'wp-settings.php';
/** @var wpdb $wpdb */
$wpdb = $GLOBALS['wpdb'];
if (!preg_match('/^' . preg_quote($wpdb->prefix, '/') . 'rm_test_migrations_[a-f0-9]{12}_$/D', $prefix)) {
    throw new RuntimeException('Expected a committed test fixture prefix.');
}
$db = new Connection($wpdb);
$tables = [];
foreach (ApprovalServices::TABLES as $name) {
    $tables[$name] = $prefix . $name;
}
$decisions = ApprovalServices::decisions($db, $tables, (int) $renter);
fwrite(STDOUT, $db->fetchValue('SELECT CONNECTION_ID() FROM DUAL WHERE %d = 1', 1) . "\n");
fflush(STDOUT);
if (fgets(STDIN) !== "approve\n") {
    exit(1);
}
try {
    $decisions->approve($submission, null, null, null);
    fwrite(STDOUT, "approved\n");
} catch (ApplicationError $error) {
    fwrite(STDOUT, $error->errorCode() . "\n");
}
