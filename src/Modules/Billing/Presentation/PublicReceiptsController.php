<?php

declare(strict_types=1);

namespace RentalManager\Modules\Billing\Presentation;

use RentalManager\Kernel\Http\BaseController;
use RentalManager\Kernel\Http\Request;
use RentalManager\Kernel\Http\Response;
use RentalManager\Modules\Billing\Application\VerifyReceipt;

/**
 * The public receipt check (PLAN T12.2): no sign-in, never indexed, never sent on as a Referer. The router already
 * marks every answer `private, no-store`.
 */
final class PublicReceiptsController extends BaseController
{
    public const HEADERS = [
        'X-Robots-Tag' => 'noindex, nofollow',
        'Referrer-Policy' => 'no-referrer',
    ];

    public function __construct(private readonly VerifyReceipt $verify)
    {
    }

    public function verify(Request $request): Response
    {
        $token = $request->query()['token'] ?? '';
        return new Response(200, ($this->verify)(is_string($token) ? $token : ''), [], self::HEADERS);
    }
}
