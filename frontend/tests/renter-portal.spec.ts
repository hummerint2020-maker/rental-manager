import { expect, test } from '@playwright/test';
import en from '../src/locales/en.json' with { type: 'json' };
import { me, membership, mockApi } from './support/api-mock';

const renterRole = membership('renter');
const RENTER = '01RENTERAAAAAAAAAAAAAAAAAA';
const SUBMISSION = '01SBMNAAAAAAAAAAAAAAAAAAAA';
const PROOF = '01PR00FAAAAAAAAAAAAAAAAAAA';
const RECEIPT = '01RECE1PTAAAAAAAAAAAAAAAAA';
const NOVEMBER = '01CHARGEN0VAAAAAAAAAAAAAAA';
const DECEMBER = '01CHARGEDECAAAAAAAAAAAAAAA';
const egp = (amount: number) => ({ amount, currency: 'EGP' });
const page0 = <T,>(data: T[]) => ({ data, meta: { page: 1, per_page: 100, total: data.length } });

test.use({ viewport: { width: 390, height: 844 } });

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
const open = [charge(DECEMBER, '2026-12-01', 500000), charge(NOVEMBER, '2026-11-01', 500000)];
const renter = { id: RENTER, party_type: 'individual', full_name: 'Mona Hassan', mobile: null, email: null, employer: null, emergency_contact: null, id_number_last4: null };
const receipt = {
  id: RECEIPT,
  number: 'RCPT-2026-000003',
  status: 'issued',
  renter: { id: RENTER, name: 'Mona Hassan' },
  payment_id: null,
  received_on: '2026-10-02',
  amount: egp(500000),
  issued_at: '2026-10-02T10:00:00Z',
  voided_at: null,
};
const statement = {
  renter: { id: RENTER, name: 'Mona Hassan' },
  currency: 'EGP',
  from: null,
  to: '2026-12-16',
  opening_balance: egp(0),
  total_debit: egp(1000000),
  total_credit: egp(0),
  closing_balance: egp(1000000),
  lines: [],
};
const contract = {
  id: '01C0NTRACTAAAAAAAAAAAAAAAA',
  status: 'active',
  state: 'current',
  unit: { id: '01VN1TAAAAAAAAAAAAAAAAAAAA', name: 'Flat 12' },
  renter: { id: RENTER, name: 'Mona Hassan' },
  start_date: '2026-01-01',
  end_date: '2026-12-31',
  rent: egp(500000),
};
const submission = (over: Record<string, unknown> = {}) => ({
  id: SUBMISSION,
  status: 'pending',
  renter: { id: RENTER, name: 'Mona Hassan' },
  amount: egp(500000),
  paid_on: '2026-12-10',
  method: 'instapay',
  reference: 'IP-1',
  note: null,
  duplicate: false,
  charges: [{ ...charge(NOVEMBER, '2026-11-01', 500000) }],
  payment: null,
  decided_at: null,
  created_at: '2026-12-10T09:00:00Z',
  updated_at: '2026-12-10T09:00:00Z',
  documents: [{ id: PROOF, type: 'payment_proof' }],
  events: [],
  ...over,
});

test('a renter sees their home and reports a payment with a proof from a phone', async ({ page }) => {
  let reports: unknown[] = [];
  const requests = await mockApi(page, {
    'GET me': () => ({ status: 200, body: { data: me([renterRole], renterRole, 'en') } }),
    'GET renters': () => ({ status: 200, body: page0([renter]) }),
    [`GET renters/${RENTER}/statement`]: () => ({ status: 200, body: { data: statement } }),
    'GET charges': () => ({ status: 200, body: page0(open) }),
    'GET submissions': () => ({ status: 200, body: page0(reports) }),
    'GET receipts': () => ({ status: 200, body: page0([receipt]) }),
    'GET contracts': () => ({ status: 200, body: page0([contract]) }),
    'POST documents/payment-proofs': () => ({ status: 201, body: { data: { id: PROOF, name: 'transfer.png' } } }),
    'POST submissions': () => {
      reports = [submission()];
      return { status: 201, body: { data: submission() } };
    },
    [`GET submissions/${SUBMISSION}`]: () => ({ status: 200, body: { data: submission() } }),
  });

  await page.goto('/app/');
  await expect(page.getByTestId('balance')).toHaveText(/10,000/);
  await expect(page.getByText('Flat 12')).toBeVisible();
  await expect(page.getByText('RCPT-2026-000003')).toBeVisible();
  // The next payment is the oldest open charge.
  await expect(page.getByText(/1 Nov 2026/)).toBeVisible();
  await expect(page.getByRole('status')).toHaveCount(0);

  await page.getByRole('link', { name: en.iPaid }).click();
  await expect(page.getByRole('heading', { name: en.iPaid })).toBeVisible();
  await page.getByRole('checkbox', { name: /Nov 2026/ }).check();
  await expect(page.getByLabel('Amount paid')).toHaveValue('5000');
  await page.getByRole('checkbox', { name: /Dec 2026/ }).check();
  await expect(page.getByLabel('Amount paid')).toHaveValue('10000');
  await page.getByRole('checkbox', { name: /Dec 2026/ }).uncheck();
  await page.getByLabel('Paid on').fill('2026-12-10');
  await page.getByLabel('Reference (optional)').fill('IP-1');
  await page.getByRole('button', { name: 'Send for approval' }).click();
  await expect(page.getByText('Attach a proof of payment, unless you paid in cash.')).toBeVisible();
  expect(requests.filter((entry) => entry.key === 'POST submissions')).toHaveLength(0);

  await page.getByLabel('Choose a file').setInputFiles({ name: 'transfer.png', mimeType: 'image/png', buffer: Buffer.from('png') });
  await expect(page.getByText('transfer.png')).toBeVisible();
  const upload = requests.find((entry) => entry.key === 'POST documents/payment-proofs');
  expect(upload?.headers['content-type']).toContain('multipart/form-data');
  await page.getByRole('button', { name: 'Send for approval' }).click();

  await expect(page).toHaveURL(new RegExp(`/app/payments/${SUBMISSION}$`));
  await expect(page.getByText('Waiting for approval')).toBeVisible();
  const sent = requests.filter((entry) => entry.key === 'POST submissions');
  expect(sent).toHaveLength(1);
  expect(sent[0].headers['idempotency-key']).toBeTruthy();
  expect(sent[0].body).toEqual({
    amount: egp(500000),
    paid_on: '2026-12-10',
    method: 'instapay',
    reference: 'IP-1',
    note: null,
    charge_ids: [NOVEMBER],
    document_ids: [PROOF],
  });

  await page.getByRole('navigation', { name: 'Main menu' }).getByRole('link', { name: 'Home' }).click();
  await expect(page.getByRole('status')).toHaveText('Your payment report is waiting for approval.');
});

