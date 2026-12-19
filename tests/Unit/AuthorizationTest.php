<?php

declare(strict_types=1);

namespace RentalManager\Tests\Unit;

use ArrayObject;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RentalManager\Kernel\Container\Container;
use RentalManager\Kernel\Entitlements\AccountStanding;
use RentalManager\Kernel\Container\ModuleLoader;
use RentalManager\Kernel\Errors\ApplicationError;
use RentalManager\Kernel\Errors\Conflict;
use RentalManager\Kernel\Errors\DomainRuleException;
use RentalManager\Kernel\Errors\NotFound;
use RentalManager\Kernel\Errors\PermissionDenied;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Modules\Identity\Api\Authorizer;
use RentalManager\Modules\Identity\Api\Entitlement;
use RentalManager\Modules\Identity\Api\ResourcePolicy;
use RentalManager\Modules\Identity\Application\AccessModes;
use RentalManager\Modules\Identity\Application\FullAccessModes;
use RentalManager\Modules\Identity\Domain\AccessMode;
use RentalManager\Modules\Identity\Domain\Role;
use RentalManager\Modules\Identity\Domain\RolePermissions;
use RentalManager\Modules\Identity\Domain\Scope;

final class AuthorizationTest extends TestCase
{
    /**
     * DOMAIN §2, copied by hand: owner, manager, accountant, renter. Accountants (T12.3) only read the money side.
     * "own" = renter's own scope, "-" = denied.
     * maintenance.create is the renter's "own view + create" split out of maintenance.manage. notifications.view
     * (T8.1) lets every member read and mark their own notifications. activity.view (T8.4) is the staff timeline.
     */
    private const EXPECTED = [
        'units.view' => ['all', 'all', 'all', 'own'],
        'units.manage' => ['all', 'all', '-', '-'],
        'renters.view' => ['all', 'all', 'all', 'own'],
        'renters.manage' => ['all', 'all', '-', '-'],
        'renters.sensitive.view' => ['all', 'all', '-', 'own'],
        'contracts.view' => ['all', 'all', 'all', 'own'],
        'contracts.manage' => ['all', 'all', '-', '-'],
        'charges.view' => ['all', 'all', 'all', 'own'],
        'charges.manage' => ['all', 'all', '-', '-'],
        'payments.view' => ['all', 'all', 'all', 'own'],
        'payments.submit' => ['-', '-', '-', 'own'],
        'payments.approve' => ['all', 'all', '-', '-'],
        'payments.reverse' => ['all', '-', '-', '-'],
        'receipts.view' => ['all', 'all', 'all', 'own'],
        'deposits.view' => ['all', 'all', 'all', '-'],
        'deposits.manage' => ['all', 'all', '-', '-'],
        'expenses.view' => ['all', 'all', 'all', '-'],
        'expenses.manage' => ['all', 'all', '-', '-'],
        'maintenance.view' => ['all', 'all', '-', 'own'],
        'maintenance.create' => ['all', 'all', '-', 'own'],
        'maintenance.manage' => ['all', 'all', '-', '-'],
        'documents.view' => ['all', 'all', 'all', 'own'],
        'documents.manage' => ['all', 'all', '-', '-'],
        'reports.view' => ['all', 'all', 'all', '-'],
        'notifications.view' => ['all', 'all', '-', 'own'],
        'activity.view' => ['all', 'all', '-', '-'],
        'account.users.manage' => ['all', '-', '-', '-'],
        'account.settings.manage' => ['all', '-', '-', '-'],
        'account.export' => ['all', '-', '-', '-'],
        'account.support.approve' => ['all', '-', '-', '-'],
    ];

    /** @return iterable<string, array{string, string, string}> */
    public static function matrix(): iterable
    {
        foreach (self::EXPECTED as $permission => $cells) {
            foreach (['owner', 'manager', 'accountant', 'renter'] as $index => $role) {
                yield $role . ' ' . $permission => [$role, $permission, $cells[$index]];
            }
        }
    }

