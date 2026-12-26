<?php
/**
 * The app shell page. Rendered by AppShell::page() with $assets and $boot in scope; no theme, no wp_head.
 *
 * @var array{scripts: list<string>, preloads: list<string>, styles: list<string>, fonts: array{regular: string, bold: string}} $assets
 * @var array<string, mixed> $boot
 */

declare(strict_types=1);

defined('ABSPATH') || exit;
$rmLocale = is_string($boot['locale'] ?? null) ? $boot['locale'] : 'ar';
// Shown before the app's own words arrive, in the same language and direction.
$rmText = $rmLocale === 'en' ? [
    'loading' => 'Loading…',
    'failed' => 'The app could not be loaded. Check your connection, then try again.',
    'retry' => 'Try again',
    'script' => 'The app needs JavaScript. Turn it on in your browser, then reload the page.',
] : [
    'loading' => 'جارٍ التحميل…',
    'failed' => 'تعذّر تحميل التطبيق. تأكد من اتصالك بالإنترنت ثم أعد المحاولة.',
    'retry' => 'إعادة المحاولة',
    'script' => 'يحتاج التطبيق إلى تشغيل جافاسكربت في المتصفح. شغّله ثم أعد تحميل الصفحة.',
];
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
#rm-start { box-sizing: border-box; min-height: 100vh; margin: 0; padding: 24px; display: flex; flex-direction: column;
  align-items: center; justify-content: center; gap: 16px; background: #f4f6f5; color: #475569;
  font: 16px/1.7 Tahoma, Arial, sans-serif; text-align: center; }
#rm-start button { min-height: 44px; padding: 0 20px; border: 0; border-radius: 8px; background: #125951; color: #fff;
  font: inherit; font-weight: 700; cursor: pointer; }
body { margin: 0; }
</style>
<?php foreach ($assets['styles'] as $rmStyle) : ?>
<link rel="stylesheet" href="<?php echo esc_url($rmStyle); ?>">
<?php endforeach; ?>
<?php foreach ($assets['preloads'] as $rmPreload) : ?>
<link rel="modulepreload" href="<?php echo esc_url($rmPreload); ?>">
<?php endforeach; ?>
<script>var rmFailed = false;
function rmShowFailed() {
  var text = document.getElementById('rm-start-text'), retry = document.getElementById('rm-start-retry');
  if (!text || !retry) return;
  text.textContent = <?php echo wp_json_encode($rmText['failed'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE); ?>;
  retry.hidden = false;
}</script>
<script>window.RentalManager = <?php echo wp_json_encode($boot, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES); ?>;</script>
<?php foreach ($assets['scripts'] as $rmScript) : ?>
<script type="module" src="<?php echo esc_url($rmScript); ?>" onerror="rmFailed = true; rmShowFailed()"></script>
<?php endforeach; ?>
</head>
<body>
<div id="root"><div id="rm-start">
<svg width="56" height="56" viewBox="0 0 32 32" aria-hidden="true"><rect width="32" height="32" rx="9" fill="#125951"/><path d="M8.5 24.5V12.2c0-.5.3-1 .8-1.2l7-3.3c.8-.4 1.7.2 1.7 1.1v15.7" fill="#7dbcb2"/><path d="M18 24.5V13.6h4.3c.7 0 1.2.5 1.2 1.2v9.7" fill="#fff"/><rect x="11.3" y="13.7" width="3.8" height="2.2" rx=".6" fill="#125951"/><rect x="11.3" y="17.7" width="3.8" height="2.2" rx=".6" fill="#125951"/><rect x="19.6" y="19.7" width="2.4" height="4.8" rx=".6" fill="#fbbf24"/><path d="M6.5 24.5h19" stroke="#fff" stroke-width="1.6" stroke-linecap="round"/></svg>
<div id="rm-start-text" role="status"><?php echo esc_html($rmText['loading']); ?></div>
<button id="rm-start-retry" type="button" hidden onclick="location.reload()"><?php echo esc_html($rmText['retry']); ?></button>
<noscript><?php echo esc_html($rmText['script']); ?></noscript>
</div></div>
<script>if (rmFailed) rmShowFailed();</script>
</body>
</html>
