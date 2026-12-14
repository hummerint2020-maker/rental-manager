<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Presentation;

use RentalManager\Kernel\Http\BaseController;
use RentalManager\Kernel\Http\Request;
use RentalManager\Kernel\Http\Response;
use RentalManager\Modules\Identity\Application\ChangeMemberRole;
use RentalManager\Modules\Identity\Application\ListMembers;
use RentalManager\Modules\Identity\Application\RemoveMembership;

/** The users card: list members, change a member's role, remove a member (account.users.manage). */
final class MembersController extends BaseController
{
    public function __construct(
        private readonly ListMembers $list,
        private readonly ChangeMemberRole $changeRole,
        private readonly RemoveMembership $remove
    ) {
    }

    public function index(Request $request): Response
    {
        return $this->ok(($this->list)());
    }

    public function update(Request $request): Response
    {
        $id = $this->publicId($request);
        $input = $this->input($request->body())->only('role');
        $role = $input->string('role', true, 16);
        $input->validate();
        ($this->changeRole)($id, (string) $role);
        return $this->noContent();
    }

    public function remove(Request $request): Response
    {
        ($this->remove)($this->publicId($request));
        return $this->noContent();
    }
}
