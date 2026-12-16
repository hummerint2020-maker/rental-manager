<?php

declare(strict_types=1);

namespace RentalManager\Modules\Activity\Presentation;

use RentalManager\Kernel\Errors\ValidationFailed;
use RentalManager\Kernel\Http\BaseController;
use RentalManager\Kernel\Http\PageRequest;
use RentalManager\Kernel\Http\Request;
use RentalManager\Kernel\Http\Response;
use RentalManager\Modules\Activity\Application\Activity;

/**
 * GET /activity?scope=unit|renter|contract&id=<public id>: one timeline of the current account, newest first
 * (PLAN T8.4). An id of another account, or of nothing, has no entries here.
 */
final class ActivityController extends BaseController
{
    public function __construct(private readonly Activity $activity)
    {
    }

    public function index(Request $request): Response
    {
        $query = $request->query();
        $page = PageRequest::fromQuery($query);
        $input = $this->input($query)->only('scope', 'id', 'page', 'per_page');
        $scope = $input->enum('scope', Activity::SCOPES);
        $id = $input->string('id', true, 26);
        $input->validate();
        if ($scope === null || $id === null || preg_match('/^[0-9A-HJKMNP-TV-Z]{26}$/D', $id) !== 1) {
            throw ValidationFailed::fields(['id' => 'invalid']);
        }
        [$items, $total] = $this->activity->timeline($scope, $id, $page->offset(), $page->perPage);
        return $this->page($items, $page, $total);
    }
}
