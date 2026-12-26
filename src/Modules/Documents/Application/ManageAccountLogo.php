<?php

declare(strict_types=1);

namespace RentalManager\Modules\Documents\Application;

use RentalManager\Kernel\Audit\AuditLog;
use RentalManager\Kernel\Db\UnitOfWork;
use RentalManager\Kernel\Storage\StorageInterface;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Modules\Documents\Domain\Document;
use RentalManager\Modules\Documents\Domain\DocumentType;

/**
 * The account's logo. It is an uploaded picture attached to the account itself, hidden from renters' documents, and
 * the newest one attached is in use. A replaced logo is kept, because receipts issued under it still name it and a
 * receipt must not change; removing the logo removes every one of them, and those receipts are then made without.
 */
final class ManageAccountLogo
{
    private const OWNER = 'account';

    public function __construct(
        private readonly DocumentStore $documents,
        private readonly LinkDocuments $links,
        private readonly StorageInterface $storage,
        private readonly UnitOfWork $work,
        private readonly AuditLog $audit,
        private readonly AccountContext $context
    ) {
    }

    public function current(): ?string
    {
        $logos = $this->logos();
        return $logos === [] ? null : $logos[count($logos) - 1]->publicId;
    }

    /** The logo with this public id while the account keeps it, in use or not. */
    public function find(string $id): ?Document
    {
        foreach ($this->logos() as $logo) {
            if ($logo->publicId === $id) {
                return $logo;
            }
        }
        return null;
    }

    /** @return array{id: ?string} */
    public function show(): array
    {
        return ['id' => $this->current()];
    }

    /** @return array{id: ?string} */
    public function choose(string $documentId): array
    {
        $this->work->run(function () use ($documentId): void {
            $this->links->attach(
                $documentId,
                self::OWNER,
                $this->context->accountId,
                null,
                true,
                DocumentType::AccountLogo->value
            );
        });
        return $this->show();
    }

    /** @return array{id: ?string} */
    public function remove(): array
    {
        $logos = $this->logos();
        $this->work->run(function () use ($logos): void {
            foreach ($logos as $logo) {
                $this->documents->remove($logo);
                $this->audit->record('document.discarded', 'document', $logo->id, [], [], [
                    'type' => $logo->type->value,
                    'owner_type' => self::OWNER,
                    'owner_id' => $this->context->accountId,
                ]);
            }
        });
        // After the commit, so a rolled back removal keeps its files; a file left behind by a crash is only space.
        foreach ($logos as $logo) {
            $this->storage->delete($logo->storageKey);
        }
        return $this->show();
    }

    /** @return list<Document> in the order they were chosen */
    private function logos(): array
    {
        $logos = array_values(array_filter(
            $this->documents->attachedTo(self::OWNER, $this->context->accountId),
            static fn (Document $document): bool => $document->type === DocumentType::AccountLogo
        ));
        usort($logos, static fn (Document $one, Document $two): int
            => [$one->attachedAt, $one->id] <=> [$two->attachedAt, $two->id]);
        return $logos;
    }
}