    #[DataProvider('matrix')]
    public function testRoleMapMatchesTheDomainTable(string $role, string $permission, string $expected): void
    {
        $scope = RolePermissions::scope($role, $permission);
        self::assertSame(['all' => Scope::Account, 'own' => Scope::Own, '-' => Scope::None][$expected], $scope);

        $authorizer = new Authorizer(new FullAccessModes());
        $context = $this->context($role);
        if ($expected === '-') {
            $this->expectException(PermissionDenied::class);
        }
        $authorizer->authorize($context, $permission);
        $this->addToAssertionCount(1);
    }

    public function testTheMapHasExactlyTheDocumentedPermissions(): void
    {
        self::assertSame(array_keys(self::EXPECTED), RolePermissions::permissions());
        $owner = array_keys(array_filter(self::EXPECTED, static fn (array $cells): bool => $cells[0] !== '-'));
        self::assertSame($owner, (new Authorizer(new FullAccessModes()))->permissions($this->context('owner')));
    }

    public function testUnknownRolesGetNothingAndUnknownPermissionsAreRejected(): void
    {
        self::assertSame([], RolePermissions::granted('system_admin'));
        self::assertSame(Scope::None, RolePermissions::scope('Owner', 'units.view'));
        $this->expectException(InvalidArgumentException::class);
        RolePermissions::scope('owner', 'units.delete');
    }

    public function testRenterGrantsNeedARenterId(): void
    {
        $this->expectException(PermissionDenied::class);
        (new Authorizer(new FullAccessModes()))->authorize(
            new AccountContext(1, 2, 3, 'renter', 'user'),
            'receipts.view'
        );
    }

    public function testRolesCannotGrantAboveThemselves(): void
    {
        self::assertTrue(Role::Owner->canGrant(Role::Owner));
        self::assertTrue(Role::Owner->canGrant(Role::Manager));
        self::assertTrue(Role::Manager->canGrant(Role::Renter));
        self::assertTrue(Role::Manager->canGrant(Role::Manager));
        self::assertFalse(Role::Manager->canGrant(Role::Owner));
        self::assertFalse(Role::Renter->canGrant(Role::Manager));
        self::assertTrue(Role::Manager->canGrant(Role::Accountant));
        self::assertTrue(Role::Accountant->canGrant(Role::Renter));
        self::assertFalse(Role::Accountant->canGrant(Role::Manager));
        self::assertFalse(Role::Renter->canGrant(Role::Accountant));
    }

    public function testReadOnlyRejectsWritesExceptExport(): void
    {
        $authorizer = new Authorizer($this->modes(AccessMode::ReadOnly));
        $authorizer->authorize($this->context('owner'), 'units.view');
        $authorizer->authorize($this->context('owner'), 'account.export', write: true);
        $manager = $this->context('manager');
        $error = $this->failure(fn () => $authorizer->authorize($manager, 'units.manage', write: true));
        self::assertInstanceOf(Conflict::class, $error);
        self::assertSame('account_read_only', $error->errorCode());
    }

    public function testBlockedLeavesOnlyRenterReadsOfReceiptsAndStatement(): void
    {
        $authorizer = new Authorizer($this->modes(AccessMode::Blocked));
        foreach (['receipts.view', 'charges.view', 'payments.view', 'renters.view'] as $permission) {
            $authorizer->authorize($this->context('renter'), $permission);
        }
        $authorizer->authorize($this->context('owner'), 'account.export');
        $authorizer->authorize($this->context('owner'), 'account.export', write: true);
        $error = $this->failure(fn () => $authorizer->authorize($this->context('manager'), 'account.export', true));
        self::assertSame('permission_denied', $error->errorCode());
        $denied = [
            ['owner', 'units.view', false],
            ['manager', 'receipts.view', false],
            ['renter', 'units.view', false],
            ['renter', 'payments.submit', true],
            ['renter', 'receipts.view', true],
        ];
        foreach ($denied as [$role, $permission, $write]) {
            $error = $this->failure(fn () => $authorizer->authorize($this->context($role), $permission, $write));
            self::assertInstanceOf(PermissionDenied::class, $error, $role . ' ' . $permission);
            self::assertSame('account_blocked', $error->errorCode());
            self::assertSame(['support_message' => 'Call support'], $error->details());
        }
    }

