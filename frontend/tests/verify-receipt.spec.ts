import { expect, test } from '@playwright/test';
import ar from '../src/locales/ar.json' with { type: 'json' };
import { error, mockApi } from './support/api-mock';

const TOKEN = 'AbCdEfGhIjKlMnOpQrStUv';

const RECEIPT = {
  number: 'RCPT-2026-000001',
  status: 'issued',
  issuer: 'عقارات النيل',
  locale: 'ar',
  renter: 'منى ع. ح.',
  issued_on: '2026-12-01',
  received_on: '2026-12-01',
  amount: { amount: 1250000, currency: 'EGP' },
  voided_at: null,
  replaced_by: null,
};

test('anyone with the link sees that a receipt is genuine, without signing in', async ({ page }) => {
  const requests = await mockApi(page, {
    'GET public/receipts/verify': () => ({ status: 200, body: { data: RECEIPT, meta: {} } }),
  });
  await page.goto(`/app/verify/${TOKEN}`);
  await expect(page.getByRole('heading', { level: 1, name: ar.verifyTitle })).toBeVisible();
  await expect(page.getByRole('status')).toHaveText(ar.verifyValid);
  await expect(page.getByText('RCPT-2026-000001')).toBeVisible();
  await expect(page.getByText('منى ع. ح.')).toBeVisible();
  await expect(page.getByText('عقارات النيل')).toBeVisible();
  expect(requests.map((request) => request.key)).toEqual(['GET public/receipts/verify']);
  expect(page.url()).not.toContain('login');
});

test('a voided receipt says so and names the receipt issued in its place', async ({ page }) => {
  await mockApi(page, {
    'GET public/receipts/verify': () => ({
      status: 200,
      body: { data: { ...RECEIPT, status: 'voided', voided_at: '2026-12-02T10:00:00Z', replaced_by: 'RCPT-2026-000002' }, meta: {} },
    }),
  });
  await page.goto(`/app/verify/${TOKEN}`);
  await expect(page.getByRole('status')).toContainText(ar.verifyVoided);
  await expect(page.getByRole('status')).toContainText('RCPT-2026-000002');
});

test('an unknown link and too many checks get plain messages', async ({ page }) => {
  await mockApi(page, {
    'GET public/receipts/verify': () => ({ status: 404, body: error('not_found', 'Receipt not found.') }),
  });
  await page.goto(`/app/verify/${TOKEN}`);
  await expect(page.getByRole('alert')).toHaveText(ar.verifyNotFound);

  await page.unrouteAll();
  await mockApi(page, {
    'GET public/receipts/verify': () => ({ status: 429, body: error('rate_limited', 'Too many requests.') }),
  });
  await page.reload();
  await expect(page.getByRole('alert')).toHaveText(ar.verifyLimited);
});
