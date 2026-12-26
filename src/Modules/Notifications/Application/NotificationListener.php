<?php

declare(strict_types=1);

namespace RentalManager\Modules\Notifications\Application;

use DateTimeZone;
use RentalManager\Kernel\Clock\Clock;
use RentalManager\Kernel\Outbox\EventListener;
use RentalManager\Kernel\Tenancy\AccountContext;
use RentalManager\Modules\Identity\Api\Recipients;
use RentalManager\Modules\Notifications\Domain\EmailTemplates;
use RentalManager\Modules\Notifications\Domain\NotificationRule;
use RentalManager\Modules\Notifications\Domain\NotificationRules;
use RentalManager\Modules\Settings\Api\AccountLocales;
use RentalManager\Modules\Settings\Api\AccountRules;
use RentalManager\Modules\Settings\Api\DocumentIssuer;

/**
 * Turns outbox events into in-app notifications (PLAN T8.1, DOMAIN §19). Staff are the account's active owners and
 * managers; the renter is the portal login of the renter the event names in `renter_ref`. Whoever caused the event
 * (`actor_user_id`) is left out. One row per user, type, entity and account-local day, so a retried event adds
 * nothing.
 *
 * Kinds that also go by email (PLAN T8.2) are sent here, inside the outbox job, to members who have an address and
 * have not turned the kind off. A sent row is marked, so a retried event sends nothing twice; a failed send throws
 * and the job retries.
 */
final class NotificationListener implements EventListener
{
    public function __construct(
        private readonly NotificationStore $store,
        private readonly Recipients $recipients,
        private readonly AccountRules $rules,
        private readonly Clock $clock,
        private readonly NotificationChannel $channel,
        private readonly AccountLocales $locales,
        private readonly AccountContext $context,
        private readonly DocumentIssuer $issuer
    ) {
    }

    public function handle(string $eventId, string $name, array $payload): void
    {
        $rule = NotificationRules::for($name);
        $entity = $rule === null ? null : ($payload[$rule->entityKey] ?? null);
        if ($rule === null || !is_string($entity) || $entity === '') {
            return;
        }
        $users = $rule->reachesStaff() ? $this->recipients->staff() : [];
        $renter = $payload['renter_ref'] ?? null;
        if ($rule->reachesRenter() && is_int($renter)) {
            $users = [...$users, ...$this->recipients->renterUsers($renter)];
        }
        $actor = $payload['actor_user_id'] ?? null;
        $users = array_values(array_unique(array_filter($users, static fn (int $user): bool => $user !== $actor)));
        if ($users === []) {
            return;
        }
        $data = [];
        foreach ($rule->dataKeys as $key) {
            $value = $payload[$key] ?? null;
            if (is_int($value) || is_bool($value) || (is_string($value) && mb_strlen($value) <= 190)) {
                $data[$key] = $value;
            }
        }
        $now = $this->clock->now();
        $day = $this->clock->today(new DateTimeZone($this->rules->current()->timezone))->value;
        $key = $rule->type . ':' . $entity . ':' . $day;
        foreach ($users as $user) {
            $this->store->add($user, $rule->type, $rule->entityType, $entity, $key, $data, $now);
        }
        if ($rule->emailKind !== null) {
            $this->email($rule, $users, $key);
        }
    }

    /** @param list<int> $users */
    private function email(NotificationRule $rule, array $users, string $key): void
    {
        $locale = null;
        foreach ($users as $user) {
            if (($this->store->emailChoices($user)[(string) $rule->emailKind] ?? true) !== true) {
                continue;
            }
            $notification = $this->store->unsent($user, $key);
            $address = $notification === null ? null : $this->recipients->email($user);
            if ($notification === null || $address === null) {
                continue;
            }
            $locale ??= $this->locales->locale($this->context->accountId);
            $message = EmailTemplates::render(
                $notification,
                $address,
                $locale,
                $this->issuer->displayName() ?? ''
            );
            if ($message === null) {
                continue;
            }
            $this->channel->send($message);
            $this->store->markEmailed($notification->id, $this->clock->now());
        }
    }
}
