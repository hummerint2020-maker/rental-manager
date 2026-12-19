import { expect, test } from '@playwright/test';
import ar from '../src/locales/ar.json' with { type: 'json' };
import { error, me, membership, mockApi } from './support/api-mock';

const unauthenticated = { status: 401, body: error('authentication_required', 'Sign in to continue.') };

test('a member signs in with an emailed code', async ({ page }) => {
  let signedIn = false;
  let tries = 0;
  const owner = membership('owner');
  const requests = await mockApi(page, {
    'GET me': () => (signedIn ? { status: 200, body: { data: me([owner], owner) } } : unauthenticated),
    'POST auth/code': () => ({ status: 202, body: { data: { sent: true } } }),
    'POST auth/code/verify': () => {
      tries += 1;
      if (tries === 1) return { status: 401, body: error('invalid_code', 'الرمز غير صحيح أو انتهت صلاحيته.') };
      signedIn = true;
      return { status: 200, body: { data: { nonce: 'code-nonce' } } };
    },
  });

  await page.goto('/app/login');
  await page.getByRole('button', { name: ar.useCodeInstead }).click();
  await expect(page.getByLabel(ar.password)).toHaveCount(0);
  await expect(page.getByText(ar.codeHint)).toBeVisible();
  await page.getByLabel(ar.identifier).fill('owner@example.test');
  await page.getByRole('button', { name: ar.sendCode }).click();
  await expect(page.getByRole('status')).toHaveText(ar.codeSentHint);
  expect(requests.find((r) => r.key === 'POST auth/code')?.body).toEqual({ identifier: 'owner@example.test', locale: 'ar' });

  const code = page.getByLabel(ar.signInCode);
  await expect(code).toHaveAttribute('autocomplete', 'one-time-code');
  await code.fill('12a3456');
  await expect(code).toHaveValue('123456');
  await page.getByRole('button', { name: ar.signIn, exact: true }).click();
  await expect(page.getByRole('alert')).toHaveText('الرمز غير صحيح أو انتهت صلاحيته.');

  await page.getByRole('button', { name: ar.signIn, exact: true }).click();
  await expect(page.getByRole('heading', { name: ar.dashboard })).toBeVisible();
  expect(requests.filter((r) => r.key === 'POST auth/code/verify').at(-1)?.body).toEqual({
    identifier: 'owner@example.test', code: '123456', remember: false,
  });
  expect(requests.filter((r) => r.key === 'GET me').at(-1)?.headers['x-wp-nonce']).toBe('code-nonce');
});

test('a mobile login hears that text codes are not available yet', async ({ page }) => {
  await mockApi(page, {
    'GET me': () => unauthenticated,
    'POST auth/code': () => ({ status: 422, body: error('sms_unavailable', 'إرسال الرموز برسالة نصية غير متاح بعد.') }),
  });
  await page.goto('/app/login');
  await page.getByRole('button', { name: ar.useCodeInstead }).click();
  await page.getByLabel(ar.identifier).fill('01001234567');
  await page.getByRole('button', { name: ar.sendCode }).click();
  await expect(page.getByRole('alert')).toHaveText('إرسال الرموز برسالة نصية غير متاح بعد.');
  await page.getByRole('button', { name: ar.usePasswordInstead }).click();
  await expect(page.getByLabel(ar.password)).toBeVisible();
  await expect(page.getByRole('alert')).toHaveCount(0);
});

test('a locked password sign-in points to the emailed code', async ({ page }) => {
  await mockApi(page, {
    'GET me': () => unauthenticated,
    'POST auth/login': () => ({
      status: 429,
      body: error('rate_limited', 'محاولات كثيرة. حاول لاحقًا.'),
    }),
  });
  await page.goto('/app/login');
  await page.getByLabel(ar.identifier).fill('owner@example.test');
  await page.getByLabel(ar.password).fill('a long password');
  await page.getByRole('button', { name: ar.signIn, exact: true }).click();
  await expect(page.getByRole('alert')).toContainText(ar.lockedUseCode);
  await page.getByRole('button', { name: ar.useCodeInstead }).click();
  await expect(page.getByText(ar.codeHint)).toBeVisible();
});
