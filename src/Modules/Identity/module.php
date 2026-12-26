<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity;

use RentalManager\Kernel\Clock\Clock;
use RentalManager\Kernel\Container\Container;
use RentalManager\Kernel\Container\Lifetime;
use RentalManager\Kernel\Container\ModuleDefinition;
use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Db\TablePrefix;
use RentalManager\Kernel\Entitlements\StaffMeter;
use RentalManager\Kernel\Http\RateLimit;
use RentalManager\Kernel\Http\Route;
use RentalManager\Kernel\Id\Ulid;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Modules\Identity\Api\Authorizer;
use RentalManager\Modules\Identity\Api\Memberships;
use RentalManager\Modules\Identity\Api\Recipients;
use RentalManager\Modules\Identity\Api\RenterPortal;
use RentalManager\Modules\Identity\Api\SupportRequests;
use RentalManager\Modules\Identity\Api\SupportSessions;
use RentalManager\Modules\Identity\Api\UserMemberships;
use RentalManager\Modules\Identity\Application\AcceptInvitation;
use RentalManager\Modules\Identity\Application\AccessModes;
use RentalManager\Modules\Identity\Application\Authenticator;
use RentalManager\Modules\Identity\Application\ChangeMemberRole;
use RentalManager\Modules\Identity\Application\CompleteInvitation;
use RentalManager\Modules\Identity\Application\CreateInvitation;
use RentalManager\Modules\Identity\Application\DecideSupport;
use RentalManager\Modules\Identity\Application\ListSupportGrants;
use RentalManager\Modules\Identity\Application\RequestSupport;
use RentalManager\Modules\Identity\Application\SupportGrantStore;
use RentalManager\Modules\Identity\Application\StaffQuota;
use RentalManager\Modules\Identity\Application\StandingAccessModes;
use RentalManager\Modules\Identity\Application\CreateRenterInvitation;
use RentalManager\Modules\Identity\Application\InvitationCompletion;
use RentalManager\Modules\Identity\Application\InvitationLookup;
use RentalManager\Modules\Identity\Application\InvitationStore;
use RentalManager\Modules\Identity\Application\ListInvitations;
use RentalManager\Modules\Identity\Application\ListMembers;
use RentalManager\Modules\Identity\Application\LogIn;
use RentalManager\Modules\Identity\Application\LogOut;
use RentalManager\Modules\Identity\Application\LoginIdentifiers;
use RentalManager\Modules\Identity\Application\MemberProfiles;
use RentalManager\Modules\Identity\Application\MembershipStore;
use RentalManager\Modules\Identity\Application\RemoveMembership;
use RentalManager\Modules\Identity\Application\RevokeInvitation;
use RentalManager\Modules\Identity\Application\Sessions;
use RentalManager\Modules\Identity\Application\UserAccounts;
use RentalManager\Modules\Identity\Infrastructure\CrossAccount\WpdbInvitationLookup;
use RentalManager\Modules\Identity\Infrastructure\CrossAccount\WpdbSupportSessions;
use RentalManager\Modules\Identity\Infrastructure\CrossAccount\WpdbUserMemberships;
use RentalManager\Modules\Identity\Infrastructure\ScopedSupportRequests;
use RentalManager\Modules\Identity\Infrastructure\WpdbSupportGrants;
use RentalManager\Modules\Identity\Infrastructure\LoginThrottle;
use RentalManager\Modules\Identity\Infrastructure\MobileLoginFilter;
use RentalManager\Modules\Identity\Infrastructure\ScopedInvitationCompletion;
use RentalManager\Modules\Identity\Infrastructure\WordPress\Hardening;
use RentalManager\Modules\Identity\Infrastructure\WpAuthenticator;
use RentalManager\Modules\Identity\Infrastructure\WpdbInvitations;
use RentalManager\Modules\Identity\Infrastructure\WpdbLoginIdentifiers;
use RentalManager\Modules\Identity\Infrastructure\WpdbMemberships;
use RentalManager\Modules\Identity\Infrastructure\WpdbRecipients;
use RentalManager\Modules\Identity\Infrastructure\WpdbRenterPortal;
use RentalManager\Modules\Identity\Infrastructure\WpMemberProfiles;
use RentalManager\Modules\Identity\Infrastructure\WpSessions;
use RentalManager\Modules\Identity\Infrastructure\WpUserAccounts;
use RentalManager\Modules\Identity\Application\CodeLogins;
use RentalManager\Modules\Identity\Application\SignInCodes;
use RentalManager\Modules\Identity\Application\SignInCodeSender;
use RentalManager\Modules\Identity\Application\SignInCodeStore;
use RentalManager\Modules\Identity\Application\SignInThrottle;
use RentalManager\Modules\Identity\Application\SmsGateway;
use RentalManager\Modules\Identity\Infrastructure\NoSmsGateway;
use RentalManager\Modules\Identity\Infrastructure\WpCodeLogins;
use RentalManager\Modules\Identity\Infrastructure\WpdbSignInCodes;
use RentalManager\Modules\Identity\Infrastructure\WpMailSignInCodes;
use RentalManager\Modules\Identity\Presentation\AuthController;
use RentalManager\Modules\Identity\Presentation\InvitationsController;
use RentalManager\Modules\Identity\Presentation\MembersController;
use RentalManager\Modules\Identity\Presentation\SupportGrantsController;

