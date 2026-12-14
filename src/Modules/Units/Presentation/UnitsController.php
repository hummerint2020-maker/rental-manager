<?php

declare(strict_types=1);

namespace RentalManager\Modules\Units\Presentation;

use RentalManager\Kernel\Http\BaseController;
use RentalManager\Kernel\Http\Input;
use RentalManager\Kernel\Http\PageRequest;
use RentalManager\Kernel\Http\Request;
use RentalManager\Kernel\Http\Response;
use RentalManager\Modules\Units\Application\ArchiveUnit;
use RentalManager\Modules\Units\Application\CreateUnit;
use RentalManager\Modules\Units\Application\GetUnit;
use RentalManager\Modules\Units\Application\ListUnits;
use RentalManager\Modules\Units\Application\UpdateUnit;

/** Units list, detail, create, edit, archive and restore (PLAN T3.2). */
final class UnitsController extends BaseController
{
    private const TYPES = ['apartment', 'villa', 'chalet', 'shop', 'office', 'other'];
    private const FLAGS = ['available', 'maintenance', 'inactive'];
    private const STATUSES = ['available', 'maintenance', 'inactive', 'rented', 'reserved'];
    private const FIELDS = ['name', 'type', 'availability_flag', 'address', 'notes'];

    public function __construct(
        private readonly ListUnits $list,
        private readonly GetUnit $get,
        private readonly CreateUnit $create,
        private readonly UpdateUnit $update,
        private readonly ArchiveUnit $archive
    ) {
    }

    public function index(Request $request): Response
    {
        $query = $request->query();
        $page = PageRequest::fromQuery($query);
        $input = $this->input($query)->only('type', 'status', 'archived', 'q', 'page', 'per_page');
        $type = $input->enum('type', self::TYPES, false);
        $status = $input->enum('status', self::STATUSES, false);
        $archived = $input->enum('archived', ['0', '1'], false);
        $search = $input->string('q', false, 190);
        $input->validate();
        [$units, $total] = ($this->list)($type, $status, $archived === '1', $search, $page->offset(), $page->perPage);
        return $this->page($units, $page, $total);
    }

    public function show(Request $request): Response
    {
        return $this->ok(($this->get)($this->publicId($request)));
    }

    public function store(Request $request): Response
    {
        $input = $this->input($request->body())->only(...self::FIELDS);
        $values = [
            'name' => (string) $input->string('name', true, 190),
            'type' => (string) $input->enum('type', self::TYPES),
            'availability_flag' => $input->enum('availability_flag', self::FLAGS, false) ?? 'available',
            'address' => $input->string('address', false, 500),
            'notes' => $input->string('notes', false, 2000),
        ];
        $input->validate();
        $unit = ($this->create)($values);
        return $this->created(($this->get)($unit->publicId));
    }

    public function update(Request $request): Response
    {
        $id = $this->publicId($request);
        $body = $request->body();
        $input = $this->input($body)->only(...self::FIELDS);
        $changes = [];
        foreach (self::FIELDS as $field) {
            if (array_key_exists($field, $body)) {
                $changes[$field] = $this->field($input, $field);
            }
        }
        $input->validate();
        return $this->ok(($this->update)($id, $changes));
    }

    public function archive(Request $request): Response
    {
        return $this->ok($this->archive->archive($this->publicId($request)));
    }

    public function restore(Request $request): Response
    {
        return $this->ok($this->archive->restore($this->publicId($request)));
    }

    private function field(Input $input, string $field): ?string
    {
        return match ($field) {
            'name' => $input->string('name', true, 190),
            'type' => $input->enum('type', self::TYPES),
            'availability_flag' => $input->enum('availability_flag', self::FLAGS),
            'address' => $input->string('address', false, 500),
            default => $input->string('notes', false, 2000),
        };
    }
}
