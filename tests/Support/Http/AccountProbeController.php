<?php

declare(strict_types=1);

namespace RentalManager\Tests\Support\Http;

use RentalManager\Kernel\Errors\Conflict;
use RentalManager\Kernel\Errors\DomainRuleException;
use RentalManager\Kernel\Errors\NotFound;
use RentalManager\Kernel\Http\BaseController;
use RentalManager\Kernel\Http\ListQuery;
use RentalManager\Kernel\Http\Request;
use RentalManager\Kernel\Http\Response;
use RentalManager\Kernel\Tenancy\AccountContext;
use RuntimeException;

/** Test-only controller exercising the REST base; never registered by the plugin. */
final class AccountProbeController extends BaseController
{
    public const KNOWN_ID = '01JAAAAAAAAAAAAAAAAAAAAAAA';
    public static int $executions = 0;

    public function __construct(private readonly AccountContext $context)
    {
    }

    public function list(Request $request): Response
    {
        $query = ListQuery::parse(
            $request->query(),
            ['status' => ['open', 'paid']],
            ['due_date', 'created_at'],
            '-created_at'
        );
        $item = [
            'account' => $this->context->accountId, 'filters' => (object) $query->filters,
            'sort' => ($query->descending ? '-' : '') . $query->sort,
        ];
        return $this->page([$item], $query->page, 1);
    }

    public function show(Request $request): Response
    {
        if ($this->publicId($request) !== self::KNOWN_ID) {
            throw new NotFound('not_found', 'Unknown probe.');
        }
        return $this->ok(['id' => self::KNOWN_ID]);
    }

    public function create(Request $request): Response
    {
        $input = $this->input($request->body())->only('name', 'amount');
        $name = $input->string('name', true, 20);
        $amount = $input->money('amount');
        $input->validate();
        ++self::$executions;
        return $this->created([
            'name' => $name, 'amount' => ['amount' => $amount?->amount, 'currency' => $amount?->currency],
            'execution' => self::$executions,
        ]);
    }

    public function rule(Request $request): Response
    {
        throw new DomainRuleException('probe_rule', 'A probe rule failed.', ['limit' => 3]);
    }

    public function conflict(Request $request): Response
    {
        throw new Conflict('probe_conflict', 'A probe conflict.');
    }

    public function crash(Request $request): Response
    {
        throw new RuntimeException('secret internal detail');
    }
}
