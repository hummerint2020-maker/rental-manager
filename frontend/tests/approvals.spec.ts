import { expect, test, type Page } from '@playwright/test';
import ar from '../src/locales/ar.json' with { type: 'json' };
import en from '../src/locales/en.json' with { type: 'json' };
import { error, me, membership, mockApi } from './support/api-mock';

const owner = membership('owner');
const RENTER = '01RENTERAAAAAAAAAAAAAAAAAA';
const SUBMISSION = '01SBMNAAAAAAAAAAAAAAAAAAAA';
const DOCUMENT = '01D0CVMENTAAAAAAAAAAAAAAAA';
const PAYMENT = '01PAYMENTAAAAAAAAAAAAAAAAA';
const RECEIPT = '01RECE1PTAAAAAAAAAAAAAAAAA';
const JANUARY = '01CHARGEJANAAAAAAAAAAAAAAA';
const FEBRUARY = '01CHARGEFEBAAAAAAAAAAAAAAA';
const egp = (amount: number) => ({ amount, currency: 'EGP' });
// A 1×1 PNG, served as the proof picture.
const PNG = Buffer.from(
  'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=',
  'base64',
);

const charge = (id: string, due: string, amount: number) => ({
  id,
  type: 'rent',
  status: 'open',
  state: 'due',
  period_start: due,
  period_end: null,
  due_date: due,
  amount: egp(amount),
  paid: egp(0),
  remaining: egp(amount),
  partially_paid: false,
  description: null,
});
const open = [charge(JANUARY, '2026-11-01', 500000), charge(FEBRUARY, '2026-12-01', 500000)];

const submission = (over: Record<string, unknown> = {}) => ({
  id: SUBMISSION,
  status: 'pending',
  renter: { id: RENTER, name: 'Mona Hassan' },
  amount: egp(600000),
  paid_on: '2026-12-05',
  method: 'instapay',
  reference: 'IP-778',
  note: 'Paid for November',
  duplicate: true,
  charges: [{ ...charge(JANUARY, '2026-11-01', 500000), remaining: egp(500000) }],
  payment: null,
  decided_at: null,
  created_at: '2026-12-05T09:00:00Z',
  updated_at: '2026-12-05T09:00:00Z',
  documents: [{ id: DOCUMENT, type: 'payment_proof' }],
  events: [
    {
      action: 'submitted',
      actor: { role: 'renter', name: 'Mona Hassan' },
      reason_code: null,
      note: null,
      changes: {},
      at: '2026-12-05T09:00:00Z',
    },
  ],
  ...over,
});

async function serveProof(page: Page) {
  await page.route(`**/rental-manager/v1/documents/${DOCUMENT}/download`, (route) =>
    route.fulfill({ status: 200, contentType: 'image/png', body: PNG }),
  );
}

test('staff work the approvals queue and approve a report with a split of their own', async ({ page }) => {
  let current = submission();
  const lists: string[] = [];
  const requests = await mockApi(page, {
    'GET me': () => ({ status: 200, body: { data: me([owner], owner, 'en') } }),
    'GET submissions': (request) => {
      const status = new URL(request.url()).searchParams.get('status') ?? 'all';
      lists.push(status);
      const rows = status === 'pending' || status === 'all' ? [current] : [];
      return { status: 200, body: { data: rows, meta: { page: 1, per_page: 25, total: rows.length } } };
    },
    [`GET submissions/${SUBMISSION}`]: () => ({ status: 200, body: { data: current } }),
    'GET charges': () => ({ status: 200, body: { data: open, meta: { page: 1, per_page: 100, total: 2 } } }),
    [`POST submissions/${SUBMISSION}/approve`]: () => {
      current = submission({
        status: 'approved',
        decided_at: '2026-12-06T10:00:00Z',
        payment: {
          id: PAYMENT,
          status: 'posted',
          amount: egp(550000),
          received_on: '2026-12-04',
          receipt: { id: RECEIPT, number: 'RCPT-2026-000007' },
        },
        events: [
          ...submission().events,
          {
            action: 'approved',
            actor: { role: 'owner', name: 'Ahmed' },
            reason_code: null,
            note: null,
            changes: {},
            at: '2026-12-06T10:00:00Z',
          },
        ],
      });
      return { status: 200, body: { data: current } };
    },
  });
  await serveProof(page);

  await page.goto('/app/');
  await page.getByRole('navigation', { name: 'Main menu' }).first().getByRole('link', { name: en.approvals }).click();
  await expect(page.getByRole('heading', { name: en.approvals })).toBeVisible();
  expect(lists[0]).toBe('pending');
  const row = page.getByRole('link', { name: /Mona Hassan/ });
  await expect(row.getByText('Possible duplicate')).toBeVisible();
  await row.click();

  await expect(page).toHaveURL(new RegExp(`/app/approvals/${SUBMISSION}$`));
  await expect(page.getByRole('status').filter({ hasText: 'same reference' })).toBeVisible();
  await expect(page.getByText('Paid for November')).toBeVisible();
  const proof = page.getByRole('img', { name: 'Proof file 1' });
  await expect(proof).toBeVisible();
  await page.getByRole('button', { name: 'Zoom in' }).click();
  await expect(page.getByText('150%')).toBeVisible();
  await page.getByRole('button', { name: 'Rotate' }).click();
  await expect(proof).toHaveAttribute('style', /rotate\(90deg\)/);
  await expect(page.getByText('Reported by the renter')).toBeVisible();

  await expect(page.getByLabel('Amount received')).toHaveValue('6000');
  await page.getByLabel('Amount received').fill('5500');
  await page.getByLabel('Date received').fill('2026-12-04');
  await page.getByLabel('Choose charges').check();
  // The split starts from the charge the renter named.
  await expect(page.getByRole('row', { name: /named by the renter/ }).getByRole('textbox')).toHaveValue('5000');
  await page.getByRole('row', { name: /Dec 2026/ }).getByRole('textbox').fill('500');
  await page.getByRole('button', { name: 'Approve' }).click();

  await expect(page.getByText('Approved', { exact: true }).first()).toBeVisible();
  await expect(page.getByRole('link', { name: 'RCPT-2026-000007' })).toBeVisible();
  await expect(page.getByRole('button', { name: 'Approve' })).toHaveCount(0);
  const sent = requests.filter((entry) => entry.key === `POST submissions/${SUBMISSION}/approve`);
  expect(sent).toHaveLength(1);
  expect(sent[0].headers['idempotency-key']).toBeTruthy();
  expect(sent[0].body).toEqual({
    amount: egp(550000),
    received_on: '2026-12-04',
    allocations: [
      { charge_id: JANUARY, amount: egp(500000) },
      { charge_id: FEBRUARY, amount: egp(50000) },
    ],
  });
});