$id = '(?P<id>[^/]+)';

return new ModuleDefinition(
    'Identity',
    static function (Container $root): void {
        $table = static function (Container $c, string $suffix): string {
            /** @var TablePrefix $prefix */
            $prefix = $c->get(TablePrefix::class);
            return $prefix->table($suffix);
        };
        $connection = static function (Container $c): Connection {
            /** @var Connection $connection */
            $connection = $c->get(Connection::class);
            return $connection;
        };

        $root->set(AccessModes::class, StandingAccessModes::class);
        $root->factory(Authorizer::class, static function (Container $c): Authorizer {
            /** @var AccessModes $modes */
            $modes = $c->get(AccessModes::class);
            return new Authorizer($modes);
        });
        $root->factory(
            UserMemberships::class,
            static fn (Container $c): UserMemberships => new WpdbUserMemberships(
                $connection($c),
                $table($c, 'memberships')
            )
        );
        $memberships = static function (Container $scope) use ($connection, $table): WpdbMemberships {
            /** @var AccountContext $context */
            $context = $scope->get(AccountContext::class);
            /** @var Clock $clock */
            $clock = $scope->get(Clock::class);
            /** @var Ulid $ids */
            $ids = $scope->get(Ulid::class);
            return new WpdbMemberships($connection($scope), $context, $table($scope, 'memberships'), $clock, $ids);
        };
        $root->factory(Memberships::class, $memberships, Lifetime::Scoped);
        $root->factory(MembershipStore::class, $memberships, Lifetime::Scoped);
        $root->factory(InvitationStore::class, static function (Container $scope) use ($connection, $table) {
            /** @var AccountContext $context */
            $context = $scope->get(AccountContext::class);
            /** @var Ulid $ids */
            $ids = $scope->get(Ulid::class);
            /** @var Clock $clock */
            $clock = $scope->get(Clock::class);
            return new WpdbInvitations($connection($scope), $context, $table($scope, 'invitations'), $ids, $clock);
        }, Lifetime::Scoped);
        $root->factory(
            InvitationLookup::class,
            static fn (Container $c): InvitationLookup => new WpdbInvitationLookup(
                $connection($c),
                $table($c, 'invitations')
            )
        );
        $root->factory(
            LoginIdentifiers::class,
            static fn (Container $c): LoginIdentifiers => new WpdbLoginIdentifiers(
                $connection($c),
                $table($c, 'login_identifiers')
            )
        );
        $root->factory(
            MemberProfiles::class,
            static fn (Container $c): MemberProfiles => new WpMemberProfiles(
                $connection($c),
                $table($c, 'login_identifiers')
            )
        );
        $root->set(UserAccounts::class, WpUserAccounts::class);
        $root->factory(
            InvitationCompletion::class,
            static fn (Container $c): InvitationCompletion => new ScopedInvitationCompletion($c)
        );
        $root->set(Authenticator::class, new WpAuthenticator());
        $root->set(MobileLoginFilter::class, MobileLoginFilter::class);
        $root->set(LoginThrottle::class, LoginThrottle::class);
        $root->set(SignInThrottle::class, LoginThrottle::class);
        $root->factory(
            SignInCodeStore::class,
            static fn (Container $c): SignInCodeStore => new WpdbSignInCodes(
                $connection($c),
                $table($c, 'sign_in_codes')
            )
        );
        $root->set(SignInCodeSender::class, new WpMailSignInCodes());
        $root->set(SmsGateway::class, new NoSmsGateway());
        $root->set(CodeLogins::class, WpCodeLogins::class);
        $root->set(SignInCodes::class, SignInCodes::class);
        $root->set(Hardening::class, new Hardening());
        $root->set(Sessions::class, WpSessions::class);

        $root->set(StaffQuota::class, StaffQuota::class, Lifetime::Scoped);
        $root->set(StaffMeter::class, StaffQuota::class, Lifetime::Scoped);
        $root->set(CreateInvitation::class, CreateInvitation::class, Lifetime::Scoped);
        $root->set(CreateRenterInvitation::class, CreateRenterInvitation::class, Lifetime::Scoped);
        $root->factory(RenterPortal::class, static function (Container $scope) use ($connection, $table): RenterPortal {
            /** @var AccountContext $context */
            $context = $scope->get(AccountContext::class);
            /** @var Clock $clock */
            $clock = $scope->get(Clock::class);
            /** @var CreateRenterInvitation $create */
            $create = $scope->get(CreateRenterInvitation::class);
            return new WpdbRenterPortal(
                $connection($scope),
                $context,
                $table($scope, 'memberships'),
                $table($scope, 'invitations'),
                $clock,
                $create
            );
        }, Lifetime::Scoped);
        $root->factory(Recipients::class, static function (Container $scope) use ($connection, $table): Recipients {
            /** @var AccountContext $context */
            $context = $scope->get(AccountContext::class);
            return new WpdbRecipients($connection($scope), $context, $table($scope, 'memberships'));
        }, Lifetime::Scoped);
        $root->set(RevokeInvitation::class, RevokeInvitation::class, Lifetime::Scoped);
        $root->set(ListInvitations::class, ListInvitations::class, Lifetime::Scoped);
        $root->set(CompleteInvitation::class, CompleteInvitation::class, Lifetime::Scoped);
        $root->set(RemoveMembership::class, RemoveMembership::class, Lifetime::Scoped);
        $root->set(ListMembers::class, ListMembers::class, Lifetime::Scoped);
        $root->set(ChangeMemberRole::class, ChangeMemberRole::class, Lifetime::Scoped);
        $root->set(MembersController::class, MembersController::class, Lifetime::Scoped);
        $root->set(InvitationsController::class, InvitationsController::class, Lifetime::Scoped);
        $sessions = static function (Container $c) use ($connection, $table): SupportSessions {
            /** @var Clock $clock */
            $clock = $c->get(Clock::class);
            return new WpdbSupportSessions($connection($c), $table($c, 'support_grants'), $clock);
        };
        $root->factory(SupportSessions::class, $sessions);
        $root->factory(SupportGrantStore::class, static function (Container $scope) use ($connection, $table) {
            /** @var AccountContext $context */
            $context = $scope->get(AccountContext::class);
            /** @var Ulid $ids */
            $ids = $scope->get(Ulid::class);
            return new WpdbSupportGrants($connection($scope), $context, $table($scope, 'support_grants'), $ids);
        }, Lifetime::Scoped);
        foreach (
            [RequestSupport::class, DecideSupport::class, ListSupportGrants::class,
            SupportGrantsController::class] as $service
        ) {
            $root->set($service, $service, Lifetime::Scoped);
        }
        $root->set(SupportRequests::class, ScopedSupportRequests::class, Lifetime::Scoped);
        $root->set(AcceptInvitation::class, AcceptInvitation::class);
        $root->set(LogIn::class, LogIn::class);
        $root->set(LogOut::class, LogOut::class);
        $root->set(AuthController::class, AuthController::class);
    },
    routes: [
        new Route('GET', '/members', MembersController::class, 'index', 'account.users.manage'),
        new Route('PATCH', '/members/' . $id, MembersController::class, 'update', 'account.users.manage'),
        new Route('DELETE', '/members/' . $id, MembersController::class, 'remove', 'account.users.manage'),
        new Route('GET', '/support-grants', SupportGrantsController::class, 'index', 'account.support.approve'),
        new Route(
            'POST',
            '/support-grants/' . $id . '/approve',
            SupportGrantsController::class,
            'approve',
            'account.support.approve'
        ),
        new Route(
            'POST',
            '/support-grants/' . $id . '/reject',
            SupportGrantsController::class,
            'reject',
            'account.support.approve'
        ),
        new Route(
            'POST',
            '/support-grants/' . $id . '/revoke',
            SupportGrantsController::class,
            'revoke',
            'account.support.approve'
        ),
        new Route('GET', '/invitations', InvitationsController::class, 'index', 'account.users.manage'),
        new Route('POST', '/invitations', InvitationsController::class, 'create', 'account.users.manage'),
        new Route('DELETE', '/invitations/' . $id, InvitationsController::class, 'revoke', 'account.users.manage'),
        new Route(
            'POST',
            '/invitations/accept',
            AuthController::class,
            'acceptInvitation',
            public: true,
            rateLimit: new RateLimit(10, 60)
        ),
        new Route(
            'POST',
            '/auth/login',
            AuthController::class,
            'login',
            public: true,
            rateLimit: new RateLimit(10, 60)
        ),
        new Route(
            'POST',
            '/auth/code',
            AuthController::class,
            'sendCode',
            public: true,
            rateLimit: new RateLimit(5, 600)
        ),
        new Route(
            'POST',
            '/auth/code/verify',
            AuthController::class,
            'verifyCode',
            public: true,
            rateLimit: new RateLimit(10, 60)
        ),
        new Route(
            'POST',
            '/auth/password',
            AuthController::class,
            'resetPassword',
            public: true,
            rateLimit: new RateLimit(10, 60)
        ),
        new Route('POST', '/auth/logout', AuthController::class, 'logout', public: true),
    ],
    hooks: static function (Container $root): void {
        /** @var MobileLoginFilter $filter */
        $filter = $root->get(MobileLoginFilter::class);
        MobileLoginFilter::register($filter);
        /** @var LoginThrottle $throttle */
        $throttle = $root->get(LoginThrottle::class);
        LoginThrottle::register($throttle);
        /** @var Hardening $hardening */
        $hardening = $root->get(Hardening::class);
        Hardening::register($hardening);
        WpAuthenticator::registerNonceRefresh();
    }
);
