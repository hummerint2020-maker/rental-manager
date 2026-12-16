import { expect, test } from '@playwright/test';
import ar from '../src/locales/ar.json' with { type: 'json' };
import { me, membership, mockApi } from './support/api-mock';

function withAccess(role: 'owner' | 'renter', access: unknown) {
  const current = membership(role);
  const body = me([current], current);
  return { data: { ...body, current: { ...body.current, access } } };
}

test('a read-only account shows the banner with the admin message', async ({ page }) => {
  await mockApi(page, {
    'GET me': () => ({
      status: 200,
      body: withAccess('owner', {
        mode: 'read_only',
        banner: { kind: 'read_only', ends_at: null, message: 'كلمنا على 0100' },
      }),
    }),
  });
  await page.goto('/app/');
  const banner = page.getByTestId('access-banner');
  await expect(banner).toContainText(ar.accessReadOnly);
  await expect(banner).toContainText('كلمنا على 0100');
  await expect(page.getByRole('heading', { name: ar.dashboard })).toBeVisible();
});

test('a trial shows when it ends', async ({ page }) => {
  await mockApi(page, {
    'GET me': () => ({
      status: 200,
      body: withAccess('owner', { mode: 'full', banner: { kind: 'trial', ends_at: '2026-12-30 21:00:00', message: '' } }),
    }),
  });
  await page.goto('/app/');
  await expect(page.getByTestId('access-banner')).toContainText(ar.accessTrial.split('{date}')[0].trim());
});

test('owners of a blocked account see only the suspension notice', async ({ page }) => {
  await mockApi(page, {
    'GET me': () => ({
      status: 200,
      body: withAccess('owner', {
        mode: 'blocked',
        banner: { kind: 'blocked', ends_at: null, message: 'راجع الدعم' },
      }),
    }),
  });
  await page.goto('/app/units');
  await expect(page.getByRole('heading', { name: ar.accessBlockedTitle })).toBeVisible();
  await expect(page.getByText('راجع الدعم')).toBeVisible();
  await expect(page.getByTestId('access-banner')).toHaveCount(0);
});