test('staff reject with a reason, ask for a clarification, and see a report someone else decided', async ({ page }) => {
  const requests = await mockApi(page, {
    'GET me': () => ({ status: 200, body: { data: me([owner], owner, 'en') } }),
    [`GET submissions/${SUBMISSION}`]: () => ({ status: 200, body: { data: submission({ duplicate: false, documents: [] }) } }),
    'GET charges': () => ({ status: 200, body: { data: open, meta: { page: 1, per_page: 100, total: 2 } } }),
    'GET submissions': () => ({ status: 200, body: { data: [], meta: { page: 1, per_page: 25, total: 0 } } }),
    [`POST submissions/${SUBMISSION}/reject`]: () => ({
      status: 200,
      body: {
        data: submission({
          status: 'rejected',
          duplicate: false,
          documents: [],
          events: [
            ...submission().events,
            {
              action: 'rejected',
              actor: { role: 'owner', name: 'Ahmed' },
              reason_code: 'other',
              note: 'The transfer went to another account',
              changes: {},
              at: '2026-12-06T10:00:00Z',
            },
          ],
        }),
      },
    }),
    [`POST submissions/${SUBMISSION}/clarify`]: () => ({
      status: 409,
      body: error('submission_not_pending', 'This payment report was already decided or is waiting for the renter.'),
    }),
  });

  await page.goto(`/app/approvals/${SUBMISSION}`);
  await expect(page.getByText('No proof was attached.')).toBeVisible();
  await expect(page.getByRole('status').filter({ hasText: 'same reference' })).toHaveCount(0);

  await page.getByRole('button', { name: 'Ask for clarification' }).click();
  const ask = page.getByRole('dialog', { name: 'Ask for clarification' });
  await ask.getByRole('button', { name: 'Send' }).click();
  await expect(ask.getByText('This field is required.')).toBeVisible();
  await ask.getByLabel('Question for the renter').fill('Which account did you send it from?');
  await ask.getByRole('button', { name: 'Send' }).click();
  await expect(page.getByRole('alert')).toHaveText('This payment report was already decided or is waiting for the renter.');
  expect(requests.find((entry) => entry.key.endsWith('/clarify'))?.body).toEqual({
    note: 'Which account did you send it from?',
  });

  await page.getByRole('button', { name: 'Reject' }).click();
  const reject = page.getByRole('dialog', { name: 'Reject' });
  await reject.getByRole('button', { name: 'Reject' }).click();
  await expect(reject.getByText('This field is required.')).toBeVisible();
  await reject.getByLabel('Reason').selectOption('other');
  await reject.getByRole('button', { name: 'Reject' }).click();
  await expect(reject.getByText('This field is required.')).toBeVisible();
  await reject.getByLabel('Note').fill('The transfer went to another account');
  await reject.getByRole('button', { name: 'Reject' }).click();

  await expect(reject).toHaveCount(0);
  await expect(page.getByText('Another reason')).toBeVisible();
  await expect(page.getByText('The transfer went to another account')).toBeVisible();
  await expect(page.getByRole('button', { name: 'Approve' })).toHaveCount(0);
  expect(requests.filter((entry) => entry.key.endsWith('/approve'))).toHaveLength(0);
  expect(requests.find((entry) => entry.key.endsWith('/reject'))?.body).toEqual({
    reason_code: 'other',
    note: 'The transfer went to another account',
  });
});

test('a renter cannot open the approvals queue', async ({ page }) => {
  const renterRole = membership('renter');
  await mockApi(page, { 'GET me': () => ({ status: 200, body: { data: me([renterRole], renterRole) } }) });
  await page.goto('/app/approvals');
  await expect(page.getByRole('heading', { name: ar.notFound })).toBeVisible();
  await expect(page.getByRole('link', { name: ar.approvals })).toHaveCount(0);
});
