<?php

declare(strict_types=1);

namespace RentalManager\Tests\Api;

use RentalManager\Kernel\Http\Route;
use RentalManager\Kernel\Kernel;
use RentalManager\Tests\Support\DatabaseTestCase;
use RentalManager\Tests\Support\World;
use WP_REST_Request;
use WP_Session_Tokens;

/** Sign-in with a one-time code (PLAN T12.4). */
final class SignInCodesTest extends DatabaseTestCase
{
    private World $world;
    /** @var list<array<string, mixed>> */
    private array $mails = [];
    private string $email;

    protected function setUp(): void
    {
        parent::setUp();
        Kernel::boot();
        $GLOBALS['wp_rest_server'] = null;
        add_filter('send_auth_cookies', '__return_false');
        add_filter('pre_wp_mail', [$this, 'capture'], 10, 2);
        $this->world = new World($this->db);
        $user = get_userdata($this->world->a->user('manager'));
        self::assertNotFalse($user);
        $this->email = $user->user_email;
    }

    protected function tearDown(): void
    {
        remove_filter('pre_wp_mail', [$this, 'capture']);
        wp_set_current_user(0);
        $GLOBALS['wp_rest_server'] = null;
        parent::tearDown();
    }

    /** @param array<string, mixed> $mail */
    public function capture(mixed $short, array $mail): bool
    {
        $this->mails[] = $mail;
        return true;
    }

    public function testACodeByEmailSignsInOnceAndPasswordsStillWork(): void
    {
        [$status, $body] = $this->call('/auth/code', ['identifier' => strtoupper($this->email), 'locale' => 'en']);
        self::assertSame(202, $status);
        self::assertSame(['sent' => true], $body['data']);
        self::assertCount(1, $this->mails);
        self::assertSame($this->email, $this->mails[0]['to']);
        self::assertSame('Your Rental Manager sign-in code', $this->mails[0]['subject']);
        $code = $this->code();
        $stored = (string) $this->db->get_var($this->db->prepare(
            'SELECT code_hash FROM %i WHERE user_id = %d',
            $this->db->prefix . 'rm_sign_in_codes',
            $this->world->a->user('manager')
        ));
        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/D', $stored);
        self::assertStringNotContainsString($code, $stored);

        [$status, $body] = $this->call('/auth/code/verify', ['identifier' => $this->email, 'code' => $code]);
        self::assertSame(200, $status);
        self::assertNotSame('', $body['data']['nonce']);
        self::assertSame($this->world->a->user('manager'), get_current_user_id());

        wp_set_current_user(0);
        [$status, $body] = $this->call('/auth/code/verify', ['identifier' => $this->email, 'code' => $code]);
        self::assertSame(401, $status);
        self::assertSame('invalid_code', $body['error']['code']);

        wp_set_password('a long password', $this->world->a->user('manager'));
        [$status] = $this->call('/auth/login', ['identifier' => $this->email, 'password' => 'a long password']);
        self::assertSame(200, $status);
    }

    public function testExpiredAndReplacedCodesFail(): void
    {
        $this->call('/auth/code', ['identifier' => $this->email]);
        $first = $this->code();
        self::assertStringContainsString('رمز الدخول', (string) $this->mails[0]['subject']);
        $this->call('/auth/code', ['identifier' => $this->email]);
        $second = $this->code();
        if ($first !== $second) {
            [$status] = $this->call('/auth/code/verify', ['identifier' => $this->email, 'code' => $first]);
            self::assertSame(401, $status);
        }
        $this->db->query($this->db->prepare(
            'UPDATE %i SET expires_at = %s',
            $this->db->prefix . 'rm_sign_in_codes',
            gmdate('Y-m-d H:i:s', time() - 1)
        ));
        [$status] = $this->call('/auth/code/verify', ['identifier' => $this->email, 'code' => $second]);
        self::assertSame(401, $status);
        self::assertSame(0, get_current_user_id());
    }

