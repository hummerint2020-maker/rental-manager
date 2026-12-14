<?php

declare(strict_types=1);

namespace RentalManager\Tests\Integration;

use RentalManager\Kernel\Container\Container;
use RentalManager\Kernel\Storage\PrivateLocalStorage;
use RentalManager\Kernel\Storage\StorageInterface;
use RentalManager\Kernel\Storage\StorageRoot;
use RentalManager\Kernel\Storage\StorageServices;
use RentalManager\Tests\Support\DatabaseTestCase;

final class PrivateStorageTest extends DatabaseTestCase
{
    private const ACCOUNT = '01JAAAAAAAAAAAAAAAAAAAAAAA';

    public function testWithoutAConfiguredPathFilesGoToAProtectedRandomUploadsFolder(): void
    {
        self::assertFalse(defined(StorageRoot::CONSTANT), 'The test site configures no storage path.');
        $location = StorageRoot::location();
        $uploads = wp_upload_dir(null, false);
        $folder = get_option(StorageRoot::OPTION);
        self::assertIsString($folder);
        self::assertMatchesRegularExpression('/^rm-private-[a-f0-9]{32}$/', $folder);
        self::assertSame($uploads['basedir'] . '/' . $folder, $location->path);
        self::assertSame($uploads['baseurl'] . '/' . $folder, $location->url);
        self::assertFalse($location->configuredIgnored);
        self::assertEquals($location, StorageRoot::location(), 'The random folder is chosen once.');

        $container = new Container();
        StorageServices::register($container);
        $storage = $container->get(StorageInterface::class);
        self::assertInstanceOf(PrivateLocalStorage::class, $storage);
        self::assertSame($location->path, $storage->root());

        $created = !is_dir($location->path);
        $key = $storage->storeContents(self::ACCOUNT, 'canary');
        try {
            self::assertStringStartsWith(self::ACCOUNT . '/', $key);
            self::assertFileExists($location->path . '/' . $key);
            foreach ([$location->path, $location->path . '/' . self::ACCOUNT] as $guarded) {
                self::assertFileExists($guarded . '/.htaccess');
                self::assertFileExists($guarded . '/index.php');
            }
            self::assertSame(6, $storage->size($key));
        } finally {
            $storage->delete($key);
            if ($created) {
                foreach ([$location->path . '/' . self::ACCOUNT, $location->path] as $folderPath) {
                    @unlink($folderPath . '/.htaccess');
                    @unlink($folderPath . '/index.php');
                    @rmdir($folderPath);
                }
            }
        }
        self::assertFalse($storage->exists($key));
    }
}
