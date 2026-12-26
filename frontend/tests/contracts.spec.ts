import { expect, test } from '@playwright/test';
import ar from '../src/locales/ar.json' with { type: 'json' };
import { error, me, membership, mockApi } from './support/api-mock';

const manager = membership('manager');
const UNIT = '01UN1TAAAAAAAAAAAAAAAAAAAA';
const RENTER = '01RENTERAAAAAAAAAAAAAAAAAA';
const CONTRACT = '01C0NTRACTAAAAAAAAAAAAAAAA';
const egp = (amount: number) => ({ amount, currency: 'EGP' });
const unit = {
  id: UNIT,
  name: 'شقة 12',
  type: 'apartment',
  status: 'available',
  availability_flag: 'available',
  address: null,
  notes: null,
  archived_at: null,
  created_at: '2026-12-14T10:00:00+00:00',
  updated_at: '2026-12-14T10:00:00+00:00',
};
const renter = { id: RENTER, party_type: 'individual', full_name: 'منى علي', mobile: null, email: null };
const contract = (over: Record<string, unknown> = {}) => ({
  id: CONTRACT,
  status: 'draft',
  state: 'draft',
  unit: { id: UNIT, name: 'شقة 12' },
  renter: { id: RENTER, name: 'منى علي' },
  start_date: '2027-01-01',
  end_date: '2027-12-31',
  tracking_start_date: null,
  termination_date: null,
  rent: egp(500000),
  frequency: 1,
  due_day: null,
  grace_days: 0,
  late_fee_type: 'none',
  late_fee_value: 0,
  increase_type: 'none',
  increase_value: 0,
  deposit: egp(1000000),
  deposit_carried_over: false,
  terms: null,
  renews_contract_id: null,
  renewed: false,
  activated_at: null,
  closed_at: null,
  opening_balance: null,
  amendments: [],
  charges: [],
  ...over,
});
const lines = [
  { type: 'deposit', period_start: null, period_end: null, due_date: '2027-01-01', amount: egp(1000000), description: null },
  { type: 'rent', period_start: '2027-01-01', period_end: '2027-01-31', due_date: '2027-01-01', amount: egp(500000), description: null },
];
const page1 = <T>(data: T[]) => ({ status: 200, body: { data, meta: { page: 1, per_page: 100, total: data.length } } });

test('staff create a contract in the wizard, check its schedule and activate it', async ({ page }) => {
  let current = contract();
  const requests = await mockApi(page, {
    'GET me': () => ({ status: 200, body: { data: me([manager], manager) } }),
    'GET units': () => page1([unit]),
    'GET renters': () => page1([renter]),
    'POST contracts/preview': (request) =>
      request.postDataJSON().rent === null
        ? { status: 400, body: error('validation_failed', 'x', 'r', { fields: { rent: 'required' } }) }
        : { status: 200, body: { data: lines } },
    'POST contracts': () => ({ status: 201, body: { data: current } }),
    [`POST contracts/${CONTRACT}/activate`]: () => {
      current = contract({ status: 'active', state: 'upcoming' });
      return { status: 200, body: { data: current } };
    },
    [`GET contracts/${CONTRACT}`]: () => ({ status: 200, body: { data: current } }),
  });
  await page.goto(`/app/contracts/new?unit=${UNIT}`);
  await expect(page.getByRole('heading', { name: ar.newContract })).toBeVisible();
  await expect(page.getByLabel(ar.contractUnit)).toHaveValue(UNIT);
  await page.getByRole('button', { name: ar.next }).click();
  await expect(page.getByText(ar.fieldRequired)).toBeVisible();
  await page.getByLabel(ar.contractRenter).selectOption(RENTER);
  await page.getByRole('button', { name: ar.next }).click();

  await page.getByLabel(ar.contractStart).fill('2027-01-01');
  await page.getByLabel(ar.contractEnd).fill('2027-12-31');
  await page.getByRole('button', { name: ar.previewSchedule }).click();
  await expect(page.getByText(ar.fieldRequired)).toBeVisible();
  await page.getByLabel(`${ar.contractRent} (EGP)`, { exact: true }).fill('٥٠٠٠');
  await page.getByLabel(`${ar.contractDeposit} (EGP)`, { exact: true }).fill('10000');
  await page.getByRole('button', { name: ar.previewSchedule }).click();
  await expect(page.getByRole('table', { name: ar.schedulePreview })).toBeVisible();
  await expect(page.getByRole('table', { name: ar.schedulePreview }).getByRole('row')).toHaveCount(3);
  await page.getByRole('button', { name: ar.next }).click();

  await expect(page.getByRole('heading', { name: ar.contractStepOpening, exact: true })).toBeVisible();
  await page.getByRole('button', { name: ar.next }).click();
  await expect(page.getByText(ar.contractDocumentsLater)).toBeVisible();
  await page.getByRole('button', { name: ar.next }).click();
  await expect(page.getByRole('heading', { name: ar.contractStepReview })).toBeVisible();
  await page.getByRole('button', { name: ar.saveAndActivate }).click();

  await expect(page).toHaveURL(new RegExp(`/app/contracts/${CONTRACT}$`));
  await expect(page.getByText(ar.contractUpcoming)).toBeVisible();
  const created = requests.find((r) => r.key === 'POST contracts')?.body as Record<string, unknown>;
  expect(created).toMatchObject({
    unit_id: UNIT,
    renter_id: RENTER,
    start_date: '2027-01-01',
    end_date: '2027-12-31',
    rent: egp(500000),
    deposit: egp(1000000),
    frequency: 1,
  });
  const activation = requests.find((r) => r.key === `POST contracts/${CONTRACT}/activate`);
  expect(activation?.headers['idempotency-key']).toMatch(/^[0-9a-f-]{32,36}$/);
  expect(requests.some((r) => r.key.startsWith('PUT '))).toBe(false);
});

