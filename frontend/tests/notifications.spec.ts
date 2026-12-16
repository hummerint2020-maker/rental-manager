import { expect, test } from '@playwright/test';
import { me, membership, mockApi } from './support/api-mock';

const manager = membership('manager');
const renter = membership('renter');
const REQUEST = '01MA1NTENANCEAAAAAAAAAAAAA';
const SUBMISSION = '01SUBM1SS10NAAAAAAAAAAAAAA';
const page0 = (data: unknown[]) => ({ data, meta: { page: 1, per_page: 25, total: data.length } });

const maintenance = {
  id: '01N0T1F1CAT10NAAAAAAAAAAAA',
  type: 'maintenance_created',
  entity: { type: 'maintenance_request', id: REQUEST },
  data: { title: 'Kitchen tap is leaking' },
  read_at: null as string | null,
  created_at: '2026-12-16T10:00:00Z',
};
const report = {
  id: '01N0T1F1CAT10NBBBBBBBBBBBB',
  type: 'submission_created',
  entity: { type: 'payment_submission', id: SUBMISSION },
  data: { amount: 500000, currency: 'EGP' },
  read_at: '2026-12-16T09:00:00Z',
  created_at: '2026-12-16T08:00:00Z',
};
const digest = {
  id: '01N0T1F1CAT10NCCCCCCCCCCCC',
  type: 'rent_overdue_digest',
  entity: { type: 'overdue_digest', id: '2026-12-16' },
  data: { count: 3 },
  read_at: '2026-12-16T07:00:00Z',
  created_at: '2026-12-16T07:00:00Z',
};

test('staff see the unread count on the bell, open a notification and mark everything read', async ({ page }) => {
  let unread = 1;
  const requests = await mockApi(page, {
    'GET me': () => ({ status: 200, body: { data: me([manager], manager, 'en') } }),
    'GET notifications/unread-count': () => ({ status: 200, body: { data: { count: unread } } }),
    'GET notifications': () => ({ status: 200, body: page0([maintenance, report, digest]) }),
    'GET notifications/preferences': () => ({ status: 200, body: { data: { email: { overdue_digest: true } } } }),
    [`POST notifications/${maintenance.id}/read`]: () => {
      unread = 0;
      return { status: 200, body: { data: { ...maintenance, read_at: '2026-12-16T11:00:00Z' } } };
    },
    'POST notifications/read-all': () => ({ status: 200, body: { data: { marked: 0 } } }),
  });

  await page.goto('/app/notifications');
  await expect(page.getByRole('heading', { name: 'Notifications' })).toBeVisible();
  await expect(page.getByRole('link', { name: 'Notifications (1)' })).toBeVisible();
  await expect(page.getByText('New payment report')).toBeVisible();
  await expect(page.getByText('Rent payments became overdue today')).toBeVisible();
  await expect(page.getByText('3 overdue')).toBeVisible();
  await expect(page.getByLabel('Overdue rent summary')).toBeChecked();

  await page.getByRole('button', { name: 'Mark all as read' }).click();
  await expect.poll(() => requests.filter((entry) => entry.key === 'POST notifications/read-all').length).toBe(1);

  await page.getByRole('button', { name: /New maintenance request/ }).click();
  await expect(page).toHaveURL(new RegExp(`/app/maintenance/${REQUEST}$`));
  expect(requests.filter((entry) => entry.key === `POST notifications/${maintenance.id}/read`)).toHaveLength(1);
});

test('a renter turns off payment report emails', async ({ page }) => {
  const requests = await mockApi(page, {
    'GET me': () => ({ status: 200, body: { data: me([renter], renter, 'en') } }),
    'GET notifications': () => ({ status: 200, body: page0([]) }),
    'GET notifications/preferences': () => ({ status: 200, body: { data: { email: { payment_updates: true } } } }),
    'PUT notifications/preferences': () => ({ status: 200, body: { data: { email: { payment_updates: false } } } }),
  });

  await page.setViewportSize({ width: 375, height: 800 });
  await page.goto('/app/notifications');
  await expect(page.getByText('No notifications yet.')).toBeVisible();
  const box = page.getByLabel(/What happens to my payment reports/);
  await expect(box).toBeChecked();
  await box.click();
  await expect(box).not.toBeChecked();
  const sent = requests.filter((entry) => entry.key === 'PUT notifications/preferences');
  expect(sent).toHaveLength(1);
  expect(sent[0].body).toEqual({ email: { payment_updates: false } });
});
