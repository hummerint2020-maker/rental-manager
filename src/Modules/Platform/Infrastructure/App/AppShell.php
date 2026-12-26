<?php

declare(strict_types=1);

namespace RentalManager\Modules\Platform\Infrastructure\App;

use RentalManager\Kernel\Migrations\SchemaGate;
use RuntimeException;

/**
 * Serves the single-page app at /app/* from templates/app.php (PLAN T2.6): no theme and no wp_head, only the
 * built bundle from build/manifest.json and the boot data. While the schema is not ready it answers 503.
 */
final class AppShell
{
    public const QUERY_VAR = 'rm_app';
    public const REWRITE_OPTION = 'rm_app_rewrite';
    private const REWRITE_VERSION = '1';
    private const RULE = '^app(?:/.*)?$';
    /**
     * Security headers on every shell page (T11.1). The page may not be framed (clickjacking), the invitation
     * token in /app/invite never leaves the site as a Referer, and no plugin or base tag can change where the app
     * loads from. Scripts are not restricted here: the bundle URL comes from plugins_url(), which a CDN may change.
     * No app page is meant for search engines, the public receipt check at /app/verify included (T12.2).
     */
    public const SECURITY_HEADERS = [
        'X-Content-Type-Options' => 'nosniff',
        'X-Frame-Options' => 'DENY',
        'Content-Security-Policy' => "frame-ancestors 'none'; base-uri 'none'; object-src 'none'; form-action 'self'",
        'Referrer-Policy' => 'same-origin',
        'X-Robots-Tag' => 'noindex, nofollow',
    ];

    public function __construct(private readonly SchemaGate $schema, private readonly string $pluginFile)
    {
    }

    public static function register(self $shell): void
    {
        add_action('init', [$shell, 'addRewrite']);
        add_filter('query_vars', [$shell, 'queryVars']);
        add_action('template_redirect', [$shell, 'serve'], 0);
    }

    public function addRewrite(): void
    {
        add_rewrite_rule(self::RULE, 'index.php?' . self::QUERY_VAR . '=1', 'top');
        if (get_option(self::REWRITE_OPTION) !== self::REWRITE_VERSION) {
            flush_rewrite_rules(false);
            update_option(self::REWRITE_OPTION, self::REWRITE_VERSION, true);
        }
    }

    /**
     * @param list<string> $vars
     * @return list<string>
     */
    public function queryVars(array $vars): array
    {
        $vars[] = self::QUERY_VAR;
        return $vars;
    }

    public function serve(): void
    {
        if ((string) get_query_var(self::QUERY_VAR) !== '1') {
            return;
        }
        $page = $this->page();
        status_header($page['status']);
        nocache_headers();
        foreach ($page['headers'] as $name => $value) {
            header($name . ': ' . $value);
        }
        echo $page['body']; // phpcs:ignore WordPress.Security.EscapeOutput -- built and escaped in templates/app.php.
        exit;
    }

    /** @return array{status: int, headers: array<string, string>, body: string} */
    public function page(): array
    {
        $html = ['Content-Type' => 'text/html; charset=utf-8'] + self::SECURITY_HEADERS;
        if (!$this->schema->isReady()) {
            return [
                'status' => 503,
                'headers' => $html + ['Retry-After' => '60'],
                'body' => $this->notice(
                    __('Rental Manager is being updated. Please try again in a minute.', 'rental-manager')
                ),
            ];
        }
        try {
            $assets = $this->assets();
        } catch (RuntimeException) {
            return [
                'status' => 503,
                'headers' => $html + ['Retry-After' => '60'],
                'body' => $this->notice(__('The app files are missing. Please contact support.', 'rental-manager')),
            ];
        }
        $boot = $this->boot();
        ob_start();
        require dirname($this->pluginFile) . '/templates/app.php';
        return ['status' => 200, 'headers' => $html, 'body' => (string) ob_get_clean()];
    }

    /** @return array<string, mixed> data the app reads from window.RentalManager before its first request */
    public function boot(): array
    {
        $signedIn = is_user_logged_in();
        return [
            'basePath' => self::path(home_url('/app/')),
            'restRoot' => esc_url_raw(rest_url('rental-manager/v1/')),
            'nonce' => $signedIn ? wp_create_nonce('wp_rest') : '',
            'nonceUrl' => esc_url_raw(admin_url('admin-ajax.php?action=rm_rest_nonce')),
            'signedIn' => $signedIn,
            'locale' => 'ar',
        ];
    }

    /**
     * The entry script with its styles, and the files the entry needs at once, so the browser asks for all of them
     * together instead of finding them one after the other.
     *
     * @return array{scripts: list<string>, preloads: list<string>, styles: list<string>,
     *     fonts: array{regular: string, bold: string}}
     */
    public function assets(): array
    {
        $build = dirname($this->pluginFile) . '/build/';
        $json = is_readable($build . 'manifest.json') ? file_get_contents($build . 'manifest.json') : false;
        $manifest = is_string($json) ? json_decode($json, true) : null;
        $entry = is_array($manifest) ? ($manifest['index.html'] ?? null) : null;
        if (!is_array($entry) || !is_string($entry['file'] ?? null)) {
            throw new RuntimeException('The app build manifest is missing or invalid.');
        }
        $plugin = $this->pluginFile;
        $url = static fn (string $file): string => plugins_url('build/' . ltrim($file, '/'), $plugin);
        $styles = [];
        foreach ((array) ($entry['css'] ?? []) as $css) {
            if (is_string($css)) {
                $styles[] = $url($css);
            }
        }
        $preloads = [];
        foreach ((array) ($entry['imports'] ?? []) as $import) {
            $file = is_string($import) ? ($manifest[$import]['file'] ?? null) : null;
            if (is_string($file)) {
                $preloads[] = $url($file);
            }
        }
        // The PDF face, served from assets/fonts so the package carries one copy (PLAN T0.8).
        $fonts = [
            'regular' => plugins_url('assets/fonts/IBMPlexSansArabic-Regular.ttf', $plugin),
            'bold' => plugins_url('assets/fonts/IBMPlexSansArabic-Bold.ttf', $plugin),
        ];
        return [
            'scripts' => [$url($entry['file'])],
            'preloads' => $preloads,
            'styles' => $styles,
            'fonts' => $fonts,
        ];
    }

    private function notice(string $message): string
    {
        // Asked for again by itself: an update takes seconds, and nobody should have to guess when it is over.
        return '<!doctype html><html lang="ar" dir="rtl"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<meta http-equiv="refresh" content="15"><title>' . esc_html__('Rental Manager', 'rental-manager')
            . '</title></head><body style="margin:0;background:#f4f6f5;color:#475569;'
            . 'font:16px/1.7 Tahoma,Arial,sans-serif"><div style="box-sizing:border-box;min-height:100vh;padding:24px;'
            . 'display:flex;flex-direction:column;align-items:center;justify-content:center;text-align:center">'
            . '<strong style="font-size:20px;color:#0d3b37">' . esc_html__('Rental Manager', 'rental-manager')
            . '</strong><p>' . esc_html($message) . '</p></div></body></html>';
    }

    private static function path(string $url): string
    {
        $path = wp_parse_url($url, PHP_URL_PATH);
        return is_string($path) && $path !== '' ? '/' . trim($path, '/') . '/' : '/app/';
    }
}