    public function testFiveWrongCodesEndTheCodeAndLockTheLogin(): void
    {
        $this->call('/auth/code', ['identifier' => $this->email]);
        $code = $this->code();
        $wrong = str_pad((string) (((int) $code + 1) % 1000000), 6, '0', STR_PAD_LEFT);
        for ($try = 0; $try < 5; ++$try) {
            [$status] = $this->call('/auth/code/verify', ['identifier' => $this->email, 'code' => $wrong]);
            self::assertSame(401, $status);
        }
        self::assertSame(5, (int) $this->db->get_var($this->db->prepare(
            'SELECT attempts FROM %i WHERE user_id = %d',
            $this->db->prefix . 'rm_sign_in_codes',
            $this->world->a->user('manager')
        )));
        [$status] = $this->call('/auth/code/verify', ['identifier' => $this->email, 'code' => $code]);
        self::assertSame(429, $status);
        self::assertSame(0, get_current_user_id());

        // Once the login's window is cleared the code is still spent.
        $this->db->query($this->db->prepare('DELETE FROM %i', $this->db->prefix . 'rm_rate_limits'));
        [$status] = $this->call('/auth/code/verify', ['identifier' => $this->email, 'code' => $code]);
        self::assertSame(401, $status);
    }

    public function testALoginLockedByWrongPasswordsCanStillSignInWithACode(): void
    {
        wp_set_password('a long password', $this->world->a->user('manager'));
        for ($try = 0; $try < 5; ++$try) {
            [$status] = $this->call('/auth/login', ['identifier' => $this->email, 'password' => 'wrong password']);
            self::assertSame(401, $status);
        }
        [$status] = $this->call('/auth/login', ['identifier' => $this->email, 'password' => 'a long password']);
        self::assertSame(429, $status);

        $this->call('/auth/code', ['identifier' => $this->email]);
        [$status] = $this->call('/auth/code/verify', ['identifier' => $this->email, 'code' => $this->code()]);
        self::assertSame(200, $status);
        self::assertSame($this->world->a->user('manager'), get_current_user_id());

        // The code sign-in cleared the password count too.
        wp_set_current_user(0);
        [$status] = $this->call('/auth/login', ['identifier' => $this->email, 'password' => 'a long password']);
        self::assertSame(200, $status);
    }

    public function testUnknownLoginsGetTheSameAnswerAndMobilesNeedAProvider(): void
    {
        [$status, $body] = $this->call('/auth/code', ['identifier' => 'nobody@example.test']);
        self::assertSame(202, $status);
        self::assertSame(['sent' => true], $body['data']);
        self::assertSame([], $this->mails);
        [$status] = $this->call('/auth/code/verify', ['identifier' => 'nobody@example.test', 'code' => '123456']);
        self::assertSame(401, $status);

        [$status, $body] = $this->call('/auth/code', ['identifier' => '01001234567']);
        self::assertSame(422, $status);
        self::assertSame('sms_unavailable', $body['error']['code']);
        [$status] = $this->call('/auth/code', ['identifier' => 'not a login']);
        self::assertSame(400, $status);
    }

    public function testALoginGetsThreeCodesIn15Minutes(): void
    {
        for ($sent = 0; $sent < 3; ++$sent) {
            [$status] = $this->call('/auth/code', ['identifier' => 'nobody@example.test']);
            self::assertSame(202, $status);
        }
        [$status] = $this->call('/auth/code', ['identifier' => 'nobody@example.test']);
        self::assertSame(429, $status);
    }

    public function testAForgottenPasswordIsReplacedWithACodeAndEverySessionEnds(): void
    {
        $user = $this->world->a->user('manager');
        wp_set_password('the old password', $user);
        WP_Session_Tokens::get_instance($user)->create(time() + 3600);
        $ask = ['identifier' => $this->email, 'for_password' => true, 'locale' => 'en'];
        [$status, $body] = $this->call('/auth/code', $ask);
        self::assertSame([202, ['sent' => true]], [$status, $body['data']]);
        self::assertSame('Your Rental Manager password code', $this->mails[0]['subject']);
        $code = $this->code();

        $new = ['identifier' => $this->email, 'code' => $code, 'password' => ' Nile bridge 42 ', 'locale' => 'en'];
        [$status, $body] = $this->call('/auth/password', ['password' => 'short'] + $new);
        self::assertSame([400, 'too_short'], [$status, $body['error']['details']['fields']['password']]);
        self::assertTrue(wp_check_password('the old password', $this->hash($user), $user));

        [$status, $body] = $this->call('/auth/password', $new);
        self::assertSame(200, $status, 'A short password does not spend the code.');
        self::assertNotSame('', $body['data']['nonce']);
        self::assertSame($user, get_current_user_id());
        self::assertCount(1, WP_Session_Tokens::get_instance($user)->get_all(), 'Only the new session is left.');
        self::assertCount(2, $this->mails);
        self::assertSame($this->email, $this->mails[1]['to']);
        self::assertSame('Your Rental Manager password was changed', $this->mails[1]['subject']);
        self::assertStringNotContainsString('Nile bridge', (string) $this->mails[1]['message']);

        wp_set_current_user(0);
        [$status] = $this->call('/auth/password', ['password' => 'another password'] + $new);
        self::assertSame(401, $status, 'The code works once.');
        [$status] = $this->call('/auth/login', ['identifier' => $this->email, 'password' => 'the old password']);
        self::assertSame(401, $status);
        [$status] = $this->call('/auth/login', ['identifier' => $this->email, 'password' => ' Nile bridge 42 ']);
        self::assertSame(200, $status, 'The password is kept as typed.');
    }

