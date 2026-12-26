import { expect, test } from '@playwright/test';
import ar from '../src/locales/ar.json' with { type: 'json' };
import { error, me, membership, mockApi } from './support/api-mock';

const manager = membership('manager');
const unit = (over: Record<string, unknown> = {}) => ({
  id: '01UN1TAAAAAAAAAAAAAAAAAAAA',
  name: 'شقة 12',
  type: 'apartment',
  status: 'available',
  availability_flag: 'available',
  address: 'المعادي',
  notes: null,
  archived_at: null,
  created_at: '2026-12-14T10:00:00+00:00',
  updated_at: '2026-12-14T10:00:00+00:00',
  ...over,
});

test('staff filter the units list and page through it', async ({ page }) => {
  const queries: Record<string, string>[] = [];
  await mockApi(page, {
    'GET me': () => ({ status: 200, body: { data: me([manager], manager) } }),
    'GET units': (request) => {
      const query = new URL(request.url()).searchParams;
      queries.push(Object.fromEntries(query));
      const rows = query.get('type') === 'shop' ? [unit({ id: '01SH0PAAAAAAAAAAAAAAAAAAAA', name: 'محل 1', type: 'shop' })] : [unit()];
      return { status: 200, body: { data: rows, meta: { page: Number(query.get('page')), per_page: 25, total: 30 } } };
    },
  });
  await page.goto('/app/');
  await page.getByRole('navigation', { name: ar.mainNav }).getByRole('link', { name: ar.units }).click();
  await expect(page.getByRole('heading', { name: ar.units })).toBeVisible();
  await expect(page.getByRole('link', { name: /شقة 12/ })).toContainText(ar.unitStatusAvailable);

  await page.getByLabel(ar.unitType).selectOption('shop');
  await expect(page.getByRole('link', { name: /محل 1/ })).toBeVisible();
  await page.getByLabel(ar.searchUnits).fill('محل');
  await page.getByRole('button', { name: ar.search }).click();
  await page.getByRole('navigation', { name: ar.pagination }).getByRole('button', { name: ar.next }).click();
  await expect(page.getByText('2 / 2')).toBeVisible();
  expect(queries[0]).toEqual({ page: '1', per_page: '25' });
  // A page-1 refetch can land after the page-2 request, so check that the request was made, not its order.
  // The page number shows as soon as it is asked for, a moment before the request itself, so wait for the request.
  await expect.poll(() => queries).toContainEqual({ type: 'shop', q: 'محل', page: '2', per_page: '25' });
  await expect(page).toHaveURL(/\/app\/units\?type=shop&q=%D9%85%D8%AD%D9%84&page=2$/);
});

test('staff add a unit, edit it and archive it', async ({ page }) => {
  let current = unit();
  const requests = await mockApi(page, {
    'GET me': () => ({ status: 200, body: { data: me([manager], manager) } }),
    'GET units': () => ({ status: 200, body: { data: [], meta: { page: 1, per_page: 25, total: 0 } } }),
    'POST units': (request) => {
      current = unit({ ...request.postDataJSON() });
      return { status: 201, body: { data: current } };
    },
    [`GET units/${current.id}`]: () => ({ status: 200, body: { data: current } }),
    [`PATCH units/${current.id}`]: (request) => {
      const body = request.postDataJSON();
      if (body.name === '') return { status: 400, body: error('validation_failed', 'x', 'r', { fields: { name: 'required' } }) };
      current = unit({ ...current, ...body, status: body.availability_flag ?? current.status });
      return { status: 200, body: { data: current } };
    },
    [`POST units/${current.id}/archive`]: () => {
      current = unit({ ...current, archived_at: '2026-12-14T11:00:00+00:00' });
      return { status: 200, body: { data: current } };
    },
  });
  await page.goto('/app/units');
  await expect(page.getByText(ar.noUnits)).toBeVisible();
  await page.getByRole('link', { name: ar.addUnit }).click();
  await page.getByRole('button', { name: ar.addUnit }).click();
  await expect(page.getByLabel(ar.unitName)).toHaveAttribute('aria-invalid', 'true');
  await page.getByLabel(ar.unitName).fill('شقة 12');
  await page.getByLabel(ar.unitAddress).fill('المعادي');
  await page.getByRole('button', { name: ar.addUnit }).click();
  await expect(page.getByRole('heading', { name: 'شقة 12' })).toBeVisible();
  expect(requests.find((r) => r.key === 'POST units')?.body).toEqual({
    name: 'شقة 12', type: 'apartment', availability_flag: 'available', address: 'المعادي', notes: null,
  });

  await page.getByRole('button', { name: ar.edit }).click();
  await page.getByLabel(ar.unitAvailability).selectOption('maintenance');
  await page.getByRole('button', { name: ar.save }).click();
  await expect(page.getByText(ar.unitStatusMaintenance).first()).toBeVisible();
  expect(requests.find((r) => r.key.startsWith('PATCH units'))?.body).toEqual({ availability_flag: 'maintenance' });

  await page.getByRole('button', { name: ar.archive }).click();
  await page.getByRole('alertdialog', { name: ar.archiveUnitTitle }).getByRole('button', { name: ar.archive }).click();
  await expect(page.getByRole('button', { name: ar.restore })).toBeVisible();
  await expect(page.getByText(ar.archived)).toBeVisible();
});

