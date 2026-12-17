<?php

declare(strict_types=1);

// Router for `php -S` in the E2E job (PLAN T11.6): serves existing files as they are and sends every other path to
// WordPress, as Apache's or Nginx's rewrite rules would.
$path = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
$root = (string) ($_SERVER['DOCUMENT_ROOT'] ?? '');
if ($path !== '/' && is_file($root . $path)) {
    return false;
}
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['SCRIPT_FILENAME'] = $root . '/index.php';
$_SERVER['PHP_SELF'] = '/index.php';
require $root . '/index.php';
