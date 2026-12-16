import { expect, test } from '@playwright/test';
import ar from '../src/locales/ar.json' with { type: 'json' };
import { error, me, membership, mockApi } from './support/api-mock';

const manager = membership('manager');
const renter = membership('renter');
const UNIT = '01UN1TAAAAAAAAAAAAAAAAAAAA';
const REQUEST = '01MA1NTENANCEAAAAAAAAAAAAA';
const PHOTO = '01PH0T0AAAAAAAAAAAAAAAAAAA';
const EXPENSE = '01EXPENSEAAAAAAAAAAAAAAAAA';
const egp = (amount: number) => ({ amount, currency: 'EGP' });
const page0 = (data: unknown[]) => ({ data, meta: { page: 1, per_page: 25, total: data.length } });

type Update = {
  id: string;
  author_type: 'renter' | 'staff';
  mine: boolean;
  from: string | null;
  to: string | null;
  note: string | null;
  documents: { id: string; type: string }[];
  created_at: string;
};
const created: Update = {
  id: '01UPDATE0AAAAAAAAAAAAAAAAA',
  author_type: 'renter',
  mine: true,
  from: null,
  to: 'open',
  note: null,
  documents: [],
  created_at: '2026-12-16T10:00:00Z',
};
const request = (over: Record<string, unknown> = {}) => ({
  id: REQUEST,
  unit: { id: UNIT, name: 'Flat 12' },
  title: 'Kitchen tap is leaking',
  status: 'open',
  assignee: null as string | null,
  reporter_type: 'renter',
  created_at: '2026-12-16T10:00:00Z',
  updated_at: '2026-12-16T10:00:00Z',
  resolved_at: null as string | null,
  closed_at: null as string | null,
  cancelled_at: null as string | null,
  description: null as string | null,
  documents: [{ id: PHOTO, type: 'maintenance_photo' }],
  updates: [created] as Update[],
  ...over,
});

test('a renter reports a problem on their unit with a photo from the bottom bar', async ({ page }) => {
  let reported = false;
  const requests = await mockApi(page, {
    'GET me': () => ({ status: 200, body: { data: me([renter], renter, 'en') } }),
    'GET renters': () => ({ status: 200, body: page0([]) }),
    'GET charges': () => ({ status: 200, body: page0([]) }),
    'GET submissions': () => ({ status: 200, body: page0([]) }),
    'GET receipts': () => ({ status: 200, body: page0([]) }),
    'GET contracts': () => ({ status: 200, body: page0([]) }),
    'GET maintenance': () => ({ status: 200, body: page0(reported ? [request()] : []) }),
    'GET maintenance-options': () => ({
      status: 200,
      body: { data: { statuses: [], responsibilities: [], units: [{ id: UNIT, name: 'Flat 12' }] } },
    }),
    'POST documents/maintenance-photos': () => ({ status: 201, body: { data: { id: PHOTO, type: 'maintenance_photo' } } }),
    'POST maintenance': () => {
      reported = true;
      return { status: 201, body: { data: request() } };
    },
    [`GET maintenance/${REQUEST}`]: () => ({ status: 200, body: { data: request() } }),
    [`GET documents/${PHOTO}/download`]: () => ({ status: 404, body: error('not_found', 'x') }),
  });

  await page.setViewportSize({ width: 375, height: 800 });
  await page.goto('/app/maintenance');
  await expect(page.getByRole('navigation', { name: 'Main menu' }).getByRole('link', { name: 'Maintenance' })).toHaveAttribute(
    'aria-current',
    'page',
  );
  await expect(page.getByText('No maintenance requests.')).toBeVisible();
  await page.getByRole('link', { name: 'Report a problem' }).click();
  await expect(page).toHaveURL(/\/app\/maintenance\/new$/);
  await expect(page.getByText('Flat 12')).toBeVisible();
  await page.getByLabel('What is wrong').fill('Kitchen tap is leaking');
  await page.getByLabel('Choose photos').setInputFiles({ name: 'tap.png', mimeType: 'image/png', buffer: Buffer.from('png') });
  await expect(page.getByText('tap.png')).toBeVisible();
  await page.getByRole('button', { name: 'Send request' }).click();

  await expect(page).toHaveURL(new RegExp(`/app/maintenance/${REQUEST}$`));
  await expect(page.getByRole('heading', { name: 'Kitchen tap is leaking' })).toBeVisible();
  await expect(page.getByText('Request created')).toBeVisible();
  await expect(page.getByRole('button', { name: 'Assign' })).toHaveCount(0);
  const sent = requests.filter((entry) => entry.key === 'POST maintenance');
  expect(sent).toHaveLength(1);
  expect(sent[0].headers['idempotency-key']).toBeTruthy();
  expect(sent[0].body).toEqual({ unit_id: UNIT, title: 'Kitchen tap is leaking', description: null, photo_ids: [PHOTO] });
});

