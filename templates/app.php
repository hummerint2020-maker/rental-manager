<?php
/**
 * The app shell page. Rendered by AppShell::page() with $assets and $boot in scope; no theme, no wp_head.
 *
 * @var array{scripts: list<string>, styles: list<string>, fonts: array{regular: string, bold: string}} $assets
 * @var array<string, mixed> $boot
 */

declare(strict_types=1);

defined('ABSPATH') || exit;
$rmLocale = is_string($boot['locale'] ?? null) ? $boot['locale'] : 'ar';
?><!doctype html>
<html lang="<?php echo esc_attr($rmLocale); ?>" dir="<?php echo $rmLocale === 'ar' ? 'rtl' : 'ltr'; ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?php echo esc_html__('Rental Manager', 'rental-manager'); ?></title>
<style>
@font-face { font-family: "IBM Plex Sans Arabic"; font-weight: 400; font-display: swap;
  src: url("<?php echo esc_url($assets['fonts']['regular']); ?>") format("truetype"); }
@font-face { font-family: "IBM Plex Sans Arabic"; font-weight: 700; font-display: swap;
  src: url("<?php echo esc_url($assets['fonts']['bold']); ?>") format("truetype"); }
</style>
<?php foreach ($assets['styles'] as $rmStyle) : ?>
<link rel="stylesheet" href="<?php echo esc_url($rmStyle); ?>">
<?php endforeach; ?>
<script>window.RentalManager = <?php echo wp_json_encode($boot, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES); ?>;</script>
<?php foreach ($assets['scripts'] as $rmScript) : ?>
<script type="module" src="<?php echo esc_url($rmScript); ?>"></script>
<?php endforeach; ?>
</head>
<body>
<div id="root"></div>
</body>
</html>
