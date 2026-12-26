import { expect, test } from '@playwright/test';
import ar from '../src/locales/ar.json' with { type: 'json' };
import { error, me, membership, mockApi } from './support/api-mock';

const unauthenticated = { status: 401, body: error('authentication_required', 'Sign in to continue.') };

test('a forgotten password is replaced with an emailed code and opens the app', async ({ page }) => {
  let signedIn = false;
  let tries = 0;
  const owner = membership('owner');
  const requests = await mockApi(page, {
    'GET me': () => (signedIn ? { status: 200, body: { data: me([owner], owner) } } : unauthenticated),
    'POST auth/code': () => ({ status: 202, body: { data: { sent: true } } }),
    'POST auth/password': () => {
      tries += 1;
      if (tries === 1) return { status: 401, body: error('invalid_code', 'الرمز غير صحيح أو انتهت صلاحيته.') };
      signedIn = true;
      return { status: 200, body: { data: { nonce: 'reset-nonce' } } };
    },
  });
  await page.goto('/app/login');
  await page.getByLabel(ar.identifier).fill('owner@example.test');
  await page.getByRole('link', { name: ar.forgotLink }).click();
  await expect(page.getByRole('heading', { name: ar.forgotTitle })).toBeVisible();
  // What was typed on the sign-in page comes along.
  const email = page.getByLabel(ar.email);
  await expect(email).toHaveValue('owner@example.test');
  await page.getByRole('button', { name: ar.forgotSend }).click();
  await expect(page.getByRole('status')).toHaveText(ar.forgotSentHint);
  expect(requests.find((r) => r.key === 'POST auth/code')?.body).toEqual({
    identifier: 'owner@example.test', locale: 'ar', for_password: true,
  });

  await expect(email).toHaveAttribute('readonly', '');
  await page.getByLabel(ar.forgotCode).fill('12a3456');
  const password = page.getByLabel(ar.newPassword);
  await expect(password).toHaveAttribute('autocomplete', 'new-password');
  await password.fill('short');
  await page.getByRole('button', { name: ar.forgotSave }).click();
  await expect(page.getByText(ar.forgotShort)).toBeVisible();
  expect(tries).toBe(0);

  await password.fill('a new password');
  await expect(page.getByText(ar.forgotShort)).toHaveCount(0);
  await page.getByRole('button', { name: ar.forgotSave }).click();
  await expect(page.getByRole('alert')).toHaveText('الرمز غير صحيح أو انتهت صلاحيته.');
  await page.getByRole('button', { name: ar.forgotSave }).click();
  await expect(page.getByRole('heading', { name: ar.dashboard })).toBeVisible();
  expect(requests.filter((r) => r.key === 'POST auth/password').at(-1)?.body).toEqual({
    identifier: 'owner@example.test', code: '123456', password: 'a new password', locale: 'ar',
  });
  expect(requests.filter((r) => r.key === 'GET me').at(-1)?.headers['x-wp-nonce']).toBe('reset-nonce');
});

test('the email can be corrected, and a mobile login hears where to go', async ({ page }) => {
  let mobile = true;
  await mockApi(page, {
    'GET me': () => unauthenticated,
    'POST auth/code': () =>
      mobile
        ? { status: 422, body: error('sms_unavailable', 'إرسال الرموز برسالة نصية غير متاح بعد.') }
        : { status: 202, body: { data: { sent: true } } },
  });
  await page.goto('/app/forgot');
  await page.getByLabel(ar.email).fill('01001234567');
  await page.getByRole('button', { name: ar.forgotSend }).click();
  await expect(page.getByRole('alert')).toContainText(ar.forgotMobile);

  mobile = false;
  await page.getByLabel(ar.email).fill('wrong@example.test');
  await page.getByRole('button', { name: ar.forgotSend }).click();
  await expect(page.getByRole('status')).toBeVisible();
  await expect(page.getByRole('alert')).toHaveCount(0);
  await page.getByRole('button', { name: ar.forgotOther }).click();
  await expect(page.getByLabel(ar.email)).toBeEditable();
  await expect(page.getByLabel(ar.forgotCode)).toHaveCount(0);
  await page.getByRole('link', { name: ar.backToSignIn }).click();
  await expect(page.getByRole('heading', { name: ar.signInTitle })).toBeVisible();
});