test('staff assign, start and resolve a request, and a cost becomes an expense', async ({ page }) => {
  let current = request();
  const step = (status: string, extra: Record<string, unknown> = {}) => {
    current = {
      ...current,
      status,
      ...extra,
      updates: [...current.updates, { ...created, id: `01UPDATE${status}`, author_type: 'staff', from: current.status, to: status }],
    };
    return { status: 200, body: { data: current } };
  };
  const requests = await mockApi(page, {
    'GET me': () => ({ status: 200, body: { data: me([manager], manager) } }),
    [`GET maintenance/${REQUEST}`]: () => ({ status: 200, body: { data: current } }),
    [`GET documents/${PHOTO}/download`]: () => ({ status: 404, body: error('not_found', 'x') }),
    [`POST maintenance/${REQUEST}/assign`]: () => step('assigned', { assignee: 'محمد السباك' }),
    [`POST maintenance/${REQUEST}/start`]: () => step('in_progress'),
    [`POST maintenance/${REQUEST}/resolve`]: () =>
      step('resolved', { expense: { id: EXPENSE, amount: egp(45000), responsibility: 'renter' } }),
  });

  await page.goto(`/app/maintenance/${REQUEST}`);
  await page.getByRole('button', { name: ar.assignRequest }).click();
  await page.getByRole('dialog').getByLabel(ar.assignee).fill('محمد السباك');
  await page.getByRole('dialog').getByRole('button', { name: ar.save }).click();
  await expect(page.getByRole('dialog')).toHaveCount(0);
  await expect(page.getByText('محمد السباك')).toBeVisible();

  await page.getByRole('button', { name: ar.startWork }).click();
  await page.getByRole('button', { name: ar.markResolved }).click();
  const dialog = page.getByRole('dialog');
  await expect(dialog.getByLabel(ar.supplier)).toHaveCount(0);
  await dialog.getByLabel(ar.repairCost).fill('450');
  await dialog.getByLabel(ar.whoPays).selectOption('renter');
  await expect(dialog.getByLabel(ar.supplier)).toHaveValue('محمد السباك');
  await dialog.getByRole('button', { name: ar.save }).click();
  await expect(page.getByRole('heading', { name: ar.maintenanceExpense })).toBeVisible();
  await expect(page.getByRole('link', { name: ar.viewExpense })).toHaveAttribute('href', new RegExp(`/expenses/${EXPENSE}$`));
  await expect(page.getByRole('button', { name: ar.closeRequest })).toBeVisible();

  expect(requests.find((entry) => entry.key === `POST maintenance/${REQUEST}/assign`)?.body).toEqual({
    assignee: 'محمد السباك',
    note: null,
  });
  const resolve = requests.find((entry) => entry.key === `POST maintenance/${REQUEST}/resolve`);
  expect(resolve?.body).toMatchObject({ cost: egp(45000), responsibility: 'renter', supplier: 'محمد السباك', note: null });
  expect(resolve?.headers['idempotency-key']).toBeTruthy();
});

test('cancelling a request asks for a reason', async ({ page }) => {
  let current = request();
  const requests = await mockApi(page, {
    'GET me': () => ({ status: 200, body: { data: me([manager], manager) } }),
    [`GET maintenance/${REQUEST}`]: () => ({ status: 200, body: { data: current } }),
    [`GET documents/${PHOTO}/download`]: () => ({ status: 404, body: error('not_found', 'x') }),
    [`POST maintenance/${REQUEST}/cancel`]: () => {
      current = { ...current, status: 'cancelled', cancelled_at: '2026-12-16T11:00:00Z' };
      return { status: 200, body: { data: current } };
    },
  });

  await page.goto(`/app/maintenance/${REQUEST}`);
  await page.getByRole('button', { name: ar.cancelRequest }).click();
  const dialog = page.getByRole('dialog');
  await dialog.getByRole('button', { name: ar.cancelRequest }).click();
  await expect(dialog.getByText(ar.fieldRequired)).toBeVisible();
  expect(requests.filter((entry) => entry.key === `POST maintenance/${REQUEST}/cancel`)).toHaveLength(0);
  await dialog.getByLabel(ar.cancelReason).fill('اتصلحت لوحدها');
  await dialog.getByRole('button', { name: ar.cancelRequest }).click();
  await expect(page.getByText(ar.maintenanceCancelled)).toBeVisible();
  await expect(page.getByRole('button', { name: ar.cancelRequest })).toHaveCount(0);
  await expect(page.getByLabel(ar.noteLabel)).toHaveCount(0);
});
