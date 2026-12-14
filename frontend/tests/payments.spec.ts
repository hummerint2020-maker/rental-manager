import { expect, test } from '@playwright/test';
import ar from '../src/locales/ar.json' with { type: 'json' };
import { error, me, membership, mockApi } from './support/api-mock';

const manager = membership('manager');
const RENTER = '01RENTERAAAAAAAAAAAAAAAAAA';
const PAYMENT = '01PAYMENTAAAAAAAAAAAAAAAAA';
const DEPOSIT = '01CHARGEDEP0S1TAAAAAAAAAAA';
const JANUARY = '01CHARGEJANAAAAAAAAAAAAAAA';
const egp = (amount: number) => ({ amount, currency: 'EGP' });
const renter = {
  id: RENTER,
  party_type: 'individual',
  full_name: 'منى حسن',
  mobile: '+201001234567',
  email: null,
  employer: null,
  emergency_contact: null,
  id_number_last4: null,
  portal: 'none',
  archived_at: null,
  created_at: '2026-12-14T10:00:00+00:00',
  updated_at: '2026-12-14T10:00:00+00:00',
};
const charge = (id: string, type: string, due: string, amount: number) => ({
  id,
  type,
  status: 'open',
  state: 'upcoming',
  period_start: type === 'rent' ? due : null,
  period_end: null,
  due_date: due,
  amount: egp(amount),
  paid: egp(0),
  remaining: egp(amount),
  partially_paid: false,
  description: null,
});
const open = [charge(DEPOSIT, 'deposit', '2027-01-01', 1000000), charge(JANUARY, 'rent', '2027-01-01', 500000)];
const payment = (allocations: { id: string; type: string; amount: number }[], unallocated: number) => ({
  id: PAYMENT,
  status: 'posted',
  renter: { id: RENTER, name: 'منى حسن' },
  amount: egp(1200000),
  received_on: '2026-12-01',
  method: 'cash',
  reference: 'R-7',
  allocated: egp(1200000 - unallocated),
  unallocated: egp(unallocated),
  allocations: allocations.map((line) => ({
    charge: { id: line.id, type: line.type, period_start: null, period_end: null, due_date: '2027-01-01', description: null },
    amount: egp(line.amount),
    reversed: false,
  })),
  created_at: '2026-12-14T10:00:00Z',
});

test('staff record a payment that pays the oldest charges first', async ({ page }) => {
  let posts = 0;
  const requests = await mockApi(page, {
    'GET me': () => ({ status: 200, body: { data: me([manager], manager) } }),
    [`GET renters/${RENTER}`]: () => ({ status: 200, body: { data: renter } }),
    'GET charges': (request) => {
      expect(new URL(request.url()).searchParams.get('renter_id')).toBe(RENTER);
      return { status: 200, body: { data: open, meta: { page: 1, per_page: 100, total: 2 } } };
    },
    [`GET renters/${RENTER}/credit`]: () => ({ status: 200, body: { data: { credit: egp(25000) } } }),
    'POST payments': () => {
      posts += 1;
      // The first answer is lost; the retry must carry the same key.
      if (posts === 1) return { status: 503, body: error('internal_error', 'down') };
      return {
        status: 201,
        body: { data: payment([{ id: DEPOSIT, type: 'deposit', amount: 1000000 }, { id: JANUARY, type: 'rent', amount: 200000 }], 0) },
      };
    },
    [`GET payments/${PAYMENT}`]: () => ({
      status: 200,
      body: { data: payment([{ id: DEPOSIT, type: 'deposit', amount: 1000000 }, { id: JANUARY, type: 'rent', amount: 200000 }], 0) },
    }),
  });

  await page.goto(`/app/renters/${RENTER}`);
  await page.getByRole('link', { name: ar.recordPayment }).click();
  await expect(page.getByRole('heading', { name: ar.recordPayment })).toBeVisible();
  await expect(page.getByText(ar.renterCredit)).toBeVisible();
  await expect(page.getByRole('row')).toHaveCount(3);

  await page.getByLabel(ar.amount).fill('12000');
  await page.getByLabel(ar.receivedOn).fill('2026-12-01');
  await page.getByLabel(ar.paymentMethod).selectOption('cash');
  await page.getByLabel(ar.paymentReference).fill('R-7');
  await page.getByRole('button', { name: ar.savePayment }).click();
  await expect(page.getByRole('alert')).toBeVisible();
  await page.getByRole('button', { name: ar.savePayment }).click();

  await expect(page).toHaveURL(new RegExp(`/app/payments/${PAYMENT}$`));
  await expect(page.getByRole('heading', { name: new RegExp(ar.payment) })).toBeVisible();
  await expect(page.getByRole('cell', { name: ar.chargeDeposit })).toBeVisible();
  const sent = requests.filter((entry) => entry.key === 'POST payments');
  expect(sent).toHaveLength(2);
  expect(sent[0].headers['idempotency-key']).toBeTruthy();
  expect(sent[1].headers['idempotency-key']).toBe(sent[0].headers['idempotency-key']);
  expect(sent[1].body).toEqual({
    renter_id: RENTER,
    amount: egp(1200000),
    received_on: '2026-12-01',
    method: 'cash',
    reference: 'R-7',
  });
});

