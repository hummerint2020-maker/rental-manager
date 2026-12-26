import { expect, test } from '@playwright/test';
import ar from '../src/locales/ar.json' with { type: 'json' };
import en from '../src/locales/en.json' with { type: 'json' };
import { error, me, membership, mockApi, SETTINGS } from './support/api-mock';

const owner = membership('owner');

test('owner changes account settings and the account language follows', async ({ page }) => {
  let saved = SETTINGS;
  const requests = await mockApi(page, {
    'GET me': () => ({ status: 200, body: { data: me([owner], owner, saved.locale) } }),
    'GET settings': () => ({ status: 200, body: { data: saved } }),
    'GET members': () => ({ status: 200, body: { data: [] } }),
    'GET invitations': () => ({ status: 200, body: { data: [] } }),
    'PUT settings': (request) => {
      const body = request.postDataJSON();
      saved = { ...body, currency: String(body.currency).toUpperCase() };
      return { status: 200, body: { data: saved } };
    },
  });
  await page.goto('/app/settings');
  await expect(page.getByRole('heading', { name: ar.accountSettingsTitle })).toBeVisible();
  await expect(page.getByLabel(ar.timezone)).toHaveValue('Africa/Cairo');
  await expect(page.getByLabel(ar.roundingUnit)).toHaveValue('100');
  // Names people know, not codes.
  await expect(page.getByLabel(ar.timezone).locator('option:checked')).toHaveText(ar.zoneCairo);
  await expect(page.getByLabel(ar.currency).locator('option:checked')).toHaveText('جنيه مصري (ج.م.)');

  await page.getByLabel(ar.documentName).fill('أبراج النيل');
  await page.getByLabel(ar.timezone).selectOption('Asia/Riyadh');
  await page.getByLabel(ar.currency).selectOption('SAR');
  await page.getByLabel(ar.receiptPrefix).fill('inv/');
  await expect(page.getByLabel(ar.receiptPrefix)).toHaveValue('INV/');
  await page.getByLabel(ar.roundingUnit).selectOption('50');
  await page.getByLabel(ar.roundingMode).selectOption('half_even');
  await page.getByLabel(ar.graceDays).fill('5');
  await page.getByLabel(ar.accountLanguage).selectOption('en');
  await page.getByRole('button', { name: ar.save }).click();

  await expect(page.getByRole('heading', { name: en.accountSettingsTitle })).toBeVisible();
  await expect(page.getByText(en.settingsSaved)).toBeVisible();
  await expect(page.locator('html')).toHaveAttribute('dir', 'ltr');
  expect(requests.find((r) => r.key === 'PUT settings')?.body).toEqual({
    timezone: 'Asia/Riyadh',
    currency: 'SAR',
    locale: 'en',
    receipt_prefix: 'INV/',
    display_name: 'أبراج النيل',
    rounding_mode: 'half_even',
    rounding_unit: 50,
    default_grace_days: 5,
  });
});

test('a rejected value is marked on its field and nothing else changes', async ({ page }) => {
  await mockApi(page, {
    'GET me': () => ({ status: 200, body: { data: me([owner], owner) } }),
    'GET settings': () => ({ status: 200, body: { data: SETTINGS } }),
    'GET members': () => ({ status: 200, body: { data: [] } }),
    'GET invitations': () => ({ status: 200, body: { data: [] } }),
    'PUT settings': () => ({
      status: 400,
      body: error('validation_failed', 'تحقق من البيانات.', 'req-9', { fields: { receipt_prefix: 'invalid' } }),
    }),
  });
  await page.goto('/app/settings');
  await page.getByLabel(ar.receiptPrefix).fill('');
  await page.getByRole('button', { name: ar.save }).click();
  const prefix = page.getByLabel(ar.receiptPrefix);
  await expect(prefix).toHaveAttribute('aria-invalid', 'true');
  await expect(prefix).toHaveAccessibleDescription(ar.fieldInvalid);
  await expect(page.getByRole('listitem')).toHaveCount(0);
  await expect(page.getByText(ar.settingsSaved)).toHaveCount(0);
});

test('the owner chooses, sees and removes the logo printed on receipts', async ({ page }) => {
  const LOGO = '01JZZZZZZZZZZZZZZZZZZZLOGO';
  const PNG = Buffer.from(
    'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==',
    'base64',
  );
  let current: string | null = null;
  let refuse = true;
  const requests = await mockApi(page, {
    'GET me': () => ({ status: 200, body: { data: me([owner], owner) } }),
    'GET settings': () => ({ status: 200, body: { data: SETTINGS } }),
    'GET members': () => ({ status: 200, body: { data: [] } }),
    'GET invitations': () => ({ status: 200, body: { data: [] } }),
    'GET settings/logo': () => ({ status: 200, body: { data: { id: current } } }),
    'POST documents': () =>
      refuse
        ? { status: 422, body: error('document_type_mismatch', 'نوع الملف غير مسموح.') }
        : { status: 201, body: { data: { id: LOGO, type: 'account_logo' } } },
    'PUT settings/logo': (request) => {
      current = request.postDataJSON().document_id;
      return { status: 200, body: { data: { id: current } } };
    },
    'DELETE settings/logo': () => {
      current = null;
      return { status: 200, body: { data: { id: null } } };
    },
  });
  await page.route(`**/rental-manager/v1/documents/${LOGO}/download`, (route) =>
    route.fulfill({ status: 200, contentType: 'image/png', body: PNG }),
  );
  await page.goto('/app/settings');
  await expect(page.getByRole('heading', { name: ar.logoTitle, exact: true })).toBeVisible();
  await expect(page.getByRole('button', { name: ar.logoRemove })).toHaveCount(0);

  const file = { name: 'logo.png', mimeType: 'image/png', buffer: PNG };
  await page.getByLabel(ar.logoChoose, { exact: true }).last().setInputFiles(file);
  await expect(page.getByRole('alert')).toHaveText('نوع الملف غير مسموح.');
  expect(requests.some((request) => request.key === 'PUT settings/logo')).toBe(false);

  refuse = false;
  await page.getByLabel(ar.logoChoose, { exact: true }).last().setInputFiles(file);
  await expect(page.getByText(ar.logoSaved)).toBeVisible();
  await expect(page.getByRole('alert')).toHaveCount(0);
  await expect(page.getByAltText(ar.logoCurrent)).toBeVisible();
  expect(String(requests.filter((request) => request.key === 'POST documents').at(-1)?.body)).toContain('account_logo');

  await page.getByRole('button', { name: ar.logoRemove }).click();
  await page.getByRole('alertdialog').getByRole('button', { name: ar.logoRemove }).click();
  await expect(page.getByAltText(ar.logoCurrent)).toHaveCount(0);
  await expect(page.getByRole('button', { name: ar.logoChoose })).toBeVisible();
  await expect(page.getByText(ar.logoSaved)).toHaveCount(0);
});
