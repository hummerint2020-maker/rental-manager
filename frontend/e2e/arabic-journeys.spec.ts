import { expect, test, type Browser, type Page } from '@playwright/test';
import { readFile } from 'node:fs/promises';
import ar from '../src/locales/ar.json' with { type: 'json' };

/*
 * PLAN T11.6: the main journeys, in Arabic, against a real WordPress site with the packaged plugin (no mocked API).
 * CI prepares the site with bin/e2e-wordpress.php; the journeys share its one account, so they run in order.
 */
test.describe.configure({ mode: 'serial' });

const OWNER = { identifier: 'owner@e2e.test', password: process.env.RM_E2E_OWNER_PASSWORD ?? '' };
const RENTER = { name: 'منى حسن', mobile: '01001234567', password: 'Renter-E2E-Pass-2026' };
// A 10×10 PNG: the server re-encodes uploaded images, so the proof must be a real one.
const PROOF = Buffer.from(
  'iVBORw0KGgoAAAANSUhEUgAAAAoAAAAKCAIAAAACUFjqAAAACXBIWXMAAA7EAAAOxAGVKw4bAAAAFElEQVQYlWMUqchjwA2Y8MiNYGkAOc8BDlvWc'
    + 'PsAAAAASUVORK5CYII=',
  'base64',
);

const state: { renterUrl?: string; contractUrl?: string } = {};

/** Today in the account's time zone (Africa/Cairo), as the date inputs take it. */
function today(): string {
  return new Intl.DateTimeFormat('en-CA', { timeZone: 'Africa/Cairo' }).format(new Date());
}

function shiftMonths(date: string, months: number, lastDay = false): string {
  const [year, month] = date.split('-').map(Number);
  const target = new Date(Date.UTC(year, month - 1 + months + (lastDay ? 1 : 0), lastDay ? 0 : 1));
  return target.toISOString().slice(0, 10);
}

async function signIn(page: Page, identifier: string, password: string) {
  await page.goto('/app/');
  await expect(page).toHaveURL(/\/app\/login$/);
  await page.getByLabel(ar.identifier).fill(identifier);
  await page.getByLabel(ar.password).fill(password);
  await page.getByRole('button', { name: ar.signIn, exact: true }).click();
  await expect(page).toHaveURL(/\/app\/$/);
}

async function renterPage(browser: Browser) {
  const context = await browser.newContext();
  return context.newPage();
}

test('the owner signs in and sees the Arabic dashboard', async ({ page }) => {
  expect(OWNER.password, 'RM_E2E_OWNER_PASSWORD must be set').not.toBe('');
  await signIn(page, OWNER.identifier, OWNER.password);
  await expect(page.getByRole('heading', { name: ar.dashboard })).toBeVisible();
  await expect(page.locator('html')).toHaveAttribute('lang', 'ar');
  await expect(page.locator('html')).toHaveAttribute('dir', 'rtl');
});

test('unit, renter and contract, then a manual payment with its receipt PDF', async ({ page }) => {
  await signIn(page, OWNER.identifier, OWNER.password);

  await page.goto('/app/units');
  await page.getByRole('link', { name: ar.addUnit }).click();
  await page.getByLabel(ar.unitName).fill('شقة 12');
  await page.getByLabel(ar.unitAddress).fill('المعادي، القاهرة');
  await page.getByRole('button', { name: ar.addUnit }).click();
  await expect(page).toHaveURL(/\/app\/units\/[0-9A-Z]{26}$/);
  const unitUrl = page.url();

  await page.goto('/app/renters');
  await page.getByRole('link', { name: ar.addRenter }).click();
  await page.getByLabel(ar.renterName).fill(RENTER.name);
  await page.locator('#renter-mobile').fill(RENTER.mobile);
  await page.getByRole('button', { name: ar.addRenter }).click();
  await expect(page).toHaveURL(/\/app\/renters\/[0-9A-Z]{26}$/);
  state.renterUrl = page.url();

  await page.goto(unitUrl);
  await page.getByRole('link', { name: ar.newContract }).click();
  await expect(page.getByRole('heading', { name: ar.newContract })).toBeVisible();
  await page.getByRole('button', { name: ar.next }).click();
  const renterSelect = page.getByLabel(ar.contractRenter);
  const renterOption = await renterSelect.locator('option', { hasText: RENTER.name }).getAttribute('value');
  await renterSelect.selectOption(renterOption ?? '');
  await page.getByRole('button', { name: ar.next }).click();
  const start = shiftMonths(today(), 0);
  await page.getByLabel(ar.contractStart).fill(start);
  await page.getByLabel(ar.contractEnd).fill(shiftMonths(start, 11, true));
  await page.getByLabel(`${ar.contractRent} (EGP)`, { exact: true }).fill('5000');
  await page.getByLabel(`${ar.contractDeposit} (EGP)`, { exact: true }).fill('10000');
  await page.getByRole('button', { name: ar.previewSchedule }).click();
  await expect(page.getByRole('table', { name: ar.schedulePreview })).toBeVisible();
  await page.getByRole('button', { name: ar.next }).click();
  await expect(page.getByRole('heading', { name: ar.contractStepOpening, exact: true })).toBeVisible();
  await page.getByRole('button', { name: ar.next }).click();
  await page.getByRole('button', { name: ar.next }).click();
  await expect(page.getByRole('heading', { name: ar.contractStepReview })).toBeVisible();
  await page.getByRole('button', { name: ar.saveAndActivate }).click();
  await expect(page).toHaveURL(/\/app\/contracts\/[0-9A-Z]{26}$/);
  state.contractUrl = page.url();

  await page.goto(state.renterUrl);
  await page.getByRole('link', { name: ar.recordPayment }).click();
  await page.getByLabel(ar.amount).fill('10000');
  await page.getByLabel(ar.receivedOn).fill(today());
  await page.getByLabel(ar.paymentMethod).selectOption('cash');
  await page.getByRole('button', { name: ar.savePayment }).click();
  await expect(page).toHaveURL(/\/app\/payments\/[0-9A-Z]{26}$/);

  await page.locator('a[href*="/receipts/"]').first().click();
  await expect(page).toHaveURL(/\/app\/receipts\/[0-9A-Z]{26}$/);
  await expect(page.getByText('هذا الإيصال ليس فاتورة ضريبية.', { exact: false })).toBeVisible();
  const download = page.waitForEvent('download');
  await page.getByRole('button', { name: ar.downloadPdf }).click();
  const file = await download;
  expect(file.suggestedFilename()).toMatch(/\.pdf$/);
  const bytes = await readFile((await file.path()) ?? '');
  expect(bytes.subarray(0, 5).toString()).toBe('%PDF-');
});

