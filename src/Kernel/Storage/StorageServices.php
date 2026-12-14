<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Storage;

use RentalManager\Kernel\Container\Container;

final class StorageServices
{
    public static function register(Container $root): void
    {
        $root->factory(
            StorageInterface::class,
            static fn (): StorageInterface => new PrivateLocalStorage(StorageRoot::location()->path)
        );
    }
}
