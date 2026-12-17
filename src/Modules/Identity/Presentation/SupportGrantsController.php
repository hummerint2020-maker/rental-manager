<?php

declare(strict_types=1);

namespace RentalManager\Modules\Identity\Presentation;

use RentalManager\Kernel\Http\BaseController;
use RentalManager\Kernel\Http\Request;
use RentalManager\Kernel\Http\Response;
use RentalManager\Modules\Identity\Application\DecideSupport;
use RentalManager\Modules\Identity\Application\ListSupportGrants;

/** The owner's support access card in Settings (DOMAIN §17): list, approve, reject and revoke grants. */
final class SupportGrantsController extends BaseController
{
    public function __construct(private readonly ListSupportGrants $list, private readonly DecideSupport $decide)
    {
    }

    public function index(Request $request): Response
    {
        return $this->ok(($this->list)());
    }

    public function approve(Request $request): Response
    {
        $this->decide->approve($this->publicId($request));
        return $this->noContent();
    }

    public function reject(Request $request): Response
    {
        $this->decide->reject($this->publicId($request));
        return $this->noContent();
    }

    public function revoke(Request $request): Response
    {
        $this->decide->revoke($this->publicId($request));
        return $this->noContent();
    }
}