test('staff split a payment across the charges they choose', async ({ page }) => {
  const requests = await mockApi(page, {
    'GET me': () => ({ status: 200, body: { data: me([manager], manager, 'en') } }),
    [`GET renters/${RENTER}`]: () => ({ status: 200, body: { data: renter } }),
    'GET charges': () => ({ status: 200, body: { data: open, meta: { page: 1, per_page: 100, total: 2 } } }),
    [`GET renters/${RENTER}/credit`]: () => ({ status: 200, body: { data: { credit: egp(0) } } }),
    'POST payments': (request) => {
      const body = request.postDataJSON() as { received_on: string };
      if (body.received_on === '2999-01-01') {
        return { status: 400, body: error('validation_failed', 'bad', 'req-1', { fields: { received_on: 'too_large' } }) };
      }
      return { status: 201, body: { data: payment([{ id: JANUARY, type: 'rent', amount: 500000 }], 700000) } };
    },
    [`GET payments/${PAYMENT}`]: () => ({ status: 200, body: { data: payment([{ id: JANUARY, type: 'rent', amount: 500000 }], 700000) } }),
  });

  await page.goto(`/app/renters/${RENTER}/payment`);
  await page.getByLabel('Amount', { exact: true }).fill('12000');
  await page.getByLabel('Choose charges').check();
  await page.getByRole('row', { name: /Rent/ }).getByRole('button', { name: 'Pay in full' }).click();
  await expect(page.getByText('Left as credit')).toBeVisible();
  await page.getByRole('row', { name: /Deposit/ }).getByRole('textbox').fill('9000');
  await page.getByRole('button', { name: 'Save payment' }).click();
  await expect(page.getByRole('alert')).toHaveText('The charges you chose add up to more than the payment.');
  await page.getByRole('row', { name: /Deposit/ }).getByRole('textbox').fill('');

  await page.getByLabel('Date received').fill('2999-01-01');
  await page.getByRole('button', { name: 'Save payment' }).click();
  await expect(page.getByText("The date can't be after today.")).toBeVisible();
  await page.getByLabel('Date received').fill('2026-12-01');
  await page.getByRole('button', { name: 'Save payment' }).click();

  await expect(page.getByRole('heading', { name: /Payment/ })).toBeVisible();
  await expect(page.getByText('Kept as credit')).toBeVisible();
  const last = requests.filter((entry) => entry.key === 'POST payments').at(-1);
  expect(last?.body).toMatchObject({ allocations: [{ charge_id: JANUARY, amount: egp(500000) }] });
});

test('a renter cannot open the payment form', async ({ page }) => {
  const renterRole = membership('renter');
  await mockApi(page, { 'GET me': () => ({ status: 200, body: { data: me([renterRole], renterRole) } }) });
  await page.goto(`/app/renters/${RENTER}/payment`);
  await expect(page.getByRole('heading', { name: ar.notFound })).toBeVisible();
});
