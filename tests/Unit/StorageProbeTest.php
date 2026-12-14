<?php

declare(strict_types=1);

namespace RentalManager\Tests\Unit;

use PHPUnit\Framework\TestCase;
use RentalManager\Kernel\Health\StorageProbe;
use RentalManager\Kernel\Storage\PrivateLocalStorage;
use RentalManager\Kernel\Storage\StorageLocation;
use RuntimeException;

final class StorageProbeTest extends TestCase
{
    private string $directory;
    private string $private;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/rm-health-test-' . bin2hex(random_bytes(8));
        mkdir($this->directory);
        $this->private = $this->directory . '/rm-private-test';
    }

    protected function tearDown(): void
    {
        $probe = $this->private . '/' . PrivateLocalStorage::PROBE_ACCOUNT;
        if (is_dir($probe)) {
            self::assertSame(['.', '..', '.htaccess', 'index.php'], scandir($probe), 'Probe must remove its marker.');
        }
        foreach ([$probe, $this->private] as $folder) {
            foreach (['.htaccess', 'index.php'] as $guard) {
                @unlink($folder . '/' . $guard);
            }
            @rmdir($folder);
        }
        self::assertSame(['.', '..'], scandir($this->directory), 'Probe must clean up its control files.');
        rmdir($this->directory);
    }

    public function testOnly403Or404WithoutMarkerLeakagePass(): void
    {
        foreach ([200, 301, 302, 401, 403, 404, 500] as $status) {
            $result = $this->probe($status);
            self::assertSame(in_array($status, [403, 404], true) ? 'pass' : 'fail', $result);
        }
        self::assertSame('fail', $this->probe(403, true));
    }

    public function testBlockedPublicControlCannotProduceFalsePositive(): void
    {
        self::assertSame('fail', $this->probe(403, false, 403));
    }

    public function testTransportFailureCleansUpAndFails(): void
    {
        $request = static function (string $url): array {
            throw new RuntimeException('HTTP unavailable.');
        };
        self::assertSame('fail', $this->runProbe($request, $this->fallback())->status);
    }

    public function testStorageOutsideTheWebRootPassesWithoutHttp(): void
    {
        $called = false;
        $request = static function (string $url) use (&$called): array {
            $called = true;
            return ['status' => 200, 'body' => ''];
        };
        $result = $this->runProbe($request, new StorageLocation($this->private, null));
        self::assertSame('pass', $result->status);
        self::assertSame('Outside the web root', $result->detail);
        self::assertFalse($called);
    }

    public function testUnwritableStorageFailsWithoutCallingHttp(): void
    {
        $called = false;
        $request = static function (string $url) use (&$called): array {
            $called = true;
            return ['status' => 404, 'body' => ''];
        };
        file_put_contents($this->directory . '/blocked', '');
        $location = new StorageLocation(
            $this->directory . '/blocked/rm-private',
            'https://host.test/blocked/rm-private'
        );
        $result = (new StorageProbe(
            new PrivateLocalStorage($location->path),
            $location,
            $this->directory,
            'https://host.test',
            $request
        ))->run();
        unlink($this->directory . '/blocked');
        self::assertSame('fail', $result->status);
        self::assertFalse($called);
    }

    public function testRequestsTheStoredFileByItsKey(): void
    {
        $urls = [];
        $request = function (string $url) use (&$urls): array {
            $urls[] = $url;
            if (!str_ends_with($url, '/control.txt')) {
                return ['status' => 403, 'body' => 'Denied'];
            }
            $path = $this->directory . parse_url($url, PHP_URL_PATH);
            return ['status' => 200, 'body' => (string) file_get_contents($path)];
        };
        self::assertSame('pass', $this->runProbe($request, $this->fallback())->status);
        self::assertMatchesRegularExpression(
            '#^https://host\.test/rm-private-test/0{26}/[a-f0-9]{32}$#',
            $urls[1]
        );
    }

    private function fallback(): StorageLocation
    {
        return new StorageLocation($this->private, 'https://host.test/rm-private-test');
    }

    /** @param \Closure(string): array{status: int|string, body: string} $request */
    private function runProbe(\Closure $request, StorageLocation $location): \RentalManager\Kernel\Health\Result
    {
        return (new StorageProbe(
            new PrivateLocalStorage($location->path),
            $location,
            $this->directory,
            'https://host.test',
            $request
        ))->run();
    }

    private function probe(int $status, bool $leak = false, int $controlStatus = 200): string
    {
        $request = function (string $url) use ($status, $leak, $controlStatus): array {
            $path = $this->directory . parse_url($url, PHP_URL_PATH);
            self::assertFileExists($path);
            $control = str_ends_with($url, '/control.txt');
            return [
                'status' => $control ? $controlStatus : $status,
                'body' => $control || $leak ? (string) file_get_contents($path) : 'Denied',
            ];
        };
        return $this->runProbe($request, $this->fallback())->status;
    }
}
