<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Storage;

use RentalManager\Kernel\Errors\StorageException;

/**
 * Picks the storage root. `RM_STORAGE_PATH` in wp-config.php wins when it is an absolute path outside the web
 * root. Otherwise files go to `uploads/rm-private-<random>/`, whose random part is made once and kept in the
 * non-autoloaded option `rm_storage_dir`. A configured path inside the web root is not used, and the health page
 * says so.
 */
final class StorageRoot
{
    public const CONSTANT = 'RM_STORAGE_PATH';
    public const OPTION = 'rm_storage_dir';
    private const FOLDER = '/^rm-private-[a-f0-9]{32}$/D';

    public static function location(): StorageLocation
    {
        $uploads = wp_upload_dir(null, false);
        if ($uploads['error']) {
            throw new StorageException('The uploads folder is not available.');
        }
        $configured = defined(self::CONSTANT) ? (string) constant(self::CONSTANT) : null;
        $roots = [ABSPATH, WP_CONTENT_DIR];
        $document = (string) ($_SERVER['DOCUMENT_ROOT'] ?? '');
        if ($document !== '') {
            $roots[] = $document;
        }
        return self::choose(
            $configured,
            $roots,
            (string) $uploads['basedir'],
            (string) $uploads['baseurl'],
            self::folder()
        );
    }

    /** @param list<string> $webRoots */
    public static function choose(
        ?string $configured,
        array $webRoots,
        string $uploadsDir,
        string $uploadsUrl,
        string $folder
    ): StorageLocation {
        $configured = $configured === null ? '' : trim($configured);
        if ($configured !== '') {
            if (self::absolute($configured) && self::outside($configured, $webRoots)) {
                return new StorageLocation(self::normalize($configured), null);
            }
        }
        return new StorageLocation(
            rtrim($uploadsDir, '/\\') . '/' . $folder,
            rtrim($uploadsUrl, '/') . '/' . $folder,
            $configured !== ''
        );
    }

    /** @param list<string> $roots */
    public static function outside(string $path, array $roots): bool
    {
        $path = self::normalize($path);
        foreach ($roots as $root) {
            if (trim($root) === '') {
                continue;
            }
            $root = self::normalize($root);
            if ($path === $root || str_starts_with($path . '/', rtrim($root, '/') . '/')) {
                return false;
            }
        }
        return true;
    }

    /** Resolves `.`, `..` and links as far as the path exists, so a configured path cannot hide inside the web root. */
    public static function normalize(string $path): string
    {
        $path = str_replace('\\', '/', $path);
        $prefix = '';
        if (preg_match('#^[A-Za-z]:/#', $path) === 1) {
            $prefix = substr($path, 0, 2);
            $path = substr($path, 2);
        }
        $parts = [];
        foreach (explode('/', $path) as $part) {
            if ($part === '' || $part === '.') {
                continue;
            }
            if ($part === '..') {
                array_pop($parts);
                continue;
            }
            $parts[] = $part;
        }
        $clean = $prefix . '/' . implode('/', $parts);
        // Follow links on the longest part that exists, then add back the part that does not exist yet.
        $rest = [];
        $probe = $clean;
        while ($probe !== '' && $probe !== '/' && !file_exists($probe)) {
            array_unshift($rest, basename($probe));
            $probe = dirname($probe);
        }
        $real = realpath($probe);
        if ($real === false) {
            return $clean;
        }
        $real = rtrim(str_replace('\\', '/', $real), '/');
        return $rest === [] ? ($real === '' ? '/' : $real) : $real . '/' . implode('/', $rest);
    }

    private static function absolute(string $path): bool
    {
        return str_starts_with($path, '/') || preg_match('#^[A-Za-z]:[/\\\\]#', $path) === 1;
    }

    private static function folder(): string
    {
        $value = get_option(self::OPTION, null);
        if ($value === null) {
            // add_option() is a no-op when another request created the folder name first; read whichever won.
            add_option(self::OPTION, 'rm-private-' . bin2hex(random_bytes(16)), '', false);
            $value = get_option(self::OPTION, null);
        }
        if (!is_string($value) || preg_match(self::FOLDER, $value) !== 1) {
            throw new StorageException('The stored private folder name is damaged.');
        }
        return $value;
    }
}
