# Transactional outbox

Within a tenant scope resolve `UnitOfWork` and `EventRecorder`. The recorder accepts an event name
and an audit-safe JSON object payload and returns the event ULID. Call it inside the work callback.
When a signed-in user causes the event the recorder adds `actor_user_id` to the payload, so a listener can leave
that user out. Events that name a renter for its notifications also carry `renter_ref`, the internal renter id.
The unit of work writes the business changes, audit entries and pending events in one transaction.
Remote workers see the event after commit. A rollback discards it.

A module registers each listener service in its service callback and adds a binding to its
ModuleDefinition, for example `listeners: [['event' => 'payment.approved', 'service' => PaymentListener::class]]`.
Use a scoped or transient service that implements `Kernel\Outbox\EventListener`. Service IDs are
durable names. The ordered list of IDs is saved with the event so changing subscriptions affects
new events. Keep services for older events available while their deliveries are outstanding.

The recurring Action Scheduler hook `rm_dispatch_outbox` scans at most 50 due rows per minute.
The Platform cross-account reader returns only account IDs and event row IDs. Each pair opens
a fresh container scope with that account, a job actor and no user membership. The worker reads
the payload only after matching both IDs. Successful listeners are checkpointed individually.

Delivery is at least once. Listeners must use the stable event ULID to deduplicate side effects.
A crash between a side effect and its checkpoint can replay that listener. A live worker holds
a MySQL advisory lock on the event while callbacks execute, without holding a SQL transaction
open. After a worker disappears its processing row becomes eligible again after five minutes.
Failed attempts retry after 1, 2, 4 and 8 minutes. After five attempts the row becomes dead and
is retained for inspection. Business listeners and operator replay interfaces belong to their
own feature tasks.

Email goes out only from listeners, never from a request. The Notifications listener sends through
`NotificationChannel` (WordPress `wp_mail`) after it stores the notification, and marks the row
`emailed_at` once the mail is accepted. A refused mail throws, so the delivery retries, and the retry
sends only to members whose row is still unsent.

The daily job `kernel.outbox_cleanup` deletes each account's delivered events once they are older than 90 days.
Dead events stay for inspection, and pending ones are never touched.

The Activity listener (T8.4) projects contract, payment, charge, deposit, expense and maintenance events into
`rm_activity`, one row per event and unit, renter or contract named in the payload (`unit_id`/`unit_ids`,
`renter_id`, `contract_id`/`contract_ids`, all public ids). The unique (event, scope) key makes a retry harmless.
`wp rm activity:rebuild [--account=<id>]` reads the kept events through `OutboxHistory`, replaces their rows and
projects them again; rows of events already deleted by the cleanup stay as they are.
