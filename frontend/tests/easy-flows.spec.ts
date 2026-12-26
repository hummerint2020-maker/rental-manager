import { expect, test } from '@playwright/test';
import ar from '../src/locales/ar.json' with { type: 'json' };
import { me, membership, mockApi } from './support/api-mock';

const owner = membership('owner');
const UNIT = '01UN1TAAAAAAAAAAAAAAAAAAAA';
const MONA = '01RENTERAAAAAAAAAAAAAAAAAA';
const KARIM = '01RENTERBBBBBBBBBBBBBBBBBB';
const CONTRACT = '01C0NTRACTAAAAAAAAAAAAAAAA';
const egp = (amount: number) => ({ amount, currency: 'EGP' });
const list = <T>(data: T[]) => ({ status: 200, body: { data, meta: { page: 1, per_page: 100, total: data.length } } });
const renter = (id: string, full_name: string) => ({
  id, party_type: 'individual', full_name, mobile: null, email: null, id_number_last4: null, emergency_contact: null,
  employer: null, archived_at: null, created_at: '2026-12-14T10:00:00Z', portal_status: 'none',
});
const unit = (id: string, name: string, status: string) => ({
  id, name, type: 'apartment', status, availability_flag: 'available', address: null, notes: null, archived_at: null,
  created_at: '2026-12-14T10:00:00Z', updated_at: '2026-12-14T10:00:00Z',
});
const reader = () => {
  const body = me([owner], owner);
  return { status: 200, body: { data: { ...body, current: { ...body.current, permissions: [...body.current!.permissions, 'reports.view'] } } } };
};
const overdue = {
  as_of: '2026-12-26', currency: 'EGP', filters: { renter_id: null, unit_id: null },
  rows: [{
    charge: { id: '01CHARGEAAAAAAAAAAAAAAAAAA', type: 'rent', description: null, due_date: '2026-11-01', amount: egp(700000) },
    renter: { id: KARIM, name: 'كريم سامي' }, unit: { id: UNIT, name: 'شقة 2' }, days_overdue: 50, bucket: '31_60', remaining: egp(700000),
  }],
  buckets: { '1_30': egp(0), '31_60': egp(700000), '61_90': egp(0), '91_plus': egp(0) }, total: egp(700000),
};
const charge = (id: string, due_date: string, remaining: number) => ({
  id, type: 'rent', status: 'open', state: 'open', period_start: due_date, period_end: due_date, due_date,
  amount: egp(700000), paid: egp(700000 - remaining), remaining: egp(remaining), partially_paid: false, description: null,
});

test('recording a payment starts from who paid, offers the usual amounts and shows what each covers', async ({ page }) => {
  await page.clock.setFixedTime(new Date('2026-12-26T10:00:00Z'));
  const requests = await mockApi(page, {
    'GET me': reader,
    'GET renters': () => list([renter(MONA, 'منى حسن'), renter(KARIM, 'كريم سامي')]),
    'GET contracts': () => list([]),
    'GET reports/overdue': () => ({ status: 200, body: { data: overdue } }),
    [`GET renters/${KARIM}`]: () => ({ status: 200, body: { data: renter(KARIM, 'كريم سامي') } }),
    [`GET renters/${KARIM}/credit`]: () => ({ status: 200, body: { data: { credit: egp(0) } } }),
    'GET charges': () =>
      list([charge('01CHARGE1', '2026-11-01', 700000), charge('01CHARGE2', '2026-12-01', 700000), charge('01CHARGE3', '2027-01-01', 700000)]),
    'POST payments': () => ({ status: 422, body: { error: { code: 'x', message: 'توقف', details: {}, request_id: 'r' } } }),
  });
  await page.goto('/app/units');
  await page.getByRole('button', { name: ar.quickAdd }).click();
  await page.getByRole('menuitem', { name: ar.recordPayment }).click();
  const rows = page.getByRole('main').getByRole('listitem');
  // The late renter first, with what is late.
  await expect(rows.first()).toContainText('كريم سامي');
  await expect(rows.first()).toContainText('7,000');
  await rows.first().getByRole('link').click();

  await page.getByRole('button', { name: new RegExp(ar.payAllDue) }).click();
  await expect(page.getByLabel(ar.amount)).toHaveValue('14000');
  const row = (day: RegExp) => page.getByRole('row', { name: day });
  await expect(row(/1 نوفمبر 2026/)).toContainText(ar.willBePaid);
  await expect(row(/1 ديسمبر 2026/)).toContainText(ar.willBePaid);
  await expect(row(/1 يناير 2027/)).not.toContainText(ar.willBePaid);

  await page.getByLabel(ar.amount).fill('10000');
  await expect(row(/1 ديسمبر 2026/)).toContainText('3,000');
  await page.getByLabel(ar.amount).fill('25000');
  await expect(page.getByText(ar.leftAsCredit)).toBeVisible();

  await page.getByRole('button', { name: new RegExp(ar.payOldest) }).click();
  await page.getByRole('button', { name: ar.savePayment }).click();
  await expect(page.getByRole('alert')).toBeVisible();
  // The server still decides the split: the preview sends no allocations of its own.
  expect(requests.find((entry) => entry.key === 'POST payments')?.body).toEqual({
    renter_id: KARIM, amount: egp(700000), received_on: '2026-12-26', method: 'instapay', reference: null,
  });
});

