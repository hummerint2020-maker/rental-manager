<?php

declare(strict_types=1);

namespace RentalManager\Modules\Notifications\Presentation;

use RentalManager\Kernel\Errors\ValidationFailed;
use RentalManager\Kernel\Http\BaseController;
use RentalManager\Kernel\Http\PageRequest;
use RentalManager\Kernel\Http\Request;
use RentalManager\Kernel\Http\Response;
use RentalManager\Modules\Notifications\Application\Notifications;

/** The signed-in member's bell, list, mark-read and email choices (PLAN T8.1). */
final class NotificationsController extends BaseController
{
    public function __construct(private readonly Notifications $notifications)
    {
    }

    public function index(Request $request): Response
    {
        $query = $request->query();
        $page = PageRequest::fromQuery($query);
        $input = $this->input($query)->only('filter', 'page', 'per_page');
        $filter = $input->enum('filter', [Notifications::UNREAD], false);
        $input->validate();
        [$items, $total] = $this->notifications->list($filter !== null, $page->offset(), $page->perPage);
        return $this->page($items, $page, $total);
    }

    public function unread(Request $request): Response
    {
        return $this->ok($this->notifications->unread());
    }

    public function read(Request $request): Response
    {
        return $this->ok($this->notifications->read($this->publicId($request)));
    }

    public function readAll(Request $request): Response
    {
        return $this->ok($this->notifications->readAll());
    }

    public function preferences(Request $request): Response
    {
        return $this->ok($this->notifications->preferences());
    }

    public function savePreferences(Request $request): Response
    {
        $body = $request->body();
        $errors = [];
        foreach (array_keys($body) as $field) {
            if ($field !== 'email') {
                $errors[(string) $field] = 'unknown';
            }
        }
        $email = $body['email'] ?? null;
        $choices = [];
        if (!is_array($email) || ($email !== [] && array_is_list($email))) {
            $errors['email'] = $email === null ? 'required' : 'invalid';
        } else {
            $kinds = $this->notifications->emailKinds();
            foreach ($email as $kind => $on) {
                if (!in_array($kind, $kinds, true)) {
                    $errors['email.' . $kind] = 'unknown';
                } elseif (!is_bool($on)) {
                    $errors['email.' . $kind] = 'invalid';
                } else {
                    $choices[(string) $kind] = $on;
                }
            }
        }
        if ($errors !== []) {
            ksort($errors);
            throw ValidationFailed::fields($errors);
        }
        return $this->ok($this->notifications->savePreferences($choices));
    }
}
