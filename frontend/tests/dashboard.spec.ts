import { expect, test } from '@playwright/test';
import ar from '../src/locales/ar.json' with { type: 'json' };
import { me, membership, mockApi } from './support/api-mock';

const manager = membership('manager');
const egp = (amount: number) => ({ amount, currency: 'EGP' });

function managerMe(reports = true) {
  const body = me([manager], manager);
  const permissions = body.current!.permissions;
  const granted = reports ? [...permissions, 'reports.view'] : permissions;
  return { data: { ...body, current: { ...body.current, permissions: granted } } };
}

const dashboard = {
  today: '2026-12-17',
  currency: 'EGP',
  kpis: {
    units_total: 3, units_rented: 2, units_vacant: 1, collected_this_month: egp(500000),
    expected_this_month: egp(1000000), overdue: egp(750000), held_deposits: egp(2000000), pending_approvals: 1,
  },
  attention: [
    { kind: 'approvals', count: 1 },
    { kind: 'overdue', count: 2, amount: egp(750000) },
    { kind: 'expiring', count: 1 },
  ],
  overdue: [
    {
      charge: { id: '01CHARGEAAAAAAAAAAAAAAAAAA', type: 'rent', description: null, due_date: '2026-11-01' },
      remaining: egp(500000), days_overdue: 46, renter: { id: '01RENTERAAAAAAAAAAAAAAAAAA', name: 'سارة' },
      unit: { id: '01UNITAAAAAAAAAAAAAAAAAAAA', name: 'شقة 1' },
    },
  ],
  expiring: [
    {
      contract: { id: '01C0NTRACTAAAAAAAAAAAAAAAA', end_date: '2027-01-26' }, days_left: 40,
      renter: { id: '01RENTERAAAAAAAAAAAAAAAAAA', name: 'سارة' },
      unit: { id: '01UNITAAAAAAAAAAAAAAAAAAAA', name: 'شقة 1' },
    },
  ],
  maintenance: [
    {
      id: '01MA1NTAAAAAAAAAAAAAAAAAAA', title: 'تسريب مياه', status: 'open',
      created_at: '2026-12-10T08:00:00Z',
      unit: { id: '01UNITAAAAAAAAAAAAAAAAAAAA', name: 'شقة 1' },
    },
  ],
  months: ['2026-07', '2026-08', '2026-09', '2026-10', '2026-11', '2026-12'].map((month, index) => ({
    month, expected: egp(1000000), collected: egp(index === 5 ? 500000 : 1000000),
  })),
};

test('a manager sees the figures, what needs attention and where to go next', async ({ page }) => {
  await mockApi(page, {
    'GET me': () => ({ status: 200, body: managerMe() }),
    'GET dashboard': () => ({ status: 200, body: { data: dashboard } }),
  });
  await page.goto('/app/');
  await expect(page.getByRole('heading', { name: ar.dashboard })).toBeVisible();
  await expect(page.getByTestId('kpi-units')).toContainText('2 / 3');
  await expect(page.getByTestId('kpi-units')).toContainText(ar.kpiVacant.replace('{count}', '1'));
  const attention = page.getByTestId('attention');
  await expect(attention.getByRole('link', { name: ar.attentionApprovals.replace('{count}', '1') })).toHaveAttribute(
    'href',
    '/app/approvals',
  );
  await expect(attention).toContainText(ar.attentionExpiring.replace('{count}', '1'));
  await expect(page.getByTestId('dashboard-overdue')).toContainText('سارة');
  await expect(page.getByTestId('dashboard-expiring').getByRole('link')).toHaveAttribute(
    'href',
    '/app/contracts/01C0NTRACTAAAAAAAAAAAAAAAA',
  );
  await expect(page.getByTestId('dashboard-maintenance')).toContainText('تسريب مياه');
  await expect(page.getByTestId('months-chart')).toBeVisible();
  await expect(page.getByText(ar.dashboardEmpty)).toHaveCount(0);
});

test('without reports access the dashboard stays a welcome card and asks for nothing', async ({ page }) => {
  const requests = await mockApi(page, { 'GET me': () => ({ status: 200, body: managerMe(false) }) });
  await page.goto('/app/');
  await expect(page.getByText(ar.dashboardEmpty)).toBeVisible();
  expect(requests.some((r) => r.key === 'GET dashboard')).toBe(false);
});
