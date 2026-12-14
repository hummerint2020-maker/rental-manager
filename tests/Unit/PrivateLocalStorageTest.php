<?php

declare(strict_types=1);

namespace RentalManager\Tests\Unit;

use PHPUnit\Framework\TestCase;
use RentalManager\Kernel\Storage\PrivateLocalStorage;
use RentalManager\Kernel\Errors\StorageException;
use RentalManager\Kernel\Storage\StorageLocation;
use RentalManager\Kernel\Storage\StorageRoot;

final class PrivateLocalStorageTest extends TestCase
{
    private const ACCOUNT = '01JAAAAAAAAAAAAAAAAAAAAAAA';
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/rm-storage-test-' . bin2hex(random_bytes(8));
    }

    protected function tearDown(): void
    {
        if (is_dir($this->root)) {
            $items = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($this->root, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::CHILD_FIRST
            );
            foreach ($items as $item) {
                $item->isDir() && !$item->isLink() ? rmdir($item->getPathname()) : unlink($item->getPathname());
            }
            rmdir($this->root);
        }
    }

    public function testStoresUnderTheAccountFolderWithRandomNamesAndGuards(): void
    {
        $storage = new PrivateLocalStorage($this->root . '/');
        $first = $storage->storeContents(self::ACCOUNT, 'عقد');
        $source = tempnam(sys_get_temp_dir(), 'rm-src');
        file_put_contents($source, 'second');
        $second = $storage->store(self::ACCOUNT, $source);
        unlink($source);

        self::assertMatchesRegularExpression('#^' . self::ACCOUNT . '/[a-f0-9]{32}$#', $first);
        self::assertNotSame($first, $second);
        self::assertSame(strlen('عقد'), $storage->size($first));
        $handle = $storage->open($second);
        self::assertSame('second', stream_get_contents($handle));
        fclose($handle);
        foreach ([$this->root, $this->root . '/' . self::ACCOUNT] as $folder) {
            self::assertSame(PrivateLocalStorage::HTACCESS, file_get_contents($folder . '/.htaccess'));
            self::assertSame(PrivateLocalStorage::INDEX, file_get_contents($folder . '/index.php'));
        }
        $listing = scandir($this->root . '/' . self::ACCOUNT) ?: [];
        $names = array_values(array_diff($listing, ['.', '..', '.htaccess', 'index.php']));
        self::assertCount(2, $names, 'No temporary files are left behind.');
        foreach ($names as $name) {
            self::assertStringNotContainsString('.', $name, 'Stored files have no extension.');
        }
    }

    public function testDeleteIsIdempotentAndMissingFilesAreReported(): void
    {
        $storage = new PrivateLocalStorage($this->root);
        $key = $storage->storeContents(self::ACCOUNT, 'x');
        self::assertTrue($storage->exists($key));
        $storage->delete($key);
        $storage->delete($key);
        self::assertFalse($storage->exists($key));
        $this->expectException(StorageException::class);
        $storage->open($key);
    }

    public function testRejectsKeysAndAccountsThatCouldLeaveTheFolder(): void
    {
        $storage = new PrivateLocalStorage($this->root);
        $storage->storeContents(self::ACCOUNT, 'x');
        $bad = [
            '../etc/passwd',
            self::ACCOUNT . '/../' . self::ACCOUNT . '/index.php',
            self::ACCOUNT . '/index.php',
            self::ACCOUNT . '/.htaccess',
            self::ACCOUNT . '/' . str_repeat('A', 32),
            strtolower(self::ACCOUNT) . '/' . str_repeat('a', 32),
            self::ACCOUNT . '/' . str_repeat('a', 32) . '/x',
            '/' . self::ACCOUNT . '/' . str_repeat('a', 32),
        ];
        foreach ($bad as $key) {
            foreach (['open', 'exists', 'size', 'delete'] as $method) {
                try {
                    $storage->{$method}($key);
                    self::fail("$method accepted $key");
                } catch (StorageException $expected) {
                    self::assertSame('The storage key is not valid.', $expected->getMessage());
                }
            }
        }
        foreach (['..', '', 'not-an-id', self::ACCOUNT . '/x', strtolower(self::ACCOUNT)] as $account) {
            try {
                $storage->storeContents($account, 'x');
                self::fail("Stored under $account");
            } catch (StorageException $expected) {
                self::assertSame('The account folder name is not valid.', $expected->getMessage());
            }
        }
    }

    public function testConfiguredPathIsUsedOnlyOutsideTheWebRoot(): void
    {
        mkdir($this->root . '/site/wp-content/uploads', 0777, true);
        mkdir($this->root . '/private');
        $site = $this->root . '/site';
        $uploads = $site . '/wp-content/uploads';
        $choose = static fn (?string $configured): StorageLocation => StorageRoot::choose(
            $configured,
            [$site . '/', $site . '/wp-content'],
            $uploads,
            'https://example.test/wp-content/uploads/',
            'rm-private-' . str_repeat('a', 32)
        );

        $outside = $choose($this->root . '/private/files/');
        self::assertSame(StorageRoot::normalize($this->root . '/private/files'), $outside->path);
        self::assertTrue($outside->outsideWebRoot());
        self::assertFalse($outside->configuredIgnored);

        foreach ([null, '', '  '] as $unset) {
            $fallback = $choose($unset);
            self::assertSame($uploads . '/rm-private-' . str_repeat('a', 32), $fallback->path);
            $url = 'https://example.test/wp-content/uploads/rm-private-' . str_repeat('a', 32);
            self::assertSame($url, $fallback->url);
            self::assertFalse($fallback->configuredIgnored);
        }
        foreach ([$site . '/files', $site, $this->root . '/private/../site/x', 'relative/path'] as $inside) {
            $ignored = $choose($inside);
            self::assertFalse($ignored->outsideWebRoot(), $inside);
            self::assertTrue($ignored->configuredIgnored, $inside);
        }
        symlink($site, $this->root . '/private/link');
        $linked = $choose($this->root . '/private/link/files');
        self::assertTrue($linked->configuredIgnored, 'A link into the site is inside.');
        self::assertFalse(StorageRoot::outside($site . '/x/../files', [$site]));
        self::assertTrue(StorageRoot::outside($site . '-other/files', [$site]));
    }
}
