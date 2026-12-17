<?php

declare(strict_types=1);

// Prepares the disposable WordPress site that the browser E2E suite (PLAN T11.6) runs against. Destructive only to
// the CI database configured below. Never use on hosting.
if (getenv('CI') !== 'true' || getenv('RM_TEST_DB_PASSWORD') === false) {
    fwrite(STDERR, "The E2E site is prepared only against a disposable CI database.\n");
    exit(1);
}
$wordpress = rtrim((string) getenv('RM_E2E_WP_DIR'), '/\\');
if ($wordpress === '' || !is_file($wordpress . '/wp-settings.php') || is_file($wordpress . '/wp-config.php')) {
    fwrite(STDERR, "Provide a fresh WordPress directory in RM_E2E_WP_DIR (without wp-config.php).\n");
    exit(1);
}
$url = rtrim((string) (getenv('RM_E2E_URL') ?: 'http://127.0.0.1:8889'), '/');
$storage = dirname($wordpress) . '/rm-e2e-storage';
$config = [
    "define('DB_NAME', " . var_export((string) (getenv('RM_TEST_DB_NAME') ?: 'rental_manager_test'), true) . ');',
    "define('DB_USER', 'root');",
    "define('DB_PASSWORD', " . var_export((string) getenv('RM_TEST_DB_PASSWORD'), true) . ');',
    "define('DB_HOST', " . var_export((string) (getenv('RM_TEST_DB_HOST') ?: '127.0.0.1'), true) . ');',
    "define('DB_CHARSET', 'utf8mb4');",
    "define('DB_COLLATE', '');",
    "define('WP_HOME', " . var_export($url, true) . ');',
    "define('WP_SITEURL', " . var_export($url, true) . ');',
    "define('DISABLE_WP_CRON', true);",
    "define('WP_DEBUG', true);",
    "define('WP_DEBUG_DISPLAY', false);",
    "define('WP_DEBUG_LOG', true);",
    "define('RM_STORAGE_PATH', " . var_export($storage, true) . ');',
    "define('RM_ENCRYPTION_KEY', " . var_export(base64_encode(random_bytes(32)), true) . ');',
];
foreach (['AUTH', 'SECURE_AUTH', 'LOGGED_IN', 'NONCE'] as $name) {
    $config[] = "define('{$name}_KEY', " . var_export(bin2hex(random_bytes(32)), true) . ');';
    $config[] = "define('{$name}_SALT', " . var_export(bin2hex(random_bytes(32)), true) . ');';
}
$contents = "<?php\n" . implode("\n", $config) . "\n\$table_prefix = 'wp_';\n"
    . "if (!defined('ABSPATH')) {\n    define('ABSPATH', __DIR__ . '/');\n}\n"
    . "require_once ABSPATH . 'wp-settings.php';\n";
if (file_put_contents($wordpress . '/wp-config.php', $contents) === false) {
    throw new RuntimeException('wp-config.php could not be written.');
}

require dirname(__DIR__) . '/tests/Support/wordpress-e2e-install.php';
$_SERVER['HTTP_HOST'] = (string) parse_url($url, PHP_URL_HOST);
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['SERVER_PROTOCOL'] = 'HTTP/1.1';
require $wordpress . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/upgrade.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
add_filter('pre_wp_mail', static fn () => false);

if (is_blog_installed()) {
    throw new RuntimeException('Refusing to run against an existing installation.');
}
wp_install('Rental Manager E2E', 'e2e-admin', 'admin@e2e.invalid', false, '', bin2hex(random_bytes(24)));
update_option('permalink_structure', '/%postname%/');
$result = activate_plugin('rental-manager/rental-manager.php');
if (is_wp_error($result) || !is_plugin_active('rental-manager/rental-manager.php')) {
    throw new RuntimeException(is_wp_error($result) ? $result->get_error_message() : 'Plugin did not activate.');
}
flush_rewrite_rules();

// The owner the suite signs in as. The account comes from the same provisioning as Rental Manager → Accounts.
$owner = wp_insert_user([
    'user_login' => 'owner@e2e.test', 'user_email' => 'owner@e2e.test', 'display_name' => 'أحمد المالك',
    'user_pass' => (string) getenv('RM_E2E_OWNER_PASSWORD'), 'role' => 'rm_client',
]);
if (!is_int($owner) || getenv('RM_E2E_OWNER_PASSWORD') === false) {
    throw new RuntimeException('The E2E owner could not be created.');
}
$admin = (int) username_exists('e2e-admin');
wp_set_current_user($admin);
$kernel = \RentalManager\Kernel\Kernel::boot();
$container = (new ReflectionProperty(\RentalManager\Kernel\Kernel::class, 'container'))->getValue($kernel);
/** @var \RentalManager\Modules\Platform\Infrastructure\AccountProvisioner $provisioner */
$provisioner = $container->get(\RentalManager\Modules\Platform\Infrastructure\AccountProvisioner::class);
$account = $provisioner->create('عقارات النيل', $owner, $admin);
echo 'E2E site ready at ' . $url . ' with account ' . $account->publicId . ".\n";