test('a renter answers a clarification by editing the report, and can withdraw one', async ({ page }) => {
  let current = submission({
    status: 'clarification_requested',
    events: [
      { action: 'submitted', actor: { role: 'renter', name: 'Mona Hassan' }, reason_code: null, note: null, changes: {}, at: '2026-12-10T09:00:00Z' },
      { action: 'clarification_requested', actor: { role: 'owner', name: 'Ahmed' }, reason_code: null, note: 'Which bank did you send it from?', changes: {}, at: '2026-12-11T09:00:00Z' },
    ],
  });
  const requests = await mockApi(page, {
    'GET me': () => ({ status: 200, body: { data: me([renterRole], renterRole, 'en') } }),
    'GET renters': () => ({ status: 200, body: page0([renter]) }),
    'GET charges': () => ({ status: 200, body: page0(open) }),
    'GET submissions': () => ({ status: 200, body: page0([current]) }),
    'GET receipts': () => ({ status: 200, body: page0([]) }),
    [`GET submissions/${SUBMISSION}`]: () => ({ status: 200, body: { data: current } }),
    [`PUT submissions/${SUBMISSION}`]: () => {
      current = submission({ amount: egp(450000), note: 'From my CIB account' });
      return { status: 200, body: { data: current } };
    },
    [`POST submissions/${SUBMISSION}/withdraw`]: () => {
      current = submission({ status: 'withdrawn', amount: egp(450000) });
      return { status: 200, body: { data: current } };
    },
  });

  await page.goto('/app/payments');
  await page.getByRole('link', { name: /Clarification asked/ }).click();
  await expect(page.getByText('Which bank did you send it from?')).toBeVisible();
  await page.getByRole('link', { name: 'Edit and send again' }).click();
  await expect(page.getByRole('heading', { name: 'Edit payment report' })).toBeVisible();
  await expect(page.getByRole('checkbox', { name: /Nov 2026/ })).toBeChecked();
  await expect(page.getByText(/1 file\(s\) already attached/)).toBeVisible();
  await page.getByLabel('Amount paid').fill('4500');
  await page.getByLabel('Note (optional)').fill('From my CIB account');
  await page.getByRole('button', { name: 'Send again' }).click();

  await expect(page.getByText('Waiting for approval')).toBeVisible();
  const put = requests.find((entry) => entry.key === `PUT submissions/${SUBMISSION}`);
  expect(put?.body).toEqual({
    amount: egp(450000),
    paid_on: '2026-12-10',
    method: 'instapay',
    reference: 'IP-1',
    note: 'From my CIB account',
    charge_ids: [NOVEMBER],
    document_ids: [],
  });

  await page.getByRole('button', { name: 'Withdraw report' }).click();
  await page.getByRole('alertdialog').getByRole('button', { name: 'Withdraw report' }).click();
  await expect(page.getByText('Withdrawn')).toBeVisible();
  await expect(page.getByRole('button', { name: 'Withdraw report' })).toHaveCount(0);
});

test('a renter downloads their documents and reads their statement', async ({ page }) => {
  await mockApi(page, {
    'GET me': () => ({ status: 200, body: { data: me([renterRole], renterRole, 'en') } }),
    'GET renters': () => ({ status: 200, body: page0([renter]) }),
    [`GET renters/${RENTER}/statement`]: () => ({ status: 200, body: { data: statement } }),
    'GET documents': () => ({
      status: 200,
      body: page0([
        {
          id: PROOF,
          type: 'payment_proof',
          status: 'attached',
          name: 'transfer.png',
          mime: 'image/png',
          size_bytes: 3,
          sensitive: true,
          internal: false,
          created_at: '2026-12-10T09:00:00+00:00',
          attached_at: '2026-12-10T09:00:00+00:00',
        },
      ]),
    }),
  });
  await page.route(`**/rental-manager/v1/documents/${PROOF}/download`, (route) =>
    route.fulfill({
      status: 200,
      contentType: 'image/png',
      headers: { 'Content-Disposition': 'attachment; filename="transfer.png"' },
      body: Buffer.from('png'),
    }),
  );

  await page.goto('/app/documents');
  await expect(page.getByText('Payment proof')).toBeVisible();
  const download = page.waitForEvent('download');
  await page.getByRole('button', { name: 'Download transfer.png' }).click();
  expect((await download).suggestedFilename()).toBe('transfer.png');

  await page.getByRole('navigation', { name: 'Main menu' }).getByRole('button', { name: en.more }).click();
  await page.getByRole('dialog').getByRole('link', { name: 'Statement' }).click();
  await expect(page.getByRole('heading', { name: 'Statement', level: 1 })).toBeVisible();
  await expect(page.getByText(/10,000/).first()).toBeVisible();
});
