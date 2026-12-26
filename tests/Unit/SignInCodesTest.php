<?php

declare(strict_types=1);

namespace RentalManager\Tests\Unit;

use DateTimeImmutable;
use LogicException;
use PHPUnit\Framework\TestCase;
use RentalManager\Kernel\Clock\FrozenClock;
use RentalManager\Kernel\Errors\DomainRuleException;
use RentalManager\Kernel\Errors\RateLimited;
use RentalManager\Kernel\Errors\Unauthenticated;
use RentalManager\Kernel\Errors\ValidationFailed;
use RentalManager\Modules\Identity\Application\Authenticator;
use RentalManager\Modules\Identity\Application\CodeLogins;
use RentalManager\Modules\Identity\Application\SignInCodes;
use RentalManager\Modules\Identity\Application\SignInCodeSender;
use RentalManager\Modules\Identity\Application\SignInCodeStore;
use RentalManager\Modules\Identity\Application\SignInThrottle;
use RentalManager\Modules\Identity\Application\SmsGateway;
use RentalManager\Modules\Identity\Domain\SignInCode;

final class SignInCodesTest extends TestCase
{
    public function testMobileLoginsNeedAnSmsProviderAndGetTheCodeByTextOnceOneExists(): void
    {
        $sms = new class implements SmsGateway {
            public bool $on = false;
            /** @var list<array{string, string}> */
            public array $sent = [];

            public function available(): bool
            {
                return $this->on;
            }

            public function send(string $mobile, string $message): void
            {
                $this->sent[] = [$mobile, $message];
            }
        };
        $codes = $this->codes($sms);
        try {
            $codes->send('01001234567', 'ar');
            self::fail('A mobile login got a code without an SMS provider.');
        } catch (DomainRuleException $error) {
            self::assertSame('sms_unavailable', $error->errorCode());
        }
        $sms->on = true;
        $codes->send('01001234567', 'ar');
        self::assertCount(1, $sms->sent);
        self::assertSame('+201001234567', $sms->sent[0][0]);
        self::assertMatchesRegularExpression('/^Rental Manager: \d{6}$/D', $sms->sent[0][1]);
    }

    public function testALockedLoginIsRefusedBeforeTheCodeIsLookedAt(): void
    {
        $sms = new class implements SmsGateway {
            public function available(): bool
            {
                return false;
            }

            public function send(string $mobile, string $message): void
            {
            }
        };
        $this->expectException(RateLimited::class);
        $this->codes($sms, 120)->verify('a@example.test', '123456', false);
    }

    public function testANewPasswordNeedsEightCharactersAGoodCodeAndAnOpenLogin(): void
    {
        $sms = new class implements SmsGateway {
            public function available(): bool
            {
                return false;
            }

            public function send(string $mobile, string $message): void
            {
            }
        };
        $refusals = [
            [ValidationFailed::class, null, 'سبعة ٧'],
            [ValidationFailed::class, null, str_repeat('a', 201)],
            [Unauthenticated::class, null, 'long enough'],
            [RateLimited::class, 120, 'long enough'],
        ];
        foreach ($refusals as [$expected, $locked, $password]) {
            try {
                $this->codes($sms, $locked)->resetPassword('a@example.test', '123456', $password, 'ar');
                self::fail('The password was changed.');
            } catch (ValidationFailed | Unauthenticated | RateLimited $error) {
                self::assertInstanceOf($expected, $error);
            }
        }
    }

    public function testCodesAreUsableOnlyUnusedUnexpiredAndWithTriesLeft(): void
    {
        $now = new DateTimeImmutable('2026-12-17 10:00:00');
        $later = $now->modify('+10 minutes');
        self::assertTrue((new SignInCode(1, 1, 'h', 4, $later, null))->usable($now));
        self::assertFalse((new SignInCode(1, 1, 'h', 5, $later, null))->usable($now));
        self::assertFalse((new SignInCode(1, 1, 'h', 0, $now, null))->usable($now));
        self::assertFalse((new SignInCode(1, 1, 'h', 0, $later, $now))->usable($now));
        self::assertTrue(SignInCode::wellFormed('012345'));
        self::assertFalse(SignInCode::wellFormed('12345'));
        self::assertFalse(SignInCode::wellFormed('12345a'));
    }

    private function codes(SmsGateway $sms, ?int $locked = null): SignInCodes
    {
        $logins = new class implements CodeLogins {
            public function find(string $type, string $value): ?array
            {
                return ['user_id' => 7, 'email' => null];
            }

            public function signIn(int $userId, bool $remember): void
            {
            }

            public function changePassword(int $userId, string $password): void
            {
                throw new LogicException('No password may change in these tests.');
            }
        };
        $store = new class implements SignInCodeStore {
            public function hash(int $userId, string $code): string
            {
                return hash('sha256', $userId . '|' . $code);
            }

            public function replace(
                int $userId,
                string $hash,
                DateTimeImmutable $expiresAt,
                DateTimeImmutable $now
            ): void {
            }

            public function current(int $userId): ?SignInCode
            {
                return null;
            }

            public function failed(int $id): void
            {
            }

            public function consume(int $id, DateTimeImmutable $now): bool
            {
                return true;
            }
        };
        $sender = new class implements SignInCodeSender {
            public function email(string $to, string $code, string $locale, bool $forPassword = false): void
            {
            }

            public function passwordChanged(string $to, string $locale): void
            {
            }
        };
        $throttle = new class ($locked) implements SignInThrottle {
            public function __construct(private readonly ?int $locked)
            {
            }

            public function blocked(string $login): ?int
            {
                return $this->locked;
            }

            public function failed(string $login): void
            {
            }

            public function succeeded(string $login): void
            {
            }

            public function codeSent(string $login): void
            {
            }
        };
        $authenticator = new class implements Authenticator {
            public function signIn(string $login, string $password, bool $remember): ?int
            {
                return null;
            }

            public function restNonce(): string
            {
                return 'nonce';
            }

            public function signOut(): void
            {
            }
        };
        return new SignInCodes(
            $logins,
            $store,
            $sender,
            $sms,
            $throttle,
            $authenticator,
            new FrozenClock(new DateTimeImmutable('2026-12-17 10:00:00'))
        );
    }
}
