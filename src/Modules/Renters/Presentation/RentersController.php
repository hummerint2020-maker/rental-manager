<?php

declare(strict_types=1);

namespace RentalManager\Modules\Renters\Presentation;

use DateTimeInterface;
use RentalManager\Kernel\Errors\ValidationFailed;
use RentalManager\Kernel\Http\BaseController;
use RentalManager\Kernel\Http\Input;
use RentalManager\Kernel\Http\PageRequest;
use RentalManager\Kernel\Http\Request;
use RentalManager\Kernel\Http\Response;
use RentalManager\Modules\Renters\Application\ArchiveRenter;
use RentalManager\Modules\Renters\Application\CreateRenter;
use RentalManager\Modules\Renters\Application\GetRenter;
use RentalManager\Modules\Renters\Application\InviteRenter;
use RentalManager\Modules\Renters\Application\ListRenters;
use RentalManager\Modules\Renters\Application\RevealRenterId;
use RentalManager\Modules\Renters\Application\UpdateRenter;

/** Renters list, detail, create, edit, archive, id reveal and portal invitation (PLAN T3.3). */
final class RentersController extends BaseController
{
    private const PARTY_TYPES = ['individual', 'company'];
    private const FIELDS = ['party_type', 'full_name', 'mobile', 'email', 'employer', 'emergency_contact'];
    private const CONTACT = ['name' => 190, 'mobile' => 32, 'relation' => 64];

    public function __construct(
        private readonly ListRenters $list,
        private readonly GetRenter $get,
        private readonly CreateRenter $create,
        private readonly UpdateRenter $update,
        private readonly ArchiveRenter $archive,
        private readonly RevealRenterId $reveal,
        private readonly InviteRenter $invite
    ) {
    }

    public function index(Request $request): Response
    {
        $query = $request->query();
        $page = PageRequest::fromQuery($query);
        $input = $this->input($query)->only('party_type', 'archived', 'q', 'page', 'per_page');
        $type = $input->enum('party_type', self::PARTY_TYPES, false);
        $archived = $input->enum('archived', ['0', '1'], false);
        $search = $input->string('q', false, 190);
        $input->validate();
        [$renters, $total] = ($this->list)($type, $archived === '1', $search, $page->offset(), $page->perPage);
        return $this->page($renters, $page, $total);
    }

    public function show(Request $request): Response
    {
        return $this->ok(($this->get)($this->publicId($request)));
    }

    public function store(Request $request): Response
    {
        [$input, $body] = $this->flatInput($request->body());
        $values = [
            'party_type' => (string) $input->enum('party_type', self::PARTY_TYPES),
            'full_name' => (string) $input->string('full_name', true, 190),
            'mobile' => $input->string('mobile', false, 32),
            'email' => $input->string('email', false, 190),
            'employer' => $input->string('employer', false, 190),
            'emergency_contact' => $this->contact($input, $body),
        ];
        $idNumber = $input->string('id_number', false, 64);
        $input->validate();
        $renter = ($this->create)($values, $idNumber);
        return $this->created(($this->get)($renter->publicId));
    }

    public function update(Request $request): Response
    {
        $id = $this->publicId($request);
        [$input, $body] = $this->flatInput($request->body());
        $changes = [];
        foreach (self::FIELDS as $field) {
            if (array_key_exists($field, $body)) {
                $changes[$field] = match ($field) {
                    'party_type' => $input->enum('party_type', self::PARTY_TYPES),
                    'full_name' => $input->string('full_name', true, 190),
                    'emergency_contact' => $this->contact($input, $body),
                    'mobile', 'email' => $input->string($field, false, $field === 'mobile' ? 32 : 190),
                    default => $input->string($field, false, 190),
                };
            }
        }
        $idGiven = array_key_exists('id_number', $body);
        $idNumber = $input->string('id_number', false, 64);
        $input->validate();
        return $this->ok(($this->update)($id, $changes, $idGiven, $idNumber));
    }

    public function archive(Request $request): Response
    {
        return $this->ok($this->archive->archive($this->publicId($request)));
    }

    public function restore(Request $request): Response
    {
        return $this->ok($this->archive->restore($this->publicId($request)));
    }

    public function revealId(Request $request): Response
    {
        return $this->ok(['id_number' => ($this->reveal)($this->publicId($request))]);
    }

    public function invite(Request $request): Response
    {
        $this->input($request->body())->only()->validate();
        $invite = ($this->invite)($this->publicId($request));
        return $this->created([
            'id' => $invite->publicId,
            'token' => $invite->token,
            'expires_at' => $invite->expiresAt->format(DateTimeInterface::ATOM),
        ]);
    }

    /**
     * The emergency contact arrives as a nested object; its fields are checked as emergency_contact.<field>.
     * @param array<string, mixed> $body
     * @return array{0: Input, 1: array<string, mixed>}
     */
    private function flatInput(array $body): array
    {
        $flat = $body;
        unset($flat['emergency_contact']);
        $contact = $body['emergency_contact'] ?? null;
        if ($contact !== null && !is_array($contact)) {
            throw ValidationFailed::fields(['emergency_contact' => 'invalid']);
        }
        foreach ($contact ?? [] as $key => $value) {
            $flat['emergency_contact.' . $key] = $value;
        }
        $allowed = [...self::FIELDS, 'id_number'];
        foreach (array_keys(self::CONTACT) as $key) {
            $allowed[] = 'emergency_contact.' . $key;
        }
        return [$this->input($flat)->only(...$allowed), $body];
    }

    /**
     * @param array<string, mixed> $body
     * @return array{name: ?string, mobile: ?string, relation: ?string}|null
     */
    private function contact(Input $input, array $body): ?array
    {
        if (($body['emergency_contact'] ?? null) === null) {
            return null;
        }
        $contact = [];
        foreach (self::CONTACT as $key => $max) {
            $contact[$key] = $input->string('emergency_contact.' . $key, false, $max);
        }
        return $contact;
    }
}
