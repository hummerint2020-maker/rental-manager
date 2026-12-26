<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Presentation;

use RentalManager\Kernel\Errors\ValidationFailed;
use RentalManager\Kernel\Http\BaseController;
use RentalManager\Kernel\Http\Request;
use RentalManager\Kernel\Http\Response;
use RentalManager\Modules\Identity\Application\AcceptInvitation;
use RentalManager\Modules\Identity\Application\LogIn;
use RentalManager\Modules\Identity\Application\LogOut;
use RentalManager\Modules\Identity\Application\SignInCodes;

/** Public sign-in (password or one-time code), sign-out and invitation acceptance, rate limited per IP. */
final class AuthController extends BaseController
{
    public function __construct(
        private readonly AcceptInvitation $accept,
        private readonly LogIn $login,
        private readonly LogOut $logout,
        private readonly SignInCodes $codes
    ) {
    }

    public function acceptInvitation(Request $request): Response
    {
        $input = $this->input($request->body())->only('token', 'password', 'display_name');
        $token = $input->string('token', true, 64);
        $name = $input->string('display_name', false, 190);
        $input->validate();
        $password = self::password($request, false);
        $membership = ($this->accept)($request->userId, (string) $token, $password, (string) $name);
        return $this->ok(['membership_id' => $membership->publicId]);
    }

    public function login(Request $request): Response
    {
        $input = $this->input($request->body())->only('identifier', 'password', 'remember');
        $identifier = $input->string('identifier', true, 190);
        $remember = $input->bool('remember', false);
        $input->validate();
        $result = ($this->login)((string) $identifier, self::password($request, true), $remember ?? false);
        return $this->ok(['nonce' => $result['nonce']]);
    }

    /** Answers 202 whether or not the login exists (PLAN T12.4). */
    public function sendCode(Request $request): Response
    {
        $input = $this->input($request->body())->only('identifier', 'locale', 'for_password');
        $identifier = $input->string('identifier', true, 190);
        $locale = $input->string('locale', false, 5);
        $forPassword = $input->bool('for_password', false);
        $input->validate();
        $this->codes->send((string) $identifier, (string) $locale, $forPassword ?? false);
        return new Response(202, ['sent' => true]);
    }

    public function verifyCode(Request $request): Response
    {
        $input = $this->input($request->body())->only('identifier', 'code', 'remember');
        $identifier = $input->string('identifier', true, 190);
        $code = $input->string('code', true, 12);
        $remember = $input->bool('remember', false);
        $input->validate();
        $result = $this->codes->verify((string) $identifier, (string) $code, $remember ?? false);
        return $this->ok(['nonce' => $result['nonce']]);
    }

    /** Replaces a forgotten password with an emailed code and signs in. */
    public function resetPassword(Request $request): Response
    {
        $input = $this->input($request->body())->only('identifier', 'code', 'password', 'locale');
        $identifier = $input->string('identifier', true, 190);
        $code = $input->string('code', true, 12);
        $locale = $input->string('locale', false, 5);
        $input->validate();
        $password = self::password($request, true);
        $result = $this->codes->resetPassword((string) $identifier, (string) $code, $password, (string) $locale);
        return $this->ok(['nonce' => $result['nonce']]);
    }

    public function logout(Request $request): Response
    {
        ($this->logout)();
        return $this->noContent();
    }

    /** Passwords are taken as typed: Input::string would trim them. */
    private static function password(Request $request, bool $required): string
    {
        $password = $request->body()['password'] ?? '';
        if (!is_string($password) || strlen($password) > 200 || ($required && $password === '')) {
            throw ValidationFailed::fields(['password' => $required && $password === '' ? 'required' : 'invalid']);
        }
        return $password;
    }
}
