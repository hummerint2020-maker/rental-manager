<?php

declare(strict_types=1);

namespace RentalManager\Tests\Integration;

use RentalManager\Kernel\Migrations\FailureState;
use RentalManager\Kernel\Migrations\SchemaGate;
use RentalManager\Modules\Platform\Infrastructure\App\AppShell;
use RentalManager\Tests\Support\DatabaseTestCase;
use RentalManager\Tests\Support\World;

final class AppShellTest extends DatabaseTestCase
{
    private AppShell $shell;
    private SchemaGate $gate;

    protected function setUp(): void
    {
        parent::setUp();
        $plugin = dirname(__DIR__, 2) . '/rental-manager.php';
        $this->gate = new SchemaGate($plugin);
        update_option(SchemaGate::VERSION_OPTION, $this->gate->version());
        delete_option(FailureState::OPTION);
        $this->shell = new AppShell($this->gate, $plugin);
    }

    public function testShellServesTheBuiltBundleAndBootDataWithoutTheTheme(): void
    {
        $world = new World($this->db);
        wp_set_current_user($world->a->user('owner'));
        $page = $this->shell->page();
        self::assertSame(200, $page['status']);
        self::assertSame('text/html; charset=utf-8', $page['headers']['Content-Type']);
        self::assertArrayNotHasKey('Retry-After', $page['headers']);
        self::assertSame('DENY', $page['headers']['X-Frame-Options']);
        self::assertSame('nosniff', $page['headers']['X-Content-Type-Options']);
        self::assertSame('same-origin', $page['headers']['Referrer-Policy']);
        self::assertSame('noindex, nofollow', $page['headers']['X-Robots-Tag']);
        self::assertStringContainsString("frame-ancestors 'none'", $page['headers']['Content-Security-Policy']);

        $manifest = json_decode((string) file_get_contents(dirname(__DIR__, 2) . '/build/manifest.json'), true);
        self::assertIsArray($manifest);
        self::assertStringContainsString('build/' . $manifest['index.html']['file'], $page['body']);
        foreach ($manifest['index.html']['css'] as $css) {
            self::assertStringContainsString('build/' . $css, $page['body']);
        }
        foreach ($manifest['index.html']['imports'] ?? [] as $import) {
            self::assertStringContainsString('build/' . $manifest[$import]['file'], $page['body']);
        }
        self::assertStringContainsString('<div id="root">', $page['body']);
        self::assertStringContainsString('جارٍ التحميل', $page['body'], 'Something shows before the script arrives.');
        self::assertStringContainsString('إعادة المحاولة', $page['body'], 'A script that fails leaves a way on.');
        self::assertStringContainsString('assets/fonts/IBMPlexSansArabic-Regular.ttf', $page['body']);
        self::assertStringContainsString('assets/fonts/IBMPlexSansArabic-Bold.ttf', $page['body']);
        self::assertStringContainsString('dir="rtl"', $page['body']);
        self::assertStringNotContainsString('wp-block-library', $page['body']);
        self::assertStringNotContainsString('admin-bar', $page['body']);

        self::assertSame(1, preg_match('/window\.RentalManager = (\{.*\});/', $page['body'], $match));
        $boot = json_decode($match[1], true);
        self::assertIsArray($boot);
        self::assertSame('/app/', $boot['basePath']);
        self::assertTrue($boot['signedIn']);
        self::assertSame(1, wp_verify_nonce($boot['nonce'], 'wp_rest'));
        self::assertStringEndsWith('/rental-manager/v1/', $boot['restRoot']);
        self::assertStringContainsString('admin-ajax.php?action=rm_rest_nonce', $boot['nonceUrl']);
        self::assertSame('ar', $boot['locale']);

        wp_set_current_user(0);
        $boot = $this->shell->boot();
        self::assertFalse($boot['signedIn']);
        self::assertSame('', $boot['nonce']);
    }

    public function testShellAnswers503WithRetryAfterUntilTheSchemaIsReady(): void
    {
        update_option(SchemaGate::VERSION_OPTION, '0.0.1');
        $page = $this->shell->page();
        self::assertSame(503, $page['status']);
        self::assertSame('60', $page['headers']['Retry-After']);
        self::assertSame('DENY', $page['headers']['X-Frame-Options']);
        self::assertStringNotContainsString('window.RentalManager', $page['body']);
    }

    public function testAppPathsAreRewrittenToTheShellAndNothingElseIs(): void
    {
        global $wp_rewrite;
        $this->shell->addRewrite();
        self::assertSame('index.php?rm_app=1', $wp_rewrite->extra_rules_top['^app(?:/.*)?$'] ?? null);
        foreach (['app', 'app/', 'app/login', 'app/units/01ABC'] as $path) {
            self::assertSame(1, preg_match('#^app(?:/.*)?$#', $path), $path);
        }
        foreach (['apple', 'apps/x', 'wp-admin/app'] as $path) {
            self::assertSame(0, preg_match('#^app(?:/.*)?$#', $path), $path);
        }
        self::assertContains('rm_app', $this->shell->queryVars(['p']));
    }
}
