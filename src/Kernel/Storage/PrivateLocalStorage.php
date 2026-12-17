<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Storage;

use RentalManager\Kernel\Errors\StorageException;

/**
 * StorageInterface on the local disk. Every folder it creates gets an `.htaccess` that denies web access and an
 * empty `index.php`, which together stop Apache from serving files and any server from listing the folder. Nginx
 * ignores `.htaccess`, so on Nginx the root must live outside the web root (`RM_STORAGE_PATH`, see HOSTING.md).
 */
final class PrivateLocalStorage implements StorageInterface
{
    /** Account folder used only by the health canary; no real account has an all-zero public id. */
    public const PROBE_ACCOUNT = '00000000000000000000000000';
    public const HTACCESS = "# Rental Manager private files: never served directly.\n"
        . "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n"
        . "<IfModule !mod_authz_core.c>\nOrder allow,deny\nDeny from all\n</IfModule>\n"
        . "Options -Indexes\n";
    public const INDEX = "<?php\nhttp_response_code(404);\nexit;\n";
    private const ACCOUNT = '/^[0-9A-HJKMNP-TV-Z]{26}$/D';
    private const NAME = '/^[a-f0-9]{32}$/D';

    private readonly string $root;

    public function __construct(string $root)
    {
        $root = rtrim($root, '/\\');
        if ($root === '') {
            throw new StorageException('The storage root is empty.');
        }
        $this->root = $root;
    }

    public function root(): string
    {
        return $this->root;
    }

    public function store(string $accountPublicId, string $source): string
    {
        if (!is_file($source) || !is_readable($source)) {
            throw new StorageException('The file to store cannot be read.');
        }
        return $this->write($accountPublicId, static fn (string $target): bool => @copy($source, $target));
    }

    public function storeContents(string $accountPublicId, string $contents): string
    {
        return $this->write(
            $accountPublicId,
            static fn (string $target): bool => @file_put_contents($target, $contents) === strlen($contents)
        );
    }

    public function open(string $key)
    {
        $path = $this->path($key);
        $handle = is_file($path) ? @fopen($path, 'rb') : false;
        if ($handle === false) {
            throw new StorageException('The stored file is missing.');
        }
        return $handle;
    }

    public function exists(string $key): bool
    {
        return is_file($this->path($key));
    }

    public function size(string $key): int
    {
        $path = $this->path($key);
        $size = is_file($path) ? @filesize($path) : false;
        if ($size === false) {
            throw new StorageException('The stored file is missing.');
        }
        return $size;
    }

    public function delete(string $key): void
    {
        $path = $this->path($key);
        clearstatcache(true, $path);
        if (is_file($path) && !@unlink($path)) {
            throw new StorageException('The stored file could not be removed.');
        }
    }

    public function deleteAccountFolder(string $accountPublicId): int
    {
        if (preg_match(self::ACCOUNT, $accountPublicId) !== 1) {
            throw new StorageException('The account folder name is not valid.');
        }
        $folder = $this->root . '/' . $accountPublicId;
        clearstatcache(true, $folder);
        if (!is_dir($folder)) {
            return 0;
        }
        $removed = 0;
        foreach (scandir($folder) ?: [] as $name) {
            $path = $folder . '/' . $name;
            if ($name === '.' || $name === '..' || !is_file($path)) {
                continue;
            }
            if (!@unlink($path)) {
                throw new StorageException('A stored file could not be removed.');
            }
            $removed += preg_match(self::NAME, $name) === 1 ? 1 : 0;
        }
        if (!@rmdir($folder)) {
            throw new StorageException('The account folder could not be removed.');
        }
        return $removed;
    }

    /** Creates the root with its guard files; safe to call on every request. */
    public function prepare(): void
    {
        $this->folder($this->root);
    }

    /** @param callable(string): bool $fill */
    private function write(string $accountPublicId, callable $fill): string
    {
        if (preg_match(self::ACCOUNT, $accountPublicId) !== 1) {
            throw new StorageException('The account folder name is not valid.');
        }
        $this->prepare();
        $folder = $this->root . '/' . $accountPublicId;
        $this->folder($folder);
        $name = bin2hex(random_bytes(16));
        // Write next to the target, then rename, so a reader never sees half a file.
        $temporary = $folder . '/.tmp-' . bin2hex(random_bytes(16));
        try {
            if (!$fill($temporary)) {
                throw new StorageException('The file could not be written.');
            }
            @chmod($temporary, 0640);
            if (!@rename($temporary, $folder . '/' . $name)) {
                throw new StorageException('The file could not be moved into place.');
            }
        } finally {
            if (is_file($temporary)) {
                @unlink($temporary);
            }
        }
        return $accountPublicId . '/' . $name;
    }

    private function folder(string $path): void
    {
        if (!is_dir($path) && !@mkdir($path, 0750, true) && !is_dir($path)) {
            throw new StorageException('The storage folder could not be created.');
        }
        foreach (['.htaccess' => self::HTACCESS, 'index.php' => self::INDEX] as $file => $contents) {
            $target = $path . '/' . $file;
            if (!is_file($target) && @file_put_contents($target, $contents) !== strlen($contents)) {
                throw new StorageException('The storage folder could not be protected.');
            }
        }
    }

    private function path(string $key): string
    {
        $parts = explode('/', $key);
        if (
            count($parts) !== 2
            || preg_match(self::ACCOUNT, $parts[0]) !== 1
            || preg_match(self::NAME, $parts[1]) !== 1
        ) {
            throw new StorageException('The storage key is not valid.');
        }
        return $this->root . '/' . $parts[0] . '/' . $parts[1];
    }
}
