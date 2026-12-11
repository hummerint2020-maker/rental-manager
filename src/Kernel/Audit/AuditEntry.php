<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Audit;

use InvalidArgumentException;

final class AuditEntry
{
    public readonly string $diffJson;
    public readonly string $metaJson;

    /**
     * @param array<string, mixed> $before
     * @param array<string, mixed> $after
     * @param array<string, mixed> $meta
     */
    public function __construct(
        public readonly string $action,
        public readonly string $entityType,
        public readonly int $entityId,
        array $before,
        array $after,
        array $meta
    ) {
        if (
            trim($action) === '' || strlen($action) > 100 || trim($entityType) === ''
            || strlen($entityType) > 64 || $entityId < 1
        ) {
            throw new InvalidArgumentException('Invalid audit action or entity identity.');
        }
        // Serialize now: later changes to objects in caller-owned snapshots cannot alter the record.
        $this->diffJson = json_encode((object) self::diff($before, $after), JSON_THROW_ON_ERROR);
        $this->metaJson = json_encode((object) $meta, JSON_THROW_ON_ERROR);
    }

    /**
     * Top-level field changes. Omission of a side distinguishes addition/removal from null.
     * @param array<string, mixed> $before
     * @param array<string, mixed> $after
     * @return array<string, array<string, mixed>>
     */
    public static function diff(array $before, array $after): array
    {
        $changes = [];
        foreach (array_keys($before + $after) as $field) {
            $had = array_key_exists($field, $before);
            $has = array_key_exists($field, $after);
            if ($had && $has && $before[$field] === $after[$field]) {
                continue;
            }
            if ($had) {
                $changes[$field]['before'] = $before[$field];
            }
            if ($has) {
                $changes[$field]['after'] = $after[$field];
            }
        }
        return $changes;
    }
}