test('a unit from another account or a deleted one shows not found', async ({ page }) => {
  await mockApi(page, {
    'GET me': () => ({ status: 200, body: { data: me([manager], manager) } }),
    'GET units/01UNKN0WNAAAAAAAAAAAAAAAAA': () => ({ status: 404, body: error('not_found', 'Not found') }),
  });
  await page.goto('/app/units/01UNKN0WNAAAAAAAAAAAAAAAAA');
  await expect(page.getByRole('heading', { name: ar.notFound })).toBeVisible();
  await expect(page.getByRole('listitem')).toHaveCount(0);
});

test('staff read what happened on a unit, newest first, and open older entries', async ({ page }) => {
  const entries = [
    {
      id: '01EVAAAAAAAAAAAAAAAAAAAAA3', type: 'expense_recorded', occurred_at: '2026-12-16T09:00:00Z',
      data: { expense_id: '01EXAAAAAAAAAAAAAAAAAAAAAA', category: 'electricity', amount: 35000, currency: 'EGP' },
    },
    {
      id: '01EVAAAAAAAAAAAAAAAAAAAAA2', type: 'payment_recorded', occurred_at: '2026-12-15T09:00:00Z',
      data: { transaction_id: '01PYAAAAAAAAAAAAAAAAAAAAAA', amount: 200000, currency: 'EGP' },
    },
    {
      id: '01EVAAAAAAAAAAAAAAAAAAAAA1', type: 'contract_activated', occurred_at: '2026-12-01T09:00:00Z',
      data: {
        contract_id: '01C0AAAAAAAAAAAAAAAAAAAAAA', start_date: '2026-12-01', end_date: '2027-11-30',
        amount: 500000, currency: 'EGP',
      },
    },
  ];
  const queries: Record<string, string>[] = [];
  await mockApi(page, {
    'GET me': () => ({ status: 200, body: { data: me([manager], manager) } }),
    [`GET units/${unit().id}`]: () => ({ status: 200, body: { data: unit() } }),
    'GET contracts': () => ({ status: 200, body: { data: [], meta: { page: 1, per_page: 1, total: 0 } } }),
    'GET activity': (request) => {
      const query = Object.fromEntries(new URL(request.url()).searchParams);
      queries.push(query);
      const rows = entries.slice(0, Number(query.per_page) === 10 ? 2 : 3);
      return { status: 200, body: { data: rows, meta: { page: 1, per_page: Number(query.per_page), total: 3 } } };
    },
  });
  await page.goto(`/app/units/${unit().id}`);
  await expect(page.getByRole('heading', { name: ar.unitTimeline })).toBeVisible();
  const expense = page.getByRole('link', { name: new RegExp(ar.activityExpenseRecorded) });
  await expect(expense).toHaveAttribute('href', '/app/expenses/01EXAAAAAAAAAAAAAAAAAAAAAA');
  await expect(expense).toContainText(ar.expenseElectricity);
  await expect(page.getByRole('link', { name: new RegExp(ar.activityPaymentRecorded) })).toHaveAttribute(
    'href',
    '/app/payments/01PYAAAAAAAAAAAAAAAAAAAAAA',
  );
  expect(queries[0]).toEqual({ scope: 'unit', id: unit().id, per_page: '10' });

  await page.getByRole('button', { name: ar.activityLoadMore }).click();
  await expect(page.getByRole('link', { name: new RegExp(ar.activityContractActivated) })).toHaveAttribute(
    'href',
    '/app/contracts/01C0AAAAAAAAAAAAAAAAAAAAAA',
  );
  await expect(page.getByRole('button', { name: ar.activityLoadMore })).toHaveCount(0);
});
