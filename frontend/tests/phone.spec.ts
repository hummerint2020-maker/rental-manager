import { expect, test, type Page } from '@playwright/test';
import ar from '../src/locales/ar.json' with { type: 'json' };
import { me, membership, mockApi } from './support/api-mock';

test.use({ viewport: { width: 390, height: 844 }, hasTouch: true });

const owner = membership('owner');
const UNIT = '01UN1TAAAAAAAAAAAAAAAAAAAA';
const RENTER = '01RENTERAAAAAAAAAAAAAAAAAA';
const CONTRACT = '01C0NTRACTAAAAAAAAAAAAAAAA';
const LONG = 'الشركة المصرية العالمية للاستيراد والتصدير والتوكيلات التجارية';
const egp = (amount: number) => ({ amount, currency: 'EGP' });
const list = <T>(data: T[]) => ({ status: 200, body: { data, meta: { page: 1, per_page: 25, total: data.length } } });

function ownerMe(access: unknown = undefined) {
  const body = me([owner], owner);
  return { data: { ...body, current: { ...body.current, access, permissions: [...body.current!.permissions, 'reports.view'] } } };
}

const unit = {
  id: UNIT, name: 'شقة 12', type: 'apartment', status: 'rented', availability_flag: 'available', address: 'المعادي',
  notes: null, archived_at: null, created_at: '2026-12-14T10:00:00+00:00', updated_at: '2026-12-14T10:00:00+00:00',
};
const contract = {
  id: CONTRACT, status: 'active', state: 'active', unit: { id: UNIT, name: 'شقة 12' }, renter: { id: RENTER, name: LONG },
  start_date: '2026-01-01', end_date: '2026-12-31', tracking_start_date: null, termination_date: null, rent: egp(725050),
  frequency: 1, due_day: null, grace_days: 0, late_fee_type: 'none', late_fee_value: 0, increase_type: 'none',
  increase_value: 0, deposit: egp(1450100), deposit_carried_over: false, terms: null, renews_contract_id: null,
  renewed: false, activated_at: '2026-01-01T10:00:00Z', closed_at: null, opening_balance: null, amendments: [],
  charges: ['2026-10-01', '2026-11-01'].map((due_date, index) => ({
    id: `01CHARGE${index}AAAAAAAAAAAAAAAAA`, type: 'rent', description: null, period_start: due_date, period_end: due_date,
    due_date, amount: egp(725050), paid: egp(0), remaining: egp(725050), status: 'open',
  })),
};
const late = (due_date: string, days_overdue: number) => ({
  charge: { id: `01CHARGE${due_date}`, type: 'rent', description: null, due_date, amount: egp(725050) },
  bucket: '61_90', remaining: egp(725050), days_overdue, renter: { id: RENTER, name: LONG }, unit: { id: UNIT, name: 'شقة 12' },
});
const zero = egp(0);
const api = {
  'GET me': () => ({ status: 200, body: ownerMe() }),
  'GET units': () => list([unit]),
  'GET contracts': () => list([contract]),
  [`GET contracts/${CONTRACT}`]: () => ({ status: 200, body: { data: contract } }),
  'GET renters': () => list([{ id: RENTER, party_type: 'company', full_name: LONG, mobile: '+201112345678', email: null }]),
  'GET reports/overdue': () => ({
    status: 200,
    body: {
      data: {
        as_of: '2026-12-26', currency: 'EGP', filters: { renter_id: null, unit_id: null }, rows: [late('2026-10-01', 86), late('2026-11-01', 55)],
        buckets: { '1_30': zero, '31_60': egp(725050), '61_90': egp(725050), '91_plus': zero }, total: egp(1450100),
      },
    },
  }),
};

async function fits(page: Page) {
  const extra = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
  expect(extra, `${page.url()} scrolls sideways`).toBeLessThanOrEqual(0);
}