test('staff end an active contract early with an idempotency key', async ({ page }) => {
  let current = contract({ status: 'active', state: 'current' });
  const requests = await mockApi(page, {
    'GET me': () => ({ status: 200, body: { data: me([manager], manager) } }),
    [`GET contracts/${CONTRACT}`]: () => ({ status: 200, body: { data: current } }),
    [`POST contracts/${CONTRACT}/terminate`]: (request) => {
      if (!request.postDataJSON().termination_date) {
        return { status: 400, body: error('validation_failed', 'x', 'r', { fields: { termination_date: 'required' } }) };
      }
      current = contract({ status: 'terminated', state: 'terminated', termination_date: '2027-06-30' });
      return { status: 200, body: { data: current } };
    },
  });
  await page.goto(`/app/contracts/${CONTRACT}`);
  await page.getByRole('button', { name: ar.terminateContract }).click();
  const dialog = page.getByRole('dialog', { name: ar.terminateContract });
  await dialog.getByRole('button', { name: ar.terminateContract }).click();
  await expect(dialog.getByText(ar.fieldRequired)).toBeVisible();
  await dialog.getByLabel(ar.terminationDate).fill('2027-06-30');
  await dialog.getByRole('button', { name: ar.terminateContract }).click();
  await expect(dialog).toHaveCount(0);
  await expect(page.getByText(ar.contractTerminated)).toBeVisible();
  const calls = requests.filter((r) => r.key === `POST contracts/${CONTRACT}/terminate`);
  expect(calls).toHaveLength(2);
  expect(calls[1].body).toEqual({ termination_date: '2027-06-30' });
  expect(calls[1].headers['idempotency-key']).toBeTruthy();
  expect(calls[1].headers['idempotency-key']).not.toBe(calls[0].headers['idempotency-key']);
});

test('the unit page shows its active contract', async ({ page }) => {
  const queries: string[] = [];
  await mockApi(page, {
    'GET me': () => ({ status: 200, body: { data: me([manager], manager) } }),
    [`GET units/${UNIT}`]: () => ({ status: 200, body: { data: { ...unit, status: 'rented' } } }),
    'GET contracts': (request) => {
      queries.push(new URL(request.url()).search);
      return page1([contract({ status: 'active', state: 'current' })]);
    },
  });
  await page.goto(`/app/units/${UNIT}`);
  await expect(page.getByRole('heading', { name: ar.currentContract })).toBeVisible();
  await expect(page.getByRole('link', { name: /منى علي/ })).toHaveAttribute('href', `/app/contracts/${CONTRACT}`);
  await expect(page.getByRole('link', { name: ar.newContract })).toHaveAttribute('href', `/app/contracts/new?unit=${UNIT}`);
  expect(queries[0]).toBe(`?unit_id=${UNIT}&status=active&per_page=1`);
});

