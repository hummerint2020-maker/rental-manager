# Frontend: the app shell (T0.5, T2.6)

The client app is a React 18/TypeScript single-page app built with Vite, Tailwind CSS v4, React Router and
TanStack Query. WordPress serves it at `/app/*` through `templates/app.php`.

## WordPress side

`Platform\Infrastructure\App\AppShell` adds a rewrite rule for `^app(/.*)?$` (flushed once per rule version)
and answers on `template_redirect` before the theme loads. The page has no theme and no `wp_head`: only the
built CSS and JS from `build/manifest.json`, the IBM Plex Sans Arabic `@font-face` rules (served from
`assets/fonts`, the same files the PDFs use, so the package carries one copy), and boot data in
`window.RentalManager`:

| Key | Value |
| --- | --- |
| `basePath` | path of `home_url('/app/')`, so a WordPress install in a subdirectory works |
| `restRoot` | `rest_url('rental-manager/v1/')` |
| `nonce` | a `wp_rest` nonce when signed in, else empty |
| `nonceUrl` | `admin-ajax.php?action=rm_rest_nonce` |
| `signedIn`, `locale` | sign-in state and the first-paint locale (`ar`) |

Before rendering, the shell checks `SchemaGate::isReady()`; when the schema is not ready, or the build manifest
is missing, it answers 503 with `Retry-After: 60` and a short Arabic notice. The gate applies only to `/app`.

## SPA

- `src/boot.ts` reads the boot data, with fallbacks for `npm run dev` and preview.
- `src/api.ts` sends `X-WP-Nonce` and `X-RM-Account` (the chosen account is kept in `localStorage`), turns
  `{error:{code,message,request_id}}` into `ApiError`, and on `rest_cookie_invalid_nonce` fetches a fresh
  nonce from `nonceUrl` and retries once.
- The guard asks `GET /me`: 401 goes to `/app/login`; a remembered account that answers 404 is forgotten; no
  memberships shows "ask for an invitation"; several memberships and none chosen shows the account picker.
  Staff get a start-side sidebar grouped by property and money, or on a phone a bottom bar with a plus for adding
  and More for every page (`components/navigation.ts` holds both lists); renters get a home page and a bottom bar.
  The header has the account switcher (when there is more than one account), the add menu, the bell and a user
  menu with the language and sign out.
- Owners see Settings (`/settings`, needs `account.settings.manage` or `account.users.manage`). The account
  settings card edits the fields of `PUT /settings`, marks each rejected field next to its input, and
  refreshes `/me` after saving so a new account language applies at once. The logo card shows, replaces and removes
  the picture printed on receipts, statements and reports. The users card lists members with their role
  (a select for other staff), remove with a confirm dialog, invite a manager by email or mobile (the link is
  shown once, with Copy), and pending invitations with revoke. `/invite#<token>` accepts an invitation. `/forgot`
  replaces a forgotten password with an emailed code.
- A renter's page opens with what is overdue, for members with `reports.view`. Owners and managers can remind the renter
  from their own WhatsApp: a dialog holds the message (`src/reminder.ts`) and a `wa.me` link to the renter's mobile.
- Owners and managers see Units (`/units`, needs `units.view`): search by name, type and status filters, a
  "show archived" switch and paging, all kept in the address so Back returns to the same list. `/units/new`
  (needs `units.manage`) adds a unit; `/units/<id>` shows the details card, edit in place, archive with a
  confirm dialog or restore, and the contract card. Each rented unit in the list shows its renter and rent, read
  from the active contracts (`lib/tenancies.ts`).
- Owners and managers see Renters (`/renters`, needs `renters.view`): search by name, mobile or email, a party
  type filter, "show archived" and paging, kept in the address like Units. `/renters/new` (needs
  `renters.manage`) adds one; `/renters/<id>` shows the profile with the id number masked as `•••• 1234`.
  Users with `renters.sensitive.view` can press Reveal, which calls `reveal-id` (audited on the server) and
  keeps the number only in that card's state until Hide or leaving the page. The portal card shows the
  derived status and, for `renters.manage`, creates an invite link (shown once, with Copy) when the renter
  has a mobile or email. Renters themselves keep their own home screen; a renter profile page comes later.
- Recording a payment (`payments.approve`) starts from the plus, the home page or a renter. `/payments/new` asks who
  paid, late renters first; `/renters/<id>/payment` offers the usual amounts (all that is due, the oldest charge,
  everything open) and shows which charges the amount will cover, oldest first, as the server allocates it. The
  request still leaves the split to the server unless staff choose the charges themselves.
- The contract wizard has three steps: the unit and renter, the rent and period, and a review with the schedule the
  server calculated. The end date follows the start by a year until staff change it. Rarely used terms, and what a
  contract that began before the app needs (tracking date, earlier amounts), are folded; a field the server rejects
  unfolds its part. A missing unit or renter is added from the picker and comes back chosen
  (`lib/contract-return.ts`, `?for=contract`).
- An account with nothing running yet sees three first steps on the home page (`components/FirstSteps.tsx`): unit,
  renter, contract.
- Owners and managers see Approvals (`/approvals`, needs `payments.view`): the queue of payments renters reported,
  waiting ones first, and `/approvals/<id>` with the proof (zoom and rotate for pictures), the duplicate warning,
  and, for `payments.approve`, approve (amount, date and an optional split), reject with a reason or ask a
  question, plus the history.
