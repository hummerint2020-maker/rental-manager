<?php

declare(strict_types=1);

namespace RentalManager\Tests\Integration;

use RentalManager\Kernel\Health\AdminPage;
use RentalManager\Kernel\Health\ErrorLog;
use RentalManager\Kernel\Health\OperationalChecks;
use RentalManager\Kernel\Health\PhpErrorCapture;
use RentalManager\Kernel\Health\Result;
use RentalManager\Tests\Support\DatabaseTestCase;

/** PLAN T11.4: PHP errors in the plugin's own files and REST 5xx land in rm_error_log; System Health shows them. */
final class ErrorLogTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        ErrorLog::reset();
        $this->db->query($this->db->prepare('DELETE FROM %i', $this->table()));
    }

    protected function tearDown(): void
    {
        ErrorLog::reset();
        parent::tearDown();
    }

    public function testAWarningInAPluginFileIsLoggedWithTheRequestIdAndARelativePath(): void
    {
        ErrorLog::begin('req-warning-1');
        $file = dirname(__DIR__, 2) . '/src/Modules/Units/Application/ListUnits.php';
        PhpErrorCapture::handle(E_WARNING, 'Undefined array key "x"', $file, 42);

        $row = $this->db->get_row($this->db->prepare('SELECT * FROM %i', $this->table()), ARRAY_A);
        self::assertIsArray($row);
        self::assertSame(
            ['php', 'warning', 'req-warning-1', 'E_WARNING', 'Undefined array key "x"',
                'src/Modules/Units/Application/ListUnits.php', '42'],
            [$row['source'], $row['level'], $row['request_id'], $row['error_class'], $row['message'], $row['file'],
                $row['line']]
        );
    }

    public function testOtherCodeAndSilencedErrorsAreLeftAlone(): void
    {
        PhpErrorCapture::handle(E_WARNING, 'core', ABSPATH . 'wp-includes/functions.php', 1);
        $previous = error_reporting(0);
        try {
            PhpErrorCapture::handle(E_NOTICE, 'silenced', dirname(__DIR__, 2) . '/src/Kernel/Kernel.php', 1);
        } finally {
            error_reporting($previous);
        }
        self::assertSame(0, $this->logged());
    }

    public function testOneRequestWritesAtMostTwentyEntriesAndLongMessagesAreCut(): void
    {
        ErrorLog::begin('req-flood');
        for ($i = 0; $i < 30; $i++) {
            ErrorLog::record(['source' => 'php', 'level' => 'notice', 'error_class' => 'E_NOTICE',
                'message' => str_repeat('م', 1500)]);
        }
        self::assertSame(20, $this->logged());
        self::assertSame(1000, (int) $this->db->get_var($this->db->prepare(
            'SELECT MAX(CHAR_LENGTH(message)) FROM %i',
            $this->table()
        )));
    }

    public function testEntriesOlderThanThirtyDaysAreDroppedAsNewOnesArrive(): void
    {
        $this->db->insert($this->table(), ['occurred_at' => gmdate('Y-m-d H:i:s', time() - 31 * 86400),
            'source' => 'php', 'level' => 'warning', 'error_class' => 'E_WARNING', 'message' => 'old']);
        $this->db->insert($this->table(), ['occurred_at' => gmdate('Y-m-d H:i:s', time() - 29 * 86400),
            'source' => 'php', 'level' => 'warning', 'error_class' => 'E_WARNING', 'message' => 'recent']);
        ErrorLog::record(['source' => 'rest', 'level' => 'error', 'error_class' => 'RuntimeException',
            'message' => 'new']);
        self::assertSame(['recent', 'new'], $this->db->get_col($this->db->prepare(
            'SELECT message FROM %i ORDER BY id',
            $this->table()
        )));
    }

    public function testSystemHealthListsRecentErrorsAndTheOperationalChecks(): void
    {
        ErrorLog::exception(new \RuntimeException('disk full'), 'req-health-7', 'POST', '/payments', 500, 3);
        $checks = [];
        foreach (OperationalChecks::run($this->db) as $result) {
            self::assertInstanceOf(Result::class, $result);
            $checks[$result->id] = $result->status;
        }
        self::assertSame(['https', 'field_key', 'outbox', 'daily_jobs', 'errors'], array_keys($checks));
        self::assertSame('warn', $checks['errors']);
        self::assertContains($checks['outbox'], ['pass', 'warn']);

        $admin = (new \WP_UnitTest_Factory())->user->create(['role' => 'administrator']);
        self::assertIsInt($admin);
        wp_set_current_user($admin);
        $_SERVER['REQUEST_METHOD'] = 'GET';
        ob_start();
        (new AdminPage())->render();
        $html = (string) ob_get_clean();
        self::assertStringContainsString('Recent errors', $html);
        self::assertStringContainsString('req-health-7', $html);
        self::assertStringContainsString('POST /payments 500', $html);
        self::assertStringContainsString('disk full', $html);
        self::assertStringContainsString('Background events are delivered', $html);
    }

    private function logged(): int
    {
        return (int) $this->db->get_var($this->db->prepare('SELECT COUNT(*) FROM %i', $this->table()));
    }

    private function table(): string
    {
        return $this->db->prefix . ErrorLog::TABLE;
    }
}