test('the renter reports a payment from their phone and the owner approves it with a receipt', async ({ page, browser }) => {
  await signIn(page, OWNER.identifier, OWNER.password);
  await page.goto(state.renterUrl ?? '/app/renters');
  await page.getByRole('button', { name: ar.createInvite }).click();
  const invite = await page.getByLabel(ar.inviteLink).inputValue();
  expect(invite).toMatch(/\/app\/invite#/);

  const renter = await renterPage(browser);
  await renter.goto(invite);
  await renter.getByLabel(ar.displayName).fill(RENTER.name);
  await renter.getByLabel(ar.newPassword).fill(RENTER.password);
  await renter.getByRole('button', { name: ar.join }).click();
  await expect(renter.getByText(ar.joined)).toBeVisible();
  await renter.context().clearCookies();

  await signIn(renter, RENTER.mobile, RENTER.password);
  await renter.getByRole('link', { name: ar.iPaid }).first().click();
  await renter.getByRole('checkbox').first().check();
  await expect(renter.getByLabel(ar.amountPaid)).not.toHaveValue('');
  await renter.getByLabel(ar.paidOn).fill(today());
  await renter.getByLabel(ar.chooseFile).setInputFiles({ name: 'transfer.png', mimeType: 'image/png', buffer: PROOF });
  await renter.getByRole('button', { name: ar.sendForApproval }).click();
  await expect(renter).toHaveURL(/\/app\/payments\/[0-9A-Z]{26}$/);
  await renter.context().close();

  await page.goto('/app/approvals');
  await page.getByRole('link', { name: new RegExp(RENTER.name) }).first().click();
  await expect(page).toHaveURL(/\/app\/approvals\/[0-9A-Z]{26}$/);
  await page.getByRole('button', { name: ar.approvePayment }).click();
  await expect(page.locator('a[href*="/receipts/"]').first()).toBeVisible();
  await expect(page.getByRole('button', { name: ar.approvePayment })).toHaveCount(0);
});

test('the owner settles the deposit', async ({ page }) => {
  await signIn(page, OWNER.identifier, OWNER.password);
  await page.goto(state.contractUrl ?? '/app/contracts');
  await page.getByRole('button', { name: ar.startSettlement }).click();
  await expect(page).toHaveURL(/\/app\/deposit-settlements\/[0-9A-Z]{26}$/);
  await page.getByLabel(ar.settledOn).fill(today());
  await page.getByLabel(ar.refundMethod).selectOption('cash');
  await page.getByRole('button', { name: ar.save }).click();
  await page.getByRole('button', { name: ar.finalizeSettlement }).click();
  await page.getByRole('alertdialog').getByRole('button', { name: ar.finalizeSettlement }).click();
  await expect(page.getByRole('button', { name: ar.save })).toHaveCount(0);
  await expect(page.getByRole('button', { name: ar.reverseSettlement })).toBeVisible();
});

test('the owner reverses a payment with a reason and their password', async ({ page }) => {
  await signIn(page, OWNER.identifier, OWNER.password);
  await page.goto(state.renterUrl ?? '/app/renters');
  await page.getByRole('link', { name: ar.recordPayment }).click();
  await page.getByLabel(ar.amount).fill('500');
  await page.getByLabel(ar.receivedOn).fill(today());
  await page.getByLabel(ar.paymentMethod).selectOption('cash');
  await page.getByRole('button', { name: ar.savePayment }).click();
  await expect(page).toHaveURL(/\/app\/payments\/[0-9A-Z]{26}$/);

  await page.getByRole('button', { name: ar.reversePayment }).click();
  const dialog = page.getByRole('dialog', { name: ar.reversePayment });
  await dialog.getByLabel(ar.voidReason).fill('مبلغ مسجل بالخطأ');
  await dialog.getByLabel(ar.confirmPassword).fill(OWNER.password);
  await dialog.getByRole('button', { name: ar.reversePayment }).click();
  await expect(dialog).toBeHidden();
  await expect(page.getByText(ar.paymentReversed, { exact: true })).toBeVisible();
  await expect(page.getByRole('button', { name: ar.reversePayment })).toHaveCount(0);
});
