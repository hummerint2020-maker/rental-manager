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

/** Public sign-in, sign-out and invitation acceptance. Sign-in and acceptance are rate limited per IP. */
final class AuthController extends BaseController
{
    public function __construct(
        private readonly AcceptInvitation $accept,
        private readonly LogIn $login,
        private readonly LogOut $logout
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
