<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Presentation;

use RentalManager\Kernel\Http\BaseController;
use RentalManager\Kernel\Http\Request;
use RentalManager\Kernel\Http\Response;
use RentalManager\Modules\Identity\Application\CreateInvitation;
use RentalManager\Modules\Identity\Application\ListInvitations;
use RentalManager\Modules\Identity\Application\RevokeInvitation;
use RentalManager\Modules\Identity\Application\InvitationView;

final class InvitationsController extends BaseController
{
    public function __construct(
        private readonly CreateInvitation $create,
        private readonly ListInvitations $list,
        private readonly RevokeInvitation $revoke
    ) {
    }

    public function create(Request $request): Response
    {
        $input = $this->input($request->body())->only('role', 'email', 'mobile');
        $role = $input->string('role', true, 16);
        $email = $input->string('email', false, 190);
        $mobile = $input->string('mobile', false, 32);
        $input->validate();
        $issued = ($this->create)((string) $role, (string) $email, (string) $mobile);
        return $this->created(InvitationView::of($issued->invitation) + ['token' => $issued->token]);
    }

    public function index(Request $request): Response
    {
        return $this->ok(array_map(InvitationView::of(...), ($this->list)()));
    }

    public function revoke(Request $request): Response
    {
        ($this->revoke)($this->publicId($request));
        return $this->noContent();
    }
}
