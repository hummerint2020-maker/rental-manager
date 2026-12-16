<?php

declare(strict_types=1);

use RentalManager\Kernel\Audit\AuditLog;
use RentalManager\Kernel\Clock\SystemClock;
use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Db\TransactionalUnitOfWork;
use RentalManager\Kernel\Errors\DomainRuleException;
use RentalManager\Kernel\Id\Ulid;
use RentalManager\Kernel\Sequences\TransactionalSequences;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Modules\Units\Application\CreateUnit;
use RentalManager\Kernel\Entitlements\Entitlements;
use RentalManager\Modules\Units\Application\UnitQuota;
use RentalManager\Modules\Units\Infrastructure\WpdbUnits;
use RentalManager\Tests\Support\FixedEntitlements;
use RentalManager\Tests\Support\WordPressTestInstaller;

// Second session for UnitQuotaConcurrencyTest: creates one unit when told to and prints the outcome.
$arguments = $_SERVER['argv'] ?? [];
if (PHP_SAPI !== 'cli' || !is_array($arguments) || count($arguments) !== 3) {
    exit(1);
}
[, $unitsTable, $sequencesTable] = $arguments;
require dirname(__DIR__, 2) . '/vendor/autoload.php';
$tests = getenv('WP_TESTS_DIR') ?: sys_get_temp_dir() . '/rm-wp-tests-' . (getenv('WP_VERSION') ?: '7.1.4');
require $tests . '/wp-tests-config.php';
WordPressTestInstaller::assertDisposable(DB_NAME);
require $tests . '/includes/functions.php';
tests_reset__SERVER();
require ABSPATH . 'wp-settings.php';
/** @var wpdb $wpdb */
$wpdb = $GLOBALS['wpdb'];
foreach (['units' => $unitsTable, 'sequences' => $sequencesTable] as $suffix => $table) {
    $pattern = '/^' . preg_quote($wpdb->prefix, '/') . 'rm_test_migrations_[a-f0-9]{12}_' . $suffix . '$/D';
    if (!preg_match($pattern, $table)) {
        throw new RuntimeException('Expected a committed test fixture table.');
    }
}
$db = new Connection($wpdb);
$work = new TransactionalUnitOfWork($db, static function (): void {
});
$context = new AccountContext(7, null, null, 'system', 'job');
$clock = new SystemClock();
$units = new WpdbUnits($db, $context, $unitsTable, new Ulid($clock));
$create = new CreateUnit(
    $work,
    new class implements AuditLog {
        public function record(
            string $action,
            string $entityType,
            int $entityId,
            array $before,
            array $after,
            array $meta = []
        ): void {
        }
    },
    $units,
    new UnitQuota(
        new TransactionalSequences($work, $context, $sequencesTable),
        $units,
        new FixedEntitlements([Entitlements::UNITS_MAX => 2])
    ),
    $clock
);
fwrite(STDOUT, $db->fetchValue('SELECT CONNECTION_ID() FROM DUAL WHERE %d = 1', 1) . "\n");
fflush(STDOUT);
if (fgets(STDIN) !== "create\n") {
    exit(1);
}
try {
    $create([
        'name' => 'worker', 'type' => 'shop', 'availability_flag' => 'available', 'address' => null, 'notes' => null,
    ]);
    fwrite(STDOUT, "created\n");
} catch (DomainRuleException $error) {
    fwrite(STDOUT, $error->errorCode() . "\n");
}
