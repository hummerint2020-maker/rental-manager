<?php

declare(strict_types=1);

namespace RentalManager\Kernel\Backup;

/** What one restore check found: how many records it looked at and a line per record that did not come back. */
final class RestoreFinding
{
    /** At most this many problem lines are kept; the count still covers every problem. */
    public const KEEP = 20;

    /**
     * @param list<string> $problems
     * @param list<string> $notes things worth knowing that do not fail the check
     */
    public function __construct(
        public readonly string $key,
        public readonly string $label,
        public readonly int $checked,
        public readonly array $problems = [],
        public readonly int $problemCount = 0,
        public readonly array $notes = []
    ) {
    }

    /** @param list<string> $problems */
    public static function of(string $key, string $label, int $checked, array $problems): self
    {
        return new self($key, $label, $checked, array_slice($problems, 0, self::KEEP), count($problems));
    }

    public function ok(): bool
    {
        return $this->problemCount === 0;
    }

    /** Adds another account's finding for the same check. */
    public function merge(self $other): self
    {
        return new self(
            $this->key,
            $this->label,
            $this->checked + $other->checked,
            array_slice([...$this->problems, ...$other->problems], 0, self::KEEP),
            $this->problemCount + $other->problemCount,
            array_values(array_unique([...$this->notes, ...$other->notes]))
        );
    }
}