test('staff add a utility charge to a contract and waive what is left on the rent', async ({ page }) => {
  const RENT = '01CHARGERENTAAAAAAAAAAAAAA';
  const DEPOSIT = '01CHARGEDEP0S1TAAAAAAAAAAA';
  const charge = (id: string, type: string, status: string, paid: number, amount: number, description: string | null = null) => ({
    id, type, status, period_start: null, period_end: null, due_date: '2027-01-01', amount: egp(amount), paid: egp(paid), description,
  });
  let charges = [charge(DEPOSIT, 'deposit', 'open', 0, 1000000), charge(RENT, 'rent', 'open', 200000, 500000)];
  const requests = await mockApi(page, {
    'GET me': () => ({ status: 200, body: { data: me([manager], manager) } }),
    [`GET contracts/${CONTRACT}`]: () => ({ status: 200, body: { data: contract({ status: 'active', state: 'current', charges }) } }),
    'POST charges': (request) => {
      const body = request.postDataJSON();
      if (!body.due_date) {
        return { status: 400, body: error('validation_failed', 'x', 'r', { fields: { due_date: 'required' } }) };
      }
      charges = [...charges, charge('01CHARGEUT1LAAAAAAAAAAAAAA', 'utility', 'open', 0, 75050, body.description)];
      return { status: 201, body: { data: charges.at(-1) } };
    },
    [`POST charges/${RENT}/waive`]: () => {
      charges = charges.map((item) => (item.id === RENT ? { ...item, status: 'waived' } : item));
      return { status: 200, body: { data: charges[1] } };
    },
  });

  await page.goto(`/app/contracts/${CONTRACT}`);
  const row = (name: string) => page.getByRole('row').filter({ has: page.getByRole('cell', { name, exact: true }) });
  await expect(row(ar.chargeDeposit)).toHaveCount(1);
  await expect(row(ar.chargeDeposit).getByRole('button', { name: ar.waiveCharge })).toHaveCount(0);

  await page.getByRole('button', { name: ar.addCharge }).click();
  const add = page.getByRole('dialog', { name: ar.addCharge });
  await add.getByLabel(ar.amount).fill('750.50');
  await add.getByLabel(ar.chargeDescription).fill('كهرباء يناير');
  await add.getByRole('button', { name: ar.addCharge }).click();
  await expect(add.getByText(ar.fieldRequired)).toBeVisible();
  await add.getByLabel(ar.dueDate).fill('2027-02-10');
  await add.getByRole('button', { name: ar.addCharge }).click();
  await expect(add).toHaveCount(0);
  await expect(page.getByRole('cell', { name: 'كهرباء يناير' })).toBeVisible();
  const added = requests.filter((request) => request.key === 'POST charges');
  expect(added.at(-1)?.body).toEqual({
    contract_id: CONTRACT, type: 'utility', amount: egp(75050), due_date: '2027-02-10', description: 'كهرباء يناير',
  });
  expect(added[0].headers['idempotency-key']).not.toBe(added[1].headers['idempotency-key']);

  await row(ar.chargeRent).getByRole('button', { name: ar.waiveCharge }).click();
  const waive = page.getByRole('dialog', { name: ar.waiveCharge });
  await waive.getByLabel(ar.voidReason).fill('خصم بالاتفاق');
  await waive.getByRole('button', { name: ar.waiveCharge }).click();
  await expect(waive).toHaveCount(0);
  await expect(page.getByText(ar.chargeWaived, { exact: true })).toBeVisible();
  const waived = requests.find((request) => request.key === `POST charges/${RENT}/waive`);
  expect(waived?.body).toEqual({ reason: 'خصم بالاتفاق' });
});