- Owners and managers see Deposits (`/deposits`, needs `deposits.manage`): deposits still held, largest first. A
  contract page that is active, ended or terminated shows the held deposit with Settle deposit, which opens
  `/deposit-settlements/<id>`: a draft with unpaid charges (chosen from the contract's open charges), damage and
  other deductions, the date and refund method, and live totals (held, deductions, refund, still owed) after each
  save. Finalize saves the form first and asks for confirmation; a finalized settlement is read-only, and the owner
  (`payments.reverse`) can reverse it with a reason and their password.
- Owners and managers see Expenses (`/expenses`, needs `expenses.view`): newest first, filtered by unit, category,
  who pays, dates and archived, with the total of what is shown. `expenses.manage` adds New expense and Edit
  (`/expenses/new`, `/expenses/<id>/edit`): unit, date (not in the future), category, amount, who pays (owner,
  renter or shared, with a line on what each does), supplier, method, note and one invoice per save (uploaded as an
  `expense_invoice` document). The expense page shows the renter's charge when there is one and the invoices, with
  archive, restore and delete; delete asks first and explains that a renter's paid charge blocks it.
- Maintenance (`/maintenance`, needs `maintenance.view`) is in the staff sidebar and the renter's bottom bar. Staff
  see open work first, filtered by status and unit; a renter sees only what they reported. `maintenance.create` adds
  New request / Report a problem (`/maintenance/new`): unit (picked for a renter who rents one), what is wrong,
  details and up to 5 photos taken or chosen on the phone. The request page shows its photos, history and a note
  form with photos until it is closed or cancelled; with `maintenance.manage` it also offers the next step: assign,
  start work, mark resolved (an optional cost, who pays, date and supplier, recorded as an expense), close or cancel
  (with a reason).
- Every member with `notifications.view` gets a bell in the header with their unread count, checked every minute.
  It opens Notifications (`/notifications`): newest first, all or unread only, mark all as read, and a tap marks one
  read and opens what it is about (a payment report, a maintenance request, a deposit settlement or, for a renter,
  their statement). Under the list are the email choices of the member's role; in-app notifications are always on.
- Owners and managers (`activity.view`) see a History card on the unit page (`GET /activity?scope=unit&id=`):
  newest first, ten at a time with Show older, each line linking to its contract, payment, settlement, expense or
  maintenance request.
- Renters get a phone-first portal (360–430px) with a bottom bar: Home (what they owe, next payment, a banner for
  open reports, the latest receipt and the contract), Pay (`/pay`: charges checklist, method pills, proof by camera
  or file through `POST /documents/payment-proofs`), Payments (`/payments`: reports with their status, edit and
  send again after a question, withdraw, receipt PDFs) and Maintenance, with Statement and Documents under More.
  The trial and late-subscription notices are the owner's, so renters do not see them.
- The account's `locale` from `/me` sets the language; the language choice in the user menu overrides it for the visit.
  Copy lives in `src/locales/ar.json` and `en.json`, which must keep the same keys.
- Query and mutation failures that a screen does not handle itself show the global error toast with the
  server's message and `request_id`.

### Components

The look, the shared pieces and the wording rules are in docs/DESIGN.md.

UI components follow the shadcn/ui approach: small components written in this repo (`src/components/ui`) on
top of Radix primitives (`radix-ui`: dropdown menu, toast, label, slot, direction provider), with `clsx` and
`tailwind-merge` in `cn()` and `lucide-react` icons. Radix handles keyboard use, focus and ARIA and follows
the RTL direction from `Direction.Provider`. See docs/QUESTIONS.md (T2.6) for why this stack was chosen.

Use logical utilities only (`ms`/`me`, `ps`/`pe`, `start`/`end`, `text-start`/`text-end`, `rounded-s`/`rounded-e`,
`border-s`/`border-e`). A Playwright test scans every file under `frontend/src` and fails on physical left/right
classes, including variants, negative values and important modifiers. Icons that point a direction take
`rtl:-scale-x-100`.

## Commands

Use Node 24 and npm:

```sh
npm --prefix frontend ci
npm --prefix frontend run dev        # http://127.0.0.1:5173/app/, no WordPress behind it
npm --prefix frontend run build
npm --prefix frontend exec -- playwright install chromium
npm --prefix frontend test
```

The build runs strict TypeScript checks, then writes hashed JS/CSS and `manifest.json` into the root `build/`
directory. Every frontend change must rebuild and commit `build/`; CI rebuilds and rejects any difference.

Playwright starts `vite preview` on port 4173 at `/app/` and runs against the production bundle, with the
REST API mocked per test (`tests/support/api-mock.ts`). The tests cover sign-in to the empty Arabic dashboard,
wrong passwords, the renter home, picking and switching accounts, forgetting a removed account, users with no
account, nonce refresh, the error toast with request id, sign out, the account locale and language switch,
unknown routes, dictionary parity and the manifest, plus the users card and accepting invitations
(`tests/users.spec.ts`). The `/wp-admin` redirect for app users is covered in PHP
by `tests/Integration/WordPressHardeningTest.php`, and the shell page itself by `AppShellTest.php`. Test
artifacts go to the ignored `tests/artifacts/frontend-playwright/`.
