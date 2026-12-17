import { expect, test } from '@playwright/test';
import ar from '../src/locales/ar.json' with { type: 'json' };
import { error, me, membership, mockApi } from './support/api-mock';

const manager = membership('manager');
const egp = (amount: number) => ({ amount, currency: 'EGP' });
const page1 = <T>(data: T[]) => ({ status: 200, body: { data, meta: { page: 1, per_page: 100, total: data.length } } });
const SARA = '01RENTERAAAAAAAAAAAAAAAAAA';
const OMAR = '01RENTERBBBBBBBBBBBBBBBBBB';
const UNIT = '01UNITAAAAAAAAAAAAAAAAAAAA';

function managerMe(reports = true) {
  const body = me([manager], manager);
  const permissions = body.current!.permissions;
  const granted = reports ? [...permissions, 'reports.view'] : permissions;
  return { data: { ...body, current: { ...body.current, permissions: granted } } };
}

const pickers = {
  'GET renters': () =>
    page1([
      { id: SARA, full_name: 'سارة' },
      { id: OMAR, full_name: 'عمر' },
    ]),
  'GET units': () => page1([{ id: UNIT, name: 'شقة 1' }]),
};

const overdue = (renter: string | null) => ({
  as_of: '2026-12-17',
  currency: 'EGP',
  filters: { renter_id: renter, unit_id: null },
  rows: [
    {
      charge: { id: '01CHARGEAAAAAAAAAAAAAAAAAA', type: 'rent', description: null, due_date: '2026-11-01',
        amount: egp(500000) },
      renter: { id: SARA, name: 'سارة' },
      unit: { id: UNIT, name: 'شقة 1' },
      days_overdue: 46,
      bucket: '31_60',
      remaining: egp(500000),
    },
  ],
  buckets: { '1_30': egp(0), '31_60': egp(500000), '61_90': egp(0), '91_plus': egp(0) },
  total: egp(500000),
});

test('a manager reads overdue charges by age, filters them and downloads the same view', async ({ page }) => {
  const requests = await mockApi(page, {
    'GET me': () => ({ status: 200, body: managerMe() }),
    ...pickers,
    'GET reports/overdue': (request) => ({
      status: 200,
      body: { data: overdue(new URL(request.url()).searchParams.get('renter_id')) },
    }),
    'GET reports/overdue/csv': () => ({ status: 200, body: 'csv' }),
  });
  await page.goto('/app/');
  await page.getByRole('navigation', { name: ar.mainNav }).first().getByRole('link', { name: ar.reports }).click();
  await expect(page.getByRole('heading', { name: ar.reports })).toBeVisible();
  await expect(page.getByRole('tab', { name: ar.reportOverdue })).toHaveAttribute('aria-selected', 'true');
  await expect(page.getByTestId('overdue-buckets')).toContainText(ar.bucket31to60);
  await expect(page.getByTestId('overdue-report')).toContainText('سارة');

  await page.getByLabel(ar.reportRenter).selectOption(SARA);
  await expect(page).toHaveURL(new RegExp(`renter_id=${SARA}`));
  const csv = page.waitForRequest((request) => request.url().includes('reports/overdue/csv'));
  await page.getByRole('button', { name: ar.downloadCsv }).click();
  expect(new URL((await csv).url()).searchParams.get('renter_id')).toBe(SARA);
  expect(requests.some((r) => r.key === 'GET reports/overdue')).toBe(true);
});

