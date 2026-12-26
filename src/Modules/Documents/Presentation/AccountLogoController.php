<?php

declare(strict_types=1);

namespace RentalManager\Modules\Documents\Presentation;

use RentalManager\Kernel\Http\BaseController;
use RentalManager\Kernel\Http\Request;
use RentalManager\Kernel\Http\Response;
use RentalManager\Modules\Documents\Application\ManageAccountLogo;

/** GET, PUT and DELETE /settings/logo (owner, account.settings.manage); the picture is uploaded to /documents first. */
final class AccountLogoController extends BaseController
{
    public function __construct(private readonly ManageAccountLogo $logo)
    {
    }

    public function show(Request $request): Response
    {
        return $this->ok($this->logo->show());
    }

    public function update(Request $request): Response
    {
        $input = $this->input($request->body())->only('document_id');
        $document = $input->string('document_id', true, 26);
        $input->validate();
        return $this->ok($this->logo->choose((string) $document));
    }

    public function destroy(Request $request): Response
    {
        return $this->ok($this->logo->remove());
    }
}