    public function testAccessModeRunsBeforeThePermissionGate(): void
    {
        $error = $this->failure(
            fn () => (new Authorizer($this->modes(AccessMode::Blocked)))
                ->authorize($this->context('renter'), 'reports.view')
        );
        self::assertSame('account_blocked', $error->errorCode());
    }

    public function testResourcePolicyFailureIsNotFoundAndEntitlementRunsLast(): void
    {
        $authorizer = new Authorizer(new FullAccessModes());
        /** @var ArrayObject<int, string> $calls */
        $calls = new ArrayObject();
        $policy = new class ($calls) implements ResourcePolicy {
            /** @param ArrayObject<int, string> $calls */
            public function __construct(private readonly ArrayObject $calls, public bool $permit = false)
            {
            }

            public function permits(AccountContext $context): bool
            {
                $this->calls->append('policy');
                return $this->permit;
            }
        };
        $entitlement = new class ($calls) implements Entitlement {
            /** @param ArrayObject<int, string> $calls */
            public function __construct(private readonly ArrayObject $calls)
            {
            }

            public function assert(AccountContext $context): void
            {
                $this->calls->append('entitlement');
                throw new DomainRuleException('plan_limit_reached', 'Limit reached.');
            }
        };

        $error = $this->failure(fn () => $authorizer->authorize(
            $this->context('renter'),
            'maintenance.create',
            true,
            $policy,
            $entitlement
        ));
        self::assertInstanceOf(NotFound::class, $error);
        self::assertSame(['policy'], $calls->getArrayCopy());

        $policy->permit = true;
        $error = $this->failure(fn () => $authorizer->authorize(
            $this->context('renter'),
            'maintenance.create',
            true,
            $policy,
            $entitlement
        ));
        self::assertSame('plan_limit_reached', $error->errorCode());
        self::assertSame(['policy', 'policy', 'entitlement'], $calls->getArrayCopy());

        $calls->exchangeArray([]);
        $this->failure(fn () => $authorizer->authorize($this->context('renter'), 'expenses.view', false, $policy));
        self::assertSame([], $calls->getArrayCopy(), 'The policy never runs for a role that lacks the permission.');
    }

    public function testIdentityWiresTheAuthorizerToTheAccountStanding(): void
    {
        $container = new Container();
        (new ModuleLoader())->load($container, dirname(__DIR__, 2) . '/src/Modules');
        $container->set(AccountStanding::class, new class implements AccountStanding {
            public function of(int $accountId): array
            {
                return ['mode' => 'read_only', 'banner' => null, 'message' => ''];
            }
        });
        $authorizer = $container->get(Authorizer::class);
        self::assertInstanceOf(Authorizer::class, $authorizer);
        self::assertSame($authorizer, $container->get(Authorizer::class));
        $authorizer->authorize($this->context('owner'), 'units.view');
        $error = $this->failure(fn () => $authorizer->authorize($this->context('owner'), 'units.manage', write: true));
        self::assertSame('account_read_only', $error->errorCode());
    }

    private function context(string $role): AccountContext
    {
        return new AccountContext(10, 20, 30, $role, 'user', $role === 'renter' ? 40 : null);
    }

    private function modes(AccessMode $mode): AccessModes
    {
        return new class ($mode) implements AccessModes {
            public function __construct(private readonly AccessMode $mode)
            {
            }

            public function current(AccountContext $context): AccessMode
            {
                return $this->mode;
            }

            public function blockedMessage(AccountContext $context): string
            {
                return 'Call support';
            }
        };
    }

    private function failure(callable $call): ApplicationError
    {
        try {
            $call();
        } catch (ApplicationError $error) {
            return $error;
        }
        self::fail('Expected an authorization failure.');
    }
}
