<?php

declare(strict_types=1);

namespace RentalManager\Modules\Maintenance\Presentation;

use RentalManager\Kernel\Errors\ValidationFailed;
use RentalManager\Kernel\Http\BaseController;
use RentalManager\Kernel\Http\Input;
use RentalManager\Kernel\Http\PageRequest;
use RentalManager\Kernel\Http\Request;
use RentalManager\Kernel\Http\Response;
use RentalManager\Modules\Maintenance\Application\MaintenanceReads;
use RentalManager\Modules\Maintenance\Application\MaintenanceRequests;

/** The maintenance board, one request, reporting, notes with photos and each status step (PLAN T7.3). */
final class MaintenanceController extends BaseController
{
    public function __construct(
        private readonly MaintenanceReads $reads,
        private readonly MaintenanceRequests $requests
    ) {
    }

    public function index(Request $request): Response
    {
        $query = $request->query();
        $page = PageRequest::fromQuery($query);
        $input = $this->input($query)->only('status', 'unit_id', 'page', 'per_page');
        $status = $input->enum(
            'status',
            [MaintenanceRequests::ACTIVE, ...MaintenanceRequests::statuses()],
            false
        );
        $unit = $input->string('unit_id', false, 26);
        $input->validate();
        [$items, $total] = $this->reads->list($status, $unit, $page->offset(), $page->perPage);
        return new Response(200, $items, $page->meta($total));
    }

    public function options(Request $request): Response
    {
        return $this->ok($this->reads->options());
    }

    public function show(Request $request): Response
    {
        return $this->ok($this->reads->show($this->publicId($request)));
    }

    public function store(Request $request): Response
    {
        $body = $request->body();
        $input = $this->input($body)->only('unit_id', 'title', 'description', 'photo_ids');
        $unit = $input->string('unit_id', false, 26);
        $title = $input->string('title', true, MaintenanceRequests::TITLE_MAX);
        $description = $input->string('description', false, MaintenanceRequests::DESCRIPTION_MAX);
        $photos = self::checked($input, $body);
        /** @var string $title */
        return $this->created($this->reads->show($this->requests->create($unit, $title, $description, $photos)));
    }

    public function comment(Request $request): Response
    {
        $body = $request->body();
        $input = $this->input($body)->only('note', 'photo_ids');
        $note = $input->string('note', false, MaintenanceRequests::NOTE_MAX);
        $photos = self::checked($input, $body);
        return $this->ok($this->reads->show($this->requests->comment($this->publicId($request), $note, $photos)));
    }

    public function assign(Request $request): Response
    {
        $input = $this->input($request->body())->only('assignee', 'note');
        $assignee = $input->string('assignee', true, MaintenanceRequests::ASSIGNEE_MAX);
        $note = $input->string('note', false, MaintenanceRequests::NOTE_MAX);
        $input->validate();
        /** @var string $assignee */
        return $this->ok($this->reads->show($this->requests->assign($this->publicId($request), $assignee, $note)));
    }

    public function start(Request $request): Response
    {
        $note = $this->note($request, false);
        return $this->ok($this->reads->show($this->requests->start($this->publicId($request), $note)));
    }

    public function resolve(Request $request): Response
    {
        $input = $this->input($request->body())
            ->only('note', 'cost', 'responsibility', 'spent_on', 'supplier');
        $note = $input->string('note', false, MaintenanceRequests::NOTE_MAX);
        $cost = $input->money('cost', false);
        $responsibility = $input->enum('responsibility', $this->requests->responsibilities(), false);
        $spentOn = $input->date('spent_on', false);
        $supplier = $input->string('supplier', false, 190);
        $input->validate();
        return $this->ok($this->reads->show($this->requests->resolve(
            $this->publicId($request),
            $note,
            $cost,
            $responsibility,
            $spentOn,
            $supplier
        )));
    }

    public function close(Request $request): Response
    {
        $note = $this->note($request, false);
        return $this->ok($this->reads->show($this->requests->close($this->publicId($request), $note)));
    }

    public function cancel(Request $request): Response
    {
        $reason = $this->note($request, true);
        /** @var string $reason */
        return $this->ok($this->reads->show($this->requests->cancel($this->publicId($request), $reason)));
    }

    private function note(Request $request, bool $required): ?string
    {
        $input = $this->input($request->body())->only('note');
        $note = $input->string('note', $required, MaintenanceRequests::NOTE_MAX);
        $input->validate();
        return $note;
    }

    /**
     * Validates the photo ids together with the rest of the form.
     *
     * @param array<string, mixed> $body
     * @return list<string>
     */
    private static function checked(Input $input, array $body): array
    {
        $errors = [];
        $photos = [];
        $value = $body['photo_ids'] ?? null;
        if ($value !== null) {
            if (!is_array($value) || !array_is_list($value)) {
                $errors['photo_ids'] = 'invalid';
            } elseif (count($value) > MaintenanceRequests::PHOTOS_MAX) {
                $errors['photo_ids'] = 'too_large';
            } else {
                foreach ($value as $index => $id) {
                    if (!is_string($id) || preg_match('/^[0-9A-Za-z]{1,26}$/D', $id) !== 1) {
                        $errors['photo_ids.' . $index] = 'invalid';
                        continue;
                    }
                    $photos[] = $id;
                }
            }
        }
        try {
            $input->validate();
        } catch (ValidationFailed $failed) {
            /** @var array{fields?: array<string, string>} $details */
            $details = $failed->details();
            $errors += $details['fields'] ?? [];
        }
        if ($errors !== []) {
            ksort($errors);
            throw ValidationFailed::fields($errors);
        }
        return array_values(array_unique($photos));
    }
}