    public function testAForgottenPasswordTellsNothingAboutLoginsAndKeepsTheirLimits(): void
    {
        $user = $this->world->a->user('manager');
        wp_set_password('the old password', $user);
        foreach ([$this->email, 'nobody@example.test'] as $login) {
            [$status, $body] = $this->call('/auth/code', ['identifier' => $login, 'for_password' => true]);
            self::assertSame([202, ['sent' => true]], [$status, $body['data']], $login);
        }
        self::assertCount(1, $this->mails);
        $code = $this->code();
        $wrong = str_pad((string) (((int) $code + 1) % 1000000), 6, '0', STR_PAD_LEFT);
        $try = ['code' => $wrong, 'password' => 'a new password'];
        for ($count = 0; $count < 5; ++$count) {
            [$status, $body] = $this->call('/auth/password', ['identifier' => $this->email] + $try);
            self::assertSame([401, 'invalid_code'], [$status, $body['error']['code']]);
        }
        $nobody = ['identifier' => 'nobody@example.test'];
        [$status, $body] = $this->call('/auth/password', $nobody + $try);
        self::assertSame([401, 'invalid_code'], [$status, $body['error']['code']]);
        for ($count = 0; $count < 4; ++$count) {
            [$status] = $this->call('/auth/code/verify', $nobody + ['code' => $wrong]);
            self::assertSame(401, $status);
        }
        [$status] = $this->call('/auth/password', $nobody + $try);
        self::assertSame(429, $status, 'An unknown login locks like a real one, on one count with signing in.');

        // The right code is refused too while the login is locked, for signing in as well.
        $right = ['identifier' => $this->email, 'code' => $code, 'password' => 'a new password'];
        [$status] = $this->call('/auth/password', $right);
        self::assertSame(429, $status);
        [$status] = $this->call('/auth/code/verify', ['identifier' => $this->email, 'code' => $code]);
        self::assertSame(429, $status);
        self::assertTrue(wp_check_password('the old password', $this->hash($user), $user));
        self::assertSame(0, get_current_user_id());
    }

    public function testAFailedEmailGivesTheSameAnswerAsAnUnknownLogin(): void
    {
        $broken = static fn (): bool => false;
        add_filter('pre_wp_mail', $broken, 20);
        $log = (string) ini_set('error_log', '/dev/null');
        try {
            [$status, $body] = $this->call('/auth/code', ['identifier' => $this->email, 'for_password' => true]);
        } finally {
            ini_set('error_log', $log);
            remove_filter('pre_wp_mail', $broken, 20);
        }
        self::assertSame([202, ['sent' => true]], [$status, $body['data']]);
    }

    private function hash(int $user): string
    {
        clean_user_cache($user);
        $found = get_userdata($user);
        self::assertNotFalse($found);
        return $found->user_pass;
    }

    private function code(): string
    {
        $mail = end($this->mails);
        self::assertIsArray($mail);
        self::assertSame(1, preg_match('/>(\d{6})</', (string) $mail['message'], $match));
        return $match[1];
    }

    /**
     * @param array<string, mixed> $body
     * @return array{int, array<string, mixed>}
     */
    private function call(string $path, array $body): array
    {
        $request = new WP_REST_Request('POST', '/' . Route::NAMESPACE . $path);
        $request->set_header('Content-Type', 'application/json');
        $request->set_body((string) wp_json_encode($body));
        $response = rest_do_request($request);
        $data = json_decode((string) wp_json_encode($response->get_data()), true) ?? [];
        self::assertIsArray($data);
        return [$response->get_status(), $data];
    }
}
