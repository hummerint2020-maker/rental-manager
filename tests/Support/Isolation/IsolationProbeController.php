<?php

declare(strict_types=1);

namespace RentalManager\Tests\Support\Isolation;

use RentalManager\Kernel\Db\Connection;
use RentalManager\Kernel\Errors\NotFound;
use RentalManager\Kernel\Http\BaseController;
use RentalManager\Kernel\Http\Request;
use RentalManager\Kernel\Http\Response;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Tests\Support\FixtureSchema;

/** Test-only renter endpoints: one isolated correctly, two that leak, to prove the matrix catches them. */
final class IsolationProbeController extends BaseController
{
    public function __construct(private readonly AccountContext $context, private readonly Connection $db)
    {
    }

    public function show(Request $request): Response
    {
        $name = $this->db->fetchValue(
            'SELECT full_name FROM %i WHERE account_id = %d AND public_id = %s',
            self::renters(),
            $this->context->accountId,
            $this->publicId($request)
        );
        return $name === null ? throw new NotFound('not_found') : $this->ok(['name' => $name]);
    }

    public function leak(Request $request): Response
    {
        $name = $this->db->fetchValue(
            'SELECT full_name FROM %i WHERE public_id = %s',
            self::renters(),
            $this->publicId($request)
        );
        return $this->ok(['name' => $name]);
    }

    public function touch(Request $request): Response
    {
        $this->db->execute(
            'UPDATE %i SET full_name = %s WHERE public_id = %s',
            self::renters(),
            'changed',
            $this->publicId($request)
        );
        throw new NotFound('not_found');
    }

    private static function renters(): string
    {
        return FixtureSchema::table($GLOBALS['wpdb'], 'renters');
    }
}