test('income compares collected with due by month and explains a range that is too long', async ({ page }) => {
  await mockApi(page, {
    'GET me': () => ({ status: 200, body: managerMe() }),
    ...pickers,
    'GET reports/income': (request) => {
      if (new URL(request.url()).searchParams.get('from') === '2020-01') {
        return { status: 400, body: error('validation_failed', 'x', 'r', { fields: { to: 'too_large' } }) };
      }
      return {
        status: 200,
        body: {
          data: {
            currency: 'EGP',
            filters: { from: '2026-11', to: '2026-12' },
            rows: [
              { month: '2026-11', expected: egp(500000), collected: egp(500000), difference: egp(0) },
              { month: '2026-12', expected: egp(500000), collected: egp(200000), difference: egp(-300000) },
            ],
            total: { expected: egp(1000000), collected: egp(700000), difference: egp(-300000) },
          },
        },
      };
    },
  });
  await page.goto('/app/reports?report=income');
  await expect(page.getByTestId('income-report').getByRole('row')).toHaveCount(4);
  await expect(page.getByText(ar.incomeNote)).toBeVisible();
  await page.getByLabel(ar.statementFrom).fill('2020-01');
  await expect(page.getByText(ar.fieldOutOfRange)).toBeVisible();
});

test('the receipt register counts voided receipts apart and deposits show what is held', async ({ page }) => {
  await mockApi(page, {
    'GET me': () => ({ status: 200, body: managerMe() }),
    ...pickers,
    'GET reports/receipts': () => ({
      status: 200,
      body: {
        data: {
          currency: 'EGP',
          filters: { from: '2026-12-01', to: '2026-12-17' },
          rows: [
            { id: '01RECEIPTAAAAAAAAAAAAAAAAA', number: 'RCPT-2026-000001', status: 'issued', received_on: '2026-12-02',
              amount: egp(300000), voided_at: null, void_reason: null, renter: { id: SARA, name: 'سارة' } },
            { id: '01RECEIPTBBBBBBBBBBBBBBBBB', number: 'RCPT-2026-000002', status: 'voided', received_on: '2026-12-03',
              amount: egp(200000), voided_at: '2026-12-04T10:00:00Z', void_reason: 'خطأ في المبلغ',
              renter: { id: OMAR, name: 'عمر' } },
          ],
          issued: { count: 1, amount: egp(300000) },
          voided: { count: 1, amount: egp(200000) },
        },
      },
    }),
    'GET reports/deposits': () => ({
      status: 200,
      body: {
        data: {
          as_of: '2026-12-17',
          currency: 'EGP',
          rows: [
            {
              contract: { id: '01C0NTRACTAAAAAAAAAAAAAAAA', status: 'active', start_date: '2026-01-01',
                end_date: '2026-12-31' },
              renter: { id: SARA, name: 'سارة' },
              unit: { id: UNIT, name: 'شقة 1' },
              held: egp(1000000),
              settlement: { id: '01SETTLEMENTAAAAAAAAAAAAAA', status: 'draft' },
            },
          ],
          total: egp(1000000),
        },
      },
    }),
  });
  await page.goto('/app/reports?report=receipts');
  await expect(page.getByTestId('receipts-report')).toContainText('خطأ في المبلغ');
  const voided = ar.voidedSummary.replace(' بقيمة {amount}', '').replace('{count}', '1');
  await expect(page.getByTestId('receipts-summary')).toContainText(voided);

  await page.getByRole('tab', { name: ar.reportDeposits }).click();
  await expect(page.getByTestId('deposits-report').getByRole('link', { name: ar.settlementDraft })).toHaveAttribute(
    'href',
    '/app/deposit-settlements/01SETTLEMENTAAAAAAAAAAAAAA',
  );
  await expect(page.getByText(ar.depositsNote)).toBeVisible();

  await page.getByRole('tab', { name: ar.reportStatement }).click();
  await expect(page.getByText(ar.chooseRenterHint)).toBeVisible();
});

test('without reports access there is no reports link or page', async ({ page }) => {
  const requests = await mockApi(page, { 'GET me': () => ({ status: 200, body: managerMe(false) }) });
  await page.goto('/app/reports');
  await expect(page.getByRole('heading', { name: ar.reports })).toHaveCount(0);
  await expect(page.getByRole('link', { name: ar.reports })).toHaveCount(0);
  expect(requests.some((r) => r.key.startsWith('GET reports'))).toBe(false);
});
