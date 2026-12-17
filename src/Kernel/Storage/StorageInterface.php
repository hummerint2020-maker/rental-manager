<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Storage;

use RentalManager\Kernel\Errors\StorageException;

/**
 * Private file storage. Files sit in one folder per account (named by the account's public id) under random
 * names without an extension, and are only ever served through the plugin's own endpoints. A key is
 * `<account public id>/<32 hex characters>`; callers keep it next to their own row and must scope that row to the
 * account, because the storage does not know who is asking.
 */
interface StorageInterface
{
    /** Copies the file at $source into the account's folder and returns its new key. */
    public function store(string $accountPublicId, string $source): string;

    /** Writes $contents as a new file in the account's folder and returns its key. */
    public function storeContents(string $accountPublicId, string $contents): string;

    /**
     * Opens a stored file for reading; the caller closes it.
     *
     * @return resource
     * @throws StorageException when the key is malformed or the file is missing
     */
    public function open(string $key);

    public function exists(string $key): bool;

    /** @throws StorageException when the key is malformed or the file is missing */
    public function size(string $key): int;

    /** Removes the file. A file that is already gone is not an error. */
    public function delete(string $key): void;

    /**
     * Removes the account's whole folder with every file in it (an account purge, PLAN T11.5) and returns how many
     * stored files went. A folder that does not exist counts as already removed.
     *
     * @throws StorageException when the name is not an account folder or a file could not be removed
     */
    public function deleteAccountFolder(string $accountPublicId): int;
}
