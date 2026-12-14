<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Health;

use Closure;
use RentalManager\Kernel\Storage\PrivateLocalStorage;
use RentalManager\Kernel\Storage\StorageLocation;
use RuntimeException;
use Throwable;

/**
 * Health canary for the real private storage (T3.4). It writes a marker through PrivateLocalStorage, reads it back
 * and, when the storage sits inside the web root, asks for it over HTTP and expects a refusal. A public control file
 * in the uploads folder proves that the loopback request itself works, so a blocked loopback cannot pass.
 */
final class StorageProbe
{
    /** @param Closure(string): array{status: int|string, body: string} $request */
    public function __construct(
        private readonly PrivateLocalStorage $storage,
        private readonly StorageLocation $location,
        private readonly string $controlDirectory,
        private readonly string $controlUrl,
        private readonly Closure $request
    ) {
    }

    public function run(): Result
    {
        $key = null;
        $files = [];
        $directories = [];
        $passed = false;
        $clean = true;
        $detail = '';
        try {
            $marker = bin2hex(random_bytes(32));
            $key = $this->storage->storeContents(PrivateLocalStorage::PROBE_ACCOUNT, $marker);
            $handle = $this->storage->open($key);
            try {
                $read = stream_get_contents($handle);
            } finally {
                fclose($handle);
            }
            if ($read !== $marker || $this->storage->size($key) !== strlen($marker)) {
                throw new RuntimeException('Stored marker does not read back.');
            }
            if ($this->location->url === null) {
                $passed = true;
                $detail = 'Outside the web root';
            } else {
                $name = 'rm-health-' . bin2hex(random_bytes(16));
                $root = rtrim($this->controlDirectory, '/\\') . '/' . $name;
                if (!@mkdir($root, 0755)) {
                    throw new RuntimeException('Cannot create probe directory.');
                }
                $directories[] = $root;
                $control = $root . '/control.txt';
                $files[] = $control;
                if (@file_put_contents($control, $marker) !== strlen($marker)) {
                    throw new RuntimeException('Cannot write probe.');
                }
                $public = ($this->request)(rtrim($this->controlUrl, '/') . '/' . $name . '/control.txt');
                $private = ($this->request)(rtrim($this->location->url, '/') . '/' . $key);
                $passed = (int) $public['status'] === 200 && $public['body'] === $marker
                    && in_array((int) $private['status'], [403, 404], true)
                    && !str_contains($private['body'], $marker);
                $detail = $this->location->configuredIgnored
                    ? 'RM_STORAGE_PATH is inside the web root'
                    : 'Uploads fallback';
            }
        } catch (Throwable $error) {
            // Storage failures, transport errors, redirects and blocked public controls never count as a pass.
        } finally {
            if ($key !== null) {
                try {
                    $this->storage->delete($key);
                } catch (Throwable $error) {
                    $clean = false;
                }
            }
            foreach (array_reverse($files) as $path) {
                if (file_exists($path)) {
                    $clean = @unlink($path) && $clean;
                }
            }
            foreach (array_reverse($directories) as $path) {
                $clean = @rmdir($path) && $clean;
            }
        }
        return Checks::result('private_storage', $passed && $clean, 'Private storage HTTP canary', $detail);
    }
}
