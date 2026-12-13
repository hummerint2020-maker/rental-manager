<?php

declare(strict_types=1);

// Destructive only to the disposable CI database configured below. Never use on hosting.
if (getenv('CI') !== 'true' || getenv('RM_TEST_DB_PASSWORD') === false) {
    fwrite(STDERR, "This smoke check runs only against a disposable CI WordPress installation.\n");
    exit(1);
}

$wordpress = getenv('RM_TEST_WP_DIR');
if (!$wordpress || !is_file($wordpress . '/wp-settings.php') || is_file($wordpress . '/wp-config.php')) {
    fwrite(STDERR, "Provide a fresh WordPress directory in RM_TEST_WP_DIR (without wp-config.php).\n");
    exit(1);
}

require dirname(__DIR__) . '/tests/Support/wordpress-smoke-config.php';
$table_prefix = 'wp_';
$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['SERVER_PROTOCOL'] = 'HTTP/1.1';

require ABSPATH . 'wp-settings.php';
if (getenv('WP_VERSION') === false || $GLOBALS['wp_version'] !== getenv('WP_VERSION')) {
    throw new RuntimeException('The installed WordPress version does not match the pinned CI version.');
}
require_once ABSPATH . 'wp-admin/includes/upgrade.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
add_filter('pre_wp_mail', static fn () => false);

if (is_blog_installed()) {
    throw new RuntimeException('Refusing to run against an existing installation.');
}
wp_install('Rental Manager smoke test', 'smoke-admin', 'smoke@example.invalid', true, '', bin2hex(random_bytes(24)));

$result = activate_plugin('rental-manager/rental-manager.php');
if (is_wp_error($result) || !is_plugin_active('rental-manager/rental-manager.php')) {
    throw new RuntimeException(is_wp_error($result) ? $result->get_error_message() : 'Plugin did not activate.');
}

if (!class_exists(\RentalManager\Kernel\Kernel::class) || !class_exists(\RentalManager\Vendor\Mpdf\Mpdf::class)) {
    throw new RuntimeException('The isolated autoloader did not load the kernel and PDF library.');
}
$kernel = \RentalManager\Kernel\Kernel::boot();
if (count($kernel->modules()) !== 13 || \RentalManager\Kernel\Kernel::boot() !== $kernel) {
    throw new RuntimeException('The packaged kernel did not load all module definitions exactly once.');
}
$pluginHeader = get_file_data(WP_PLUGIN_DIR . '/rental-manager/rental-manager.php', ['Version' => 'Version']);
if (get_option('rm_schema_version') !== $pluginHeader['Version']) {
    throw new RuntimeException('Activation did not record the installed schema version.');
}
/** @var wpdb $wpdb */
$wpdb = $GLOBALS['wpdb'];
$journal = $wpdb->prefix . 'rm_migrations';
if (
    $wpdb->get_var($wpdb->prepare(
        'SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s',
        $journal
    )) !== $journal
) {
    throw new RuntimeException('The packaged migration runner did not create its journal.');
}
$auditMigration = $wpdb->get_var($wpdb->prepare(
    'SELECT applied_at FROM %i WHERE id = %s',
    $journal,
    '0001_create_audit_log'
));
if (!$auditMigration) {
    throw new RuntimeException('The packaged audit log migration was not applied.');
}
if (class_exists('Mpdf\\Mpdf') || class_exists('PHPUnit\\Framework\\TestCase')) {
    throw new RuntimeException('The plugin loaded unprefixed vendor or development classes.');
}

if (!function_exists('as_enqueue_async_action') || !class_exists('ActionScheduler')) {
    throw new RuntimeException('The bundled, unprefixed Action Scheduler did not initialize.');
}

$hook = \RentalManager\Kernel\Jobs\OutboxDispatcher::HOOK;
if (!as_has_scheduled_action($hook, [], 'rental-manager')) {
    throw new RuntimeException('The packaged dispatcher did not register its recurring Action Scheduler job.');
}
$root = new \RentalManager\Kernel\Container\Container();
\RentalManager\Kernel\Audit\AuditServices::register($root);
$scope = $root->scope(new \RentalManager\Kernel\Tenancy\AccountContext(1, null, null, 'system', 'job'));
/** @var \RentalManager\Kernel\Db\UnitOfWork $work */
$work = $scope->get(\RentalManager\Kernel\Db\UnitOfWork::class);
/** @var \RentalManager\Kernel\Sequences\Sequences $sequences */
$sequences = $scope->get(\RentalManager\Kernel\Sequences\Sequences::class);
if ($work->run(static fn (): int => $sequences->next('smoke', 'startup')) !== 1) {
    throw new RuntimeException('The packaged sequence service did not allocate its first number.');
}
/** @var \RentalManager\Kernel\Outbox\EventRecorder $recorder */
$recorder = $scope->get(\RentalManager\Kernel\Outbox\EventRecorder::class);
$id = $work->run(static fn (): string => $recorder->record('smoke.activated', []));
do_action($hook);
$status = $wpdb->get_var($wpdb->prepare(
    'SELECT status FROM %i WHERE account_id = %d AND public_id = %s',
    $wpdb->prefix . 'rm_outbox',
    1,
    $id
));
if ($status !== 'delivered') {
    throw new RuntimeException('The registered outbox dispatcher did not deliver the committed smoke event.');
}

load_textdomain('rental-manager', WP_PLUGIN_DIR . '/rental-manager/languages/rental-manager-ar.mo');
// Exercise the real admin download against the slim release, with no development fonts available.
wp_set_current_user((int) username_exists('smoke-admin'));
$_SERVER['REQUEST_METHOD'] = 'POST';
$_REQUEST['_wpnonce'] = wp_create_nonce('rm_health_pdf');
$pdf = (new \RentalManager\Kernel\Health\PdfDownload())->response();
if (!str_starts_with($pdf['body'], '%PDF-') || strlen($pdf['body']) < 1000) {
    throw new RuntimeException('The packaged System Health PDF download failed.');
}
$message = 'Rental Manager requires PHP 8.1 or later and WordPress 7.0 or later.';
if (translate($message, 'rental-manager') === $message) {
    throw new RuntimeException('Bundled Arabic translations did not load.');
}
deactivate_plugins('rental-manager/rental-manager.php');
if (as_has_scheduled_action($hook, [], 'rental-manager')) {
    throw new RuntimeException('The recurring dispatcher remained scheduled after deactivation.');
}
echo 'Clean WordPress ' . $GLOBALS['wp_version']
    . " activation, isolated autoloading and Arabic translation passed.\n";
