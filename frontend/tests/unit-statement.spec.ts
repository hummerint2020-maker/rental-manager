import { expect, test } from '@playwright/test';
import ar from '../src/locales/ar.json' with { type: 'json' };
import { me, membership, mockApi } from './support/api-mock';

const manager = membership('manager');
const egp = (amount: number) => ({ amount, currency: 'EGP' });
const UNIT = '01UN1TAAAAAAAAAAAAAAAAAAAA';
const unit = {
  id: UNIT, name: 'شقة 12', type: 'apartment', status: 'rented', availability_flag: 'available', address: null,
  notes: null, archived_at: null, created_at: '2026-01-01T10:00:00+00:00', updated_at: '2026-01-01T10:00:00+00:00',
};

function managerMe(reports: boolean) {
  const body = me([manager], manager);
  const permissions = body.current!.permissions;
  const granted = reports ? [...permissions, 'reports.view'] : permissions;
  return { data: { ...body, current: { ...body.current, permissions: granted } } };
}

const statement = (year: number) => ({
  unit: { id: UNIT, name: 'شقة 12' },
  year,
  as_of: '2026-12-17',
  currency: 'EGP',
  rows: Array.from({ length: 12 }, (_, index) => ({
    month: `${year}-${String(index + 1).padStart(2, '0')}`,
    expected: egp(500000), collected: egp(500000), expenses: egp(index === 2 ? 700000 : 0),
    net: egp(index === 2 ? -200000 : 500000), days: 30, occupied_days: 30,
  })),
  total: {
    expected: egp(6000000), collected: egp(6000000), expenses: egp(700000), net: egp(5300000), days: 360,
    occupied_days: 324, occupancy_percent: 90,
  },
});

const base = {
  [`GET units/${UNIT}`]: () => ({ status: 200, body: { data: unit } }),
  'GET contracts': () => ({ status: 200, body: { data: [], meta: { page: 1, per_page: 1, total: 0 } } }),
  'GET activity': () => ({ status: 200, body: { data: [], meta: { page: 1, per_page: 10, total: 0 } } }),
};

test('staff read a unit year by month and pick another year', async ({ page }) => {
  await mockApi(page, {
    'GET me': () => ({ status: 200, body: managerMe(true) }),
    ...base,
    [`GET units/${UNIT}/statement`]: (request) => ({
      status: 200,
      body: { data: statement(Number(new URL(request.url()).searchParams.get('year'))) },
    }),
  });
  await page.goto(`/app/units/${UNIT}`);
  const card = page.getByTestId('unit-statement');
  await expect(card.getByRole('heading', { name: ar.unitStatement })).toBeVisible();
  await expect(page.getByTestId('unit-occupancy')).toContainText('90%');
  await expect(card.getByRole('row')).toHaveCount(14);

  const year = String(new Date().getFullYear() - 1);
  await page.getByLabel(ar.statementYear).selectOption(year);
  const pdf = page.waitForRequest((request) => request.url().includes(`units/${UNIT}/statement/pdf`));
  await card.getByRole('button', { name: ar.downloadPdf }).click();
  expect(new URL((await pdf).url()).searchParams.get('year')).toBe(year);
});

test('without reports access the unit page has no statement', async ({ page }) => {
  const requests = await mockApi(page, { 'GET me': () => ({ status: 200, body: managerMe(false) }), ...base });
  await page.goto(`/app/units/${UNIT}`);
  await expect(page.getByRole('heading', { name: 'شقة 12' })).toBeVisible();
  await expect(page.getByTestId('unit-statement')).toHaveCount(0);
  expect(requests.some((r) => r.key.endsWith('/statement'))).toBe(false);
});
