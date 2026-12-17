import { expect, test } from '@playwright/test';
import ar from '../src/locales/ar.json' with { type: 'json' };
import { error, mockApi } from './support/api-mock';

test('the privacy policy draft opens from sign-in without an account', async ({ page }) => {
  await mockApi(page, {
    'GET me': () => ({ status: 401, body: error('authentication_required', 'Sign in to continue.') }),
  });
  await page.goto('/app/login');
  await page.getByRole('link', { name: ar.privacyLink }).click();
  await expect(page).toHaveURL(/\/app\/privacy$/);
  await expect(page.getByRole('heading', { level: 1, name: ar.privacyTitle })).toBeVisible();
  await expect(page.getByRole('note')).toContainText('[AHMED: legal review under Egyptian Law 151/2020]');
  await expect(page.getByRole('heading', { level: 2, name: ar.privacyRightsTitle })).toBeVisible();
  await page.getByRole('link', { name: ar.backToSignIn }).click();
  await expect(page).toHaveURL(/\/app\/login$/);
});
