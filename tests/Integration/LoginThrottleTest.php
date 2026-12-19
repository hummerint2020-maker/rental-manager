<?php

declare(strict_types=1);

namespace RentalManager\Tests\Integration;

use DateTimeImmutable;
use RentalManager\Kernel\Clock\FrozenClock;
use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Http\RateLimiter;
use RentalManager\Modules\Identity\Infrastructure\LoginThrottle;
use RentalManager\Tests\Support\DatabaseTestCase;
use WP_Error;
use WP_User;

final class LoginThrottleTest extends DatabaseTestCase
{
    private const START = '2026-12-01T10:00:00Z';
    private ?string $peer = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->peer = isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : null;
        unset($_SERVER['REMOTE_ADDR']);
    }

    protected function tearDown(): void
    {
        if ($this->peer === null) {
            unset($_SERVER['REMOTE_ADDR']);
        } else {
            $_SERVER['REMOTE_ADDR'] = $this->peer;
        }
        parent::tearDown();
    }

    public function testFiveFailuresLockTheLoginEvenForTheRightPasswordUntilTheWindowEnds(): void
    {
        $throttle = $this->throttle(self::START);
        for ($i = 0; $i < 5; $i++) {
            self::assertTrue(is_wp_error($throttle->authenticate($this->failure(), 'Owner@Example.test', 'wrong')));
        }
        $locked = $throttle->authenticate($this->success(), 'owner@example.test', 'right');
        self::assertInstanceOf(WP_Error::class, $locked);
        self::assertSame(LoginThrottle::LOCKED, $locked->get_error_code());
        $data = $locked->get_error_data();
        self::assertIsArray($data);
        self::assertGreaterThan(0, $data['retry_after']);
        self::assertLessThanOrEqual(900, $data['retry_after']);

        self::assertInstanceOf(WP_User::class, $throttle->authenticate($this->success(), 'other@example.test', 'x'));

        $later = $this->throttle('2026-12-01T10:15:00Z');
        self::assertInstanceOf(WP_User::class, $later->authenticate($this->success(), 'owner@example.test', 'right'));
    }

    public function testASuccessClearsTheCountAndMobileFormsShareOneCount(): void
    {
        $throttle = $this->throttle(self::START);
        foreach (['01012345678', '+201012345678', '00201012345678', '010 1234 5678'] as $login) {
            $throttle->authenticate($this->failure(), $login, 'wrong');
        }
        self::assertInstanceOf(WP_User::class, $throttle->authenticate($this->success(), '01012345678', 'right'));
        for ($i = 0; $i < 4; $i++) {
            $throttle->authenticate($this->failure(), '+201012345678', 'wrong');
        }
        self::assertInstanceOf(WP_User::class, $throttle->authenticate($this->success(), '01012345678', 'right'));

        for ($i = 0; $i < 5; $i++) {
            $throttle->authenticate($this->failure(), '01012345678', 'wrong');
        }
        $locked = $throttle->authenticate($this->success(), '+201012345678', 'right');
        self::assertInstanceOf(WP_Error::class, $locked);
        self::assertSame(LoginThrottle::LOCKED, $locked->get_error_code());
    }

    public function testOneAddressIsLockedAfterAHundredFailuresAcrossLogins(): void
    {
        $_SERVER['REMOTE_ADDR'] = '203.0.113.9';
        $throttle = $this->throttle(self::START);
        self::assertSame([100, 900], LoginThrottle::PER_IP);
        for ($i = 0; $i < 99; $i++) {
            $throttle->authenticate($this->failure(), 'user' . $i . '@example.test', 'wrong');
        }
        $allowed = $throttle->authenticate($this->success(), 'fresh@example.test', 'right');
        self::assertInstanceOf(WP_User::class, $allowed);
        $throttle->authenticate($this->failure(), 'last@example.test', 'wrong');
        $locked = $throttle->authenticate($this->success(), 'fresh@example.test', 'right');
        self::assertInstanceOf(WP_Error::class, $locked);
        self::assertSame(LoginThrottle::LOCKED, $locked->get_error_code());

        $_SERVER['REMOTE_ADDR'] = '203.0.113.10';
        $allowed = $throttle->authenticate($this->success(), 'fresh@example.test', 'right');
        self::assertInstanceOf(WP_User::class, $allowed);
    }

    public function testRequestsWithoutCredentialsAreNotCounted(): void
    {
        $throttle = $this->throttle(self::START);
        for ($i = 0; $i < 10; $i++) {
            self::assertNull($throttle->authenticate(null, 'owner@example.test', ''));
            self::assertNull($throttle->authenticate(null, '', 'secret'));
        }
        $allowed = $throttle->authenticate($this->success(), 'owner@example.test', 'right');
        self::assertInstanceOf(WP_User::class, $allowed);
    }

    private function throttle(string $now): LoginThrottle
    {
        $clock = new FrozenClock(new DateTimeImmutable($now));
        $limiter = new RateLimiter(new Connection($this->db), $this->db->prefix . 'rm_rate_limits', $clock);
        return new LoginThrottle($limiter);
    }

    private function failure(): WP_Error
    {
        return new WP_Error('invalid_credentials', '');
    }

    private function success(): WP_User
    {
        return new WP_User();
    }
}
