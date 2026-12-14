<?php

declare(strict_types=1);

namespace RentalManager\Modules\Renters\Application;

use RentalManager\Kernel\Errors\NotFound;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Modules\Identity\Api\RenterPortal;
use RentalManager\Modules\Renters\Domain\Renter;

/** Loads a renter the caller may see. A renter only ever reaches their own record; anything else is a 404. */
final class RenterAccess
{
    public function __construct(
        private readonly RenterStore $renters,
        private readonly RenterPortal $portal,
        private readonly AccountContext $context
    ) {
    }

    public function load(string $publicId, bool $forUpdate = false): Renter
    {
        $renter = $this->renters->find($publicId, $forUpdate);
        if ($renter === null || ($this->isRenter() && $renter->id !== $this->context->renterId)) {
            throw new NotFound('not_found', 'Renter not found.');
        }
        return $renter;
    }

    public function isRenter(): bool
    {
        return $this->context->role === 'renter';
    }

    /** The only renter id a renter may list; null for staff. A renter without a record sees nothing (0). */
    public function onlyId(): ?int
    {
        return $this->isRenter() ? ($this->context->renterId ?? 0) : null;
    }

    /**
     * @param list<Renter> $renters
     * @return list<array<string, mixed>>
     */
    public function views(array $renters): array
    {
        if ($this->isRenter()) {
            return array_map(RenterView::own(...), $renters);
        }
        $statuses = $this->portal->statuses(array_map(static fn (Renter $r): int => $r->id, $renters));
        return array_map(
            static fn (Renter $r): array => RenterView::staff($r, $statuses[$r->id] ?? 'none'),
            $renters
        );
    }

    /** @return array<string, mixed> */
    public function view(Renter $renter): array
    {
        return $this->views([$renter])[0];
    }
}