test('every page is one tap from the bar, and the plus adds what staff add most', async ({ page }) => {
  await mockApi(page, api);
  await page.goto('/app/units');
  const bar = page.getByRole('navigation', { name: ar.mainNav });
  await expect(bar.getByRole('link', { name: ar.renters })).toBeVisible();

  await bar.getByRole('button', { name: ar.more }).click();
  const pages = page.getByRole('dialog', { name: ar.allPages });
  for (const key of ['contracts', 'maintenance', 'approvals', 'receipts', 'expenses', 'deposits', 'reports', 'settings'] as const) {
    await expect(pages.getByRole('link', { name: ar[key], exact: true })).toBeVisible();
  }
  await pages.getByRole('link', { name: ar.contracts, exact: true }).click();
  await expect(page).toHaveURL(/\/app\/contracts$/);
  await expect(pages).toHaveCount(0);

  await bar.getByRole('button', { name: ar.quickAdd }).click();
  await page.getByRole('dialog', { name: ar.quickAdd }).getByRole('link', { name: ar.addUnit }).click();
  await expect(page).toHaveURL(/\/app\/units\/new$/);
});

test('an accountant gets the pages they may read and no plus', async ({ page }) => {
  const accountant = membership('accountant');
  await mockApi(page, { ...api, 'GET me': () => ({ status: 200, body: { data: me([accountant], accountant) } }) });
  await page.goto('/app/units');
  const bar = page.getByRole('navigation', { name: ar.mainNav });
  await expect(bar.getByRole('link', { name: ar.units })).toBeVisible();
  await expect(bar.getByRole('button', { name: ar.quickAdd })).toHaveCount(0);
  await bar.getByRole('button', { name: ar.more }).click();
  const pages = page.getByRole('dialog', { name: ar.allPages });
  await expect(pages.getByRole('link', { name: ar.reports })).toBeVisible();
  await expect(pages.getByRole('link', { name: ar.settings })).toHaveCount(0);
});

test('lists and tables with long names fit the screen and keep every figure', async ({ page }) => {
  await mockApi(page, api);
  await page.goto('/app/units');
  const row = page.getByRole('link', { name: /شقة 12/ });
  await expect(row).toContainText(LONG);
  await expect(row).toContainText('7,250.50');
  await fits(page);

  await page.goto('/app/renters');
  // Both late months together, not only the latest one.
  await expect(page.getByRole('main').getByRole('link', { name: new RegExp(LONG) })).toContainText('14,501');
  await fits(page);

  await page.goto(`/app/contracts/${CONTRACT}`);
  await expect(page.getByRole('row', { name: /1 أكتوبر 2026/ })).toContainText('7,250.50');
  await fits(page);

  await page.goto('/app/reports?report=overdue');
  await expect(page.getByTestId('overdue-report')).toContainText('86');
  await fits(page);
});

test('a renter reaches the statement and documents from the bar', async ({ page }) => {
  const renter = membership('renter');
  await mockApi(page, { 'GET me': () => ({ status: 200, body: { data: me([renter], renter) } }) });
  await page.goto('/app/');
  const bar = page.getByRole('navigation', { name: ar.mainNav });
  await expect(bar.getByRole('link')).toHaveCount(4);
  await bar.getByRole('button', { name: ar.more }).click();
  const pages = page.getByRole('dialog', { name: ar.allPages });
  await expect(pages.getByRole('link', { name: ar.documents })).toBeVisible();
  await pages.getByRole('link', { name: ar.statement }).click();
  await expect(page).toHaveURL(/\/app\/statement$/);
  await expect(pages).toHaveCount(0);
});

test("the owner's trial notice stays out of the renter's pages", async ({ page }) => {
  const renter = membership('renter');
  const access = { mode: 'full', banner: { kind: 'trial', ends_at: '2026-12-30 21:00:00', message: '' } };
  const body = me([renter], renter);
  await mockApi(page, { 'GET me': () => ({ status: 200, body: { data: { ...body, current: { ...body.current, access } } } }) });
  await page.goto('/app/');
  await expect(page.getByRole('heading', { name: 'أحمد' })).toBeVisible();
  await expect(page.getByTestId('access-banner')).toHaveCount(0);
});
