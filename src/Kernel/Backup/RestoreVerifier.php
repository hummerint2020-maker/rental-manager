<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Backup;

use RentalManager\Kernel\Container\Container;
use RentalManager\Kernel\Migrations\FailureState;
use RentalManager\Kernel\Migrations\SchemaGate;
use RentalManager\Kernel\Security\FieldKeys;
use RentalManager\Kernel\Storage\StorageRoot;
use RentalManager\Kernel\Tenancy\AccountContext;
use RuntimeException;
use Throwable;

/**
 * Checks a site after a restore (docs/OPERATIONS.md, PLAN T11.3): the schema matches the code, an encryption key
 * and the storage root are in place, and then every module's restore probe for every account. It only reads.
 */
final class RestoreVerifier
{
    private const PAGE = 200;

    public function __construct(private readonly Container $root, private readonly SchemaGate $schema)
    {
    }

    /** @return list<RestoreFinding> site checks first, then one finding per probe summed over all accounts */
    public function run(?int $onlyAccount = null): array
    {
        $findings = [$this->schemaFinding(), $this->keyFinding(), $this->storageFinding()];
        /** @var RestoreProbeRegistry $registry */
        $registry = $this->root->get(RestoreProbeRegistry::class);
        /** @var array<string, RestoreFinding> $sums */
        $sums = [];
        foreach ($this->accounts($onlyAccount) as $account) {
            $scope = $this->root->scope(new AccountContext($account, null, null, 'system', 'job'));
            foreach ($registry->all() as $key => $service) {
                $probe = $scope->get($service);
                if (!$probe instanceof RestoreProbe) {
                    throw new RuntimeException('Restore probe ' . $key . ' does not implement RestoreProbe.');
                }
                $finding = $probe->check();
                $sums[$key] = isset($sums[$key]) ? $sums[$key]->merge($finding) : $finding;
            }
        }
        return [...$findings, ...array_values($sums)];
    }

    /** @return iterable<int> */
    private function accounts(?int $only): iterable
    {
        if ($only !== null) {
            yield $only;
            return;
        }
        /** @var AccountIds $ids */
        $ids = $this->root->get(AccountIds::class);
        $after = 0;
        do {
            $page = $ids->anyAfter($after, self::PAGE);
            foreach ($page as $id) {
                yield $id;
                $after = $id;
            }
        } while (count($page) === self::PAGE);
    }

    private function schemaFinding(): RestoreFinding
    {
        $problems = [];
        try {
            $installed = $this->schema->installedVersion();
            $expected = $this->schema->version();
            if ($installed !== $expected) {
                $problems[] = sprintf(
                    'The database schema is %s but the plugin is %s.',
                    $installed ?: 'missing',
                    $expected
                );
            }
        } catch (Throwable $error) {
            $problems[] = $error->getMessage();
        }
        if (get_option(FailureState::OPTION, null) !== null) {
            $problems[] = 'A failed migration is recorded; open System Health before using the site.';
        }
        return RestoreFinding::of('kernel.schema', 'Database schema matches the plugin', 1, $problems);
    }

    private const KEY = 'Field encryption key is available';
    private const STORAGE = 'Private storage root is in place';

    private function keyFinding(): RestoreFinding
    {
        $sources = FieldKeys::sources();
        if ($sources === []) {
            return RestoreFinding::of('kernel.field_key', self::KEY, 1, [
                'Neither RM_ENCRYPTION_KEY nor the stored key exists; sealed id numbers cannot be opened.',
            ]);
        }
        try {
            FieldKeys::cipher();
        } catch (Throwable $error) {
            return RestoreFinding::of('kernel.field_key', self::KEY, 1, [$error->getMessage()]);
        }
        $notes = in_array('constant', $sources, true)
            ? []
            : ['RM_ENCRYPTION_KEY is not set; the key is kept in the database (option rm_field_key).'];
        return new RestoreFinding('kernel.field_key', self::KEY, 1, [], 0, $notes);
    }

    private function storageFinding(): RestoreFinding
    {
        try {
            $location = StorageRoot::location();
        } catch (Throwable $error) {
            return RestoreFinding::of('kernel.storage', self::STORAGE, 1, [$error->getMessage()]);
        }
        $problems = is_dir($location->path) && is_readable($location->path)
            ? []
            : ['The private storage root is missing or not readable; restore the storage folder.'];
        $notes = $location->configuredIgnored
            ? ['RM_STORAGE_PATH is inside the web root and is ignored.']
            : [];
        return new RestoreFinding('kernel.storage', self::STORAGE, 1, $problems, count($problems), $notes);
    }
}