test('the contract wizard adds a missing unit and comes back with it chosen', async ({ page }) => {
  const NEW = '01UN1TBBBBBBBBBBBBBBBBBBBB';
  let units = [unit(UNIT, 'شقة 1', 'rented')];
  await mockApi(page, {
    'GET me': reader,
    'GET units': () => list(units),
    'GET renters': () => list([renter(MONA, 'منى حسن')]),
    'POST units': () => {
      units = [...units, unit(NEW, 'شقة 9', 'available')];
      return { status: 201, body: { data: units[1] } };
    },
  });
  await page.goto('/app/contracts/new');
  await expect(page.getByLabel(ar.contractUnit).locator('option', { hasText: 'شقة 1' })).toHaveText(`شقة 1 (${ar.unitStatusRented})`);
  await page.getByLabel(ar.contractRenter).selectOption(MONA);
  await page.getByRole('main').getByRole('link', { name: ar.addUnit }).click();
  await page.getByLabel(ar.unitName).fill('شقة 9');
  await page.getByRole('button', { name: ar.addUnit }).click();

  await expect(page.getByLabel(ar.contractUnit)).toHaveValue(NEW);
  await expect(page.getByLabel(ar.contractRenter)).toHaveValue(MONA);
});

test('the contract ends a year after it starts unless staff say otherwise, and an old one asks about the past', async ({ page }) => {
  await page.clock.setFixedTime(new Date('2026-12-26T10:00:00Z'));
  await mockApi(page, {
    'GET me': reader,
    'GET units': () => list([unit(UNIT, 'شقة 1', 'available')]),
    'GET renters': () => list([renter(MONA, 'منى حسن')]),
    'POST contracts/preview': () => ({ status: 400, body: { error: { code: 'validation_failed', message: 'x', details: { fields: { due_day: 'too_large' } }, request_id: 'r' } } }),
  });
  await page.goto(`/app/contracts/new?unit=${UNIT}&renter=${MONA}`);
  await expect(page.getByLabel(ar.contractRenter)).toHaveValue(MONA);
  await page.getByRole('button', { name: ar.next }).click();
  const start = page.getByLabel(ar.contractStart);
  const end = page.getByLabel(ar.contractEnd);
  await start.fill('2027-03-01');
  await expect(end).toHaveValue('2028-02-29');
  await start.fill('2027-04-15');
  await expect(end).toHaveValue('2028-04-14');
  await end.fill('2029-04-14');
  await start.fill('2027-05-01');
  await expect(end).toHaveValue('2029-04-14');
  await expect(page.getByLabel(ar.contractTrackingStart)).toHaveCount(0);
  await start.fill('2026-01-01');
  await expect(page.getByLabel(ar.contractTrackingStart)).toBeVisible();

  // A mistake in a folded field unfolds it.
  await expect(page.getByLabel(ar.contractDueDay)).toHaveCount(0);
  await page.getByLabel(`${ar.contractRent} (ج.م.)`, { exact: true }).fill('5000');
  await page.getByRole('button', { name: ar.contractToReview }).click();
  await expect(page.getByLabel(ar.contractDueDay)).toHaveAttribute('aria-invalid', 'true');
});

test('a new account is led from its first unit to its first contract', async ({ page }) => {
  let units = 0;
  const draft = { id: CONTRACT, status: 'draft', state: 'draft', unit: null, renter: null };
  let drafts: unknown[] = [];
  let active: unknown[] = [];
  await mockApi(page, {
    'GET me': reader,
    'GET dashboard': () => ({
      status: 200,
      body: {
        data: {
          today: '2026-12-26', currency: 'EGP', attention: [], overdue: [], expiring: [], maintenance: [], months: [],
          kpis: {
            units_total: units, units_rented: 0, units_vacant: units, collected_this_month: egp(0), expected_this_month: egp(0),
            overdue: egp(0), held_deposits: egp(0), pending_approvals: 0,
          },
        },
      },
    }),
    'GET renters': () => list([]),
    'GET contracts': (request) => list(new URL(request.url()).searchParams.get('status') === 'active' ? active : drafts),
  });
  await page.goto('/app/');
  const steps = page.getByTestId('first-steps');
  await expect(steps.getByRole('listitem')).toHaveCount(3);
  await expect(steps.getByRole('link')).toHaveAttribute('href', '/app/units/new');
  units = 1;
  await page.reload();
  await expect(steps.getByRole('link')).toHaveAttribute('href', '/app/renters/new');
  drafts = [draft];
  await page.reload();
  await expect(steps.getByText(ar.firstDraftHint)).toBeVisible();
  // A contract that starts later rents nothing yet, but the first steps are behind.
  active = [{ ...draft, status: 'active', state: 'upcoming' }];
  await page.reload();
  await expect(page.getByTestId('kpi-units')).toBeVisible();
  await expect(steps).toHaveCount(0);
});

test('an accountant is not asked to do what they cannot open', async ({ page }) => {
  const accountant = membership('accountant');
  await mockApi(page, {
    'GET me': () => ({ status: 200, body: { data: me([accountant], accountant) } }),
    'GET dashboard': () => ({
      status: 200,
      body: {
        data: {
          today: '2026-12-26', currency: 'EGP', overdue: [], expiring: [], maintenance: [], months: [],
          attention: [{ kind: 'expiring', count: 2 }, { kind: 'maintenance', count: 3 }],
          kpis: {
            units_total: 3, units_rented: 2, units_vacant: 1, collected_this_month: egp(0), expected_this_month: egp(0),
            overdue: egp(0), held_deposits: egp(0), pending_approvals: 0,
          },
        },
      },
    }),
  });
  await page.goto('/app/');
  await expect(page.getByTestId('attention').getByRole('listitem')).toHaveCount(1);
  await expect(page.getByRole('link', { name: ar.recordPayment })).toHaveCount(0);
  await expect(page.getByRole('heading', { name: ar.openMaintenance })).toHaveCount(0);
});
