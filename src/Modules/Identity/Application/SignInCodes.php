<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Application;

use RentalManager\Kernel\Clock\Clock;
use RentalManager\Kernel\Errors\DomainRuleException;
use RentalManager\Kernel\Errors\RateLimited;
use RentalManager\Kernel\Errors\Unauthenticated;
use RentalManager\Kernel\Errors\ValidationFailed;
use RentalManager\Modules\Identity\Domain\LoginIdentifier;
use RentalManager\Modules\Identity\Domain\SignInCode;

/**
 * Sign-in with a one-time code (PLAN T12.4). Asking for a code answers the same whether or not the login exists;
 * a code is six digits, lasts ten minutes, allows five tries and works once, and a new one replaces the old. Wrong
 * codes have their own per-login count and share the per-IP count with wrong passwords, so a login that wrong
 * passwords locked can still sign in with a code.
 */
final class SignInCodes
{
    public function __construct(
        private readonly CodeLogins $logins,
        private readonly SignInCodeStore $codes,
        private readonly SignInCodeSender $sender,
        private readonly SmsGateway $sms,
        private readonly SignInThrottle $throttle,
        private readonly Authenticator $authenticator,
        private readonly Clock $clock
    ) {
    }

    public function send(string $identifier, string $locale): void
    {
        [$type, $value] = self::parse($identifier);
        // Decided by the kind of login alone, so it says nothing about whether this one exists.
        if ($type === LoginIdentifier::MOBILE && !$this->sms->available()) {
            throw new DomainRuleException('sms_unavailable', 'Codes by text message are not available yet.');
        }
        $this->throttle->codeSent($type . ':' . $value);
        $login = $this->logins->find($type, $value);
        if ($login === null) {
            return;
        }
        $code = str_pad((string) random_int(0, 999999), SignInCode::LENGTH, '0', STR_PAD_LEFT);
        $now = $this->clock->now();
        $this->codes->replace(
            $login['user_id'],
            $this->codes->hash($login['user_id'], $code),
            $now->modify('+' . SignInCode::TTL_MINUTES . ' minutes'),
            $now
        );
        if ($type === LoginIdentifier::MOBILE) {
            $this->sms->send($value, 'Rental Manager: ' . $code);
            return;
        }
        $this->sender->email($login['email'] ?? $value, $code, $locale === 'en' ? 'en' : 'ar');
    }

    /** @return array{user_id: int, nonce: string} */
    public function verify(string $identifier, string $code, bool $remember): array
    {
        [$type, $value] = self::parse($identifier);
        $key = $type . ':' . $value;
        $retry = $this->throttle->blocked($key);
        if ($retry !== null) {
            throw new RateLimited($retry);
        }
        $login = $this->logins->find($type, $value);
        $current = $login === null ? null : $this->codes->current($login['user_id']);
        $now = $this->clock->now();
        if ($login === null || $current === null || !$current->usable($now) || !SignInCode::wellFormed($code)) {
            $this->throttle->failed($key);
            throw new Unauthenticated('invalid_code', 'The code is wrong or has expired.');
        }
        if (!hash_equals($current->hash, $this->codes->hash($login['user_id'], $code))) {
            $this->codes->failed($current->id);
            $this->throttle->failed($key);
            throw new Unauthenticated('invalid_code', 'The code is wrong or has expired.');
        }
        if (!$this->codes->consume($current->id, $now)) {
            throw new Unauthenticated('invalid_code', 'The code is wrong or has expired.');
        }
        $this->throttle->succeeded($key);
        $this->logins->signIn($login['user_id'], $remember);
        return ['user_id' => $login['user_id'], 'nonce' => $this->authenticator->restNonce()];
    }

    /** @return array{0: string, 1: string} */
    private static function parse(string $identifier): array
    {
        $parsed = LoginIdentifier::parse($identifier);
        if ($parsed === null) {
            throw ValidationFailed::fields(['identifier' => 'invalid']);
        }
        return $parsed;
    }
}
