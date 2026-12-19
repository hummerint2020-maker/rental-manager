<?php

declare(strict_types=1);

namespace RentalManager\Tests\Api;

use RentalManager\Kernel\Http\Route;
use RentalManager\Kernel\Kernel;
use RentalManager\Tests\Support\DatabaseTestCase;
use RentalManager\Tests\Support\World;
use WP_REST_Request;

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
