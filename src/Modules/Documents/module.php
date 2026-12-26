<?php

declare(strict_types=1);

namespace RentalManager\Modules\Documents;

use RentalManager\Kernel\Container\Container;
use RentalManager\Kernel\Container\Lifetime;
use RentalManager\Kernel\Container\ModuleDefinition;
use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Db\TablePrefix;
use RentalManager\Kernel\Entitlements\StorageMeter;
use RentalManager\Kernel\Http\RateLimit;
use RentalManager\Kernel\Http\Route;
use RentalManager\Kernel\Id\Ulid;
use RentalManager\Kernel\Migrations\SchemaGate;
use RentalManager\Kernel\Paper\AccountLogos;
use RentalManager\Kernel\Storage\StorageInterface;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Modules\Documents\Api\DocumentLinker;
use RentalManager\Modules\Documents\Api\GeneratedDocuments;
use RentalManager\Modules\Documents\Api\StorageUsage;
use RentalManager\Modules\Documents\Application\DocumentAccess;
use RentalManager\Modules\Documents\Application\DocumentStore;
use RentalManager\Modules\Documents\Application\DownloadDocument;
use RentalManager\Modules\Documents\Application\FileSanitizer;
use RentalManager\Modules\Documents\Application\GenerateDocuments;
use RentalManager\Modules\Documents\Application\GetDocument;
use RentalManager\Modules\Documents\Application\LinkDocuments;
use RentalManager\Modules\Documents\Application\ManageAccountLogo;
use RentalManager\Modules\Documents\Application\PurgeStaleDocuments;
use RentalManager\Modules\Documents\Application\UploadDocument;
use RentalManager\Modules\Documents\Infrastructure\CrossAccount\WpdbStaleDocumentAccounts;
use RentalManager\Modules\Documents\Infrastructure\DocumentLinks;
use RentalManager\Modules\Documents\Infrastructure\DocumentSweep;
use RentalManager\Modules\Documents\Infrastructure\GeneratedFiles;
use RentalManager\Modules\Documents\Infrastructure\ImageSanitizer;
use RentalManager\Modules\Documents\Infrastructure\PaperLogo;
use RentalManager\Modules\Documents\Infrastructure\StoredFilesProbe;
use RentalManager\Modules\Documents\Infrastructure\WpdbDocuments;
use RentalManager\Modules\Documents\Presentation\AccountLogoController;
use RentalManager\Modules\Documents\Presentation\DocumentsController;

$id = '(?P<id>[^/]+)';

return new ModuleDefinition('Documents', static function (Container $root): void {
    $root->factory(DocumentStore::class, static function (Container $scope): DocumentStore {
        /** @var Connection $connection */
        $connection = $scope->get(Connection::class);
        /** @var AccountContext $context */
        $context = $scope->get(AccountContext::class);
        /** @var TablePrefix $prefix */
        $prefix = $scope->get(TablePrefix::class);
        /** @var Ulid $ids */
        $ids = $scope->get(Ulid::class);
        return new WpdbDocuments($connection, $context, $prefix->table('documents'), $ids);
    }, Lifetime::Scoped);
    $root->factory(StoredFilesProbe::class, static function (Container $scope): StoredFilesProbe {
        /** @var Connection $connection */
        $connection = $scope->get(Connection::class);
        /** @var AccountContext $context */
        $context = $scope->get(AccountContext::class);
        /** @var StorageInterface $storage */
        $storage = $scope->get(StorageInterface::class);
        /** @var TablePrefix $prefix */
        $prefix = $scope->get(TablePrefix::class);
        return new StoredFilesProbe($connection, $context, $storage, $prefix->table('documents'));
    }, Lifetime::Scoped);
    $root->factory(FileSanitizer::class, static fn (): FileSanitizer => ImageSanitizer::inTemporaryFolder());
    $root->factory(WpdbStaleDocumentAccounts::class, static function (Container $c): WpdbStaleDocumentAccounts {
        /** @var Connection $connection */
        $connection = $c->get(Connection::class);
        /** @var TablePrefix $prefix */
        $prefix = $c->get(TablePrefix::class);
        return new WpdbStaleDocumentAccounts($connection, $prefix->table('documents'));
    });
    foreach (
        [DocumentAccess::class, UploadDocument::class, GetDocument::class, DownloadDocument::class,
        LinkDocuments::class, PurgeStaleDocuments::class, GenerateDocuments::class,
        ManageAccountLogo::class, AccountLogoController::class, DocumentsController::class] as $service
    ) {
        $root->set($service, $service, Lifetime::Scoped);
    }
    $root->set(AccountLogos::class, PaperLogo::class, Lifetime::Scoped);
    $root->set(DocumentLinker::class, DocumentLinks::class, Lifetime::Scoped);
    $root->set(StorageUsage::class, DocumentLinks::class, Lifetime::Scoped);
    $root->set(StorageMeter::class, DocumentLinks::class, Lifetime::Scoped);
    $root->set(GeneratedDocuments::class, GeneratedFiles::class, Lifetime::Scoped);
}, routes: [
    new Route(
        'POST',
        '/documents',
        DocumentsController::class,
        'store',
        'documents.manage',
        rateLimit: new RateLimit(60, 60)
    ),
    new Route(
        'POST',
        '/documents/payment-proofs',
        DocumentsController::class,
        'storeProof',
        'payments.submit',
        rateLimit: new RateLimit(30, 60)
    ),
    new Route(
        'POST',
        '/documents/maintenance-photos',
        DocumentsController::class,
        'storeMaintenancePhoto',
        'maintenance.create',
        rateLimit: new RateLimit(30, 60)
    ),
    new Route('GET', '/settings/logo', AccountLogoController::class, 'show', 'account.settings.manage'),
    new Route('PUT', '/settings/logo', AccountLogoController::class, 'update', 'account.settings.manage'),
    new Route('DELETE', '/settings/logo', AccountLogoController::class, 'destroy', 'account.settings.manage'),
    new Route('GET', '/documents', DocumentsController::class, 'index', 'documents.view'),
    new Route('GET', '/documents/' . $id, DocumentsController::class, 'show', 'documents.view'),
    new Route('GET', '/documents/' . $id . '/download', DocumentsController::class, 'download', 'documents.view'),
], hooks: static function (Container $root): void {
    (new DocumentSweep($root, new SchemaGate(dirname(__DIR__, 3) . '/rental-manager.php')))->register();
}, restoreProbes: [['key' => 'documents.files', 'service' => StoredFilesProbe::class]]);
