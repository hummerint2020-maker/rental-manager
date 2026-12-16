import { expect, test } from '@playwright/test';
import ar from '../src/locales/ar.json' with { type: 'json' };
import { error, me, membership, mockApi } from './support/api-mock';

const manager = membership('manager');
const owner = membership('owner');
const UNIT = '01UN1TAAAAAAAAAAAAAAAAAAAA';
const RENTER = '01RENTERAAAAAAAAAAAAAAAAAA';
const CONTRACT = '01C0NTRACTAAAAAAAAAAAAAAAA';
const SETTLEMENT = '01SETTLEMENTAAAAAAAAAAAAAA';
const RENT = '01CHARGEJANAAAAAAAAAAAAAAA';
const egp = (amount: number) => ({ amount, currency: 'EGP' });
const contractRef = { id: CONTRACT, unit_name: 'شقة 12', status: 'ended' };
const rent = {
  id: RENT,
  type: 'rent',
  status: 'open',
  state: 'overdue',
  period_start: '2027-12-01',
  period_end: '2027-12-31',
  due_date: '2027-12-01',
  amount: egp(500000),
  paid: egp(0),
  remaining: egp(500000),
  partially_paid: false,
  description: null,
};
const settlement = (over: Record<string, unknown> = {}) => ({
  id: SETTLEMENT,
  status: 'draft',
  contract: contractRef,
  renter: { id: RENTER, name: 'منى علي' },
  held: egp(1000000),
  settled_on: null,
  refund_method: null,
  refund_reference: null,
  note: null,
  lines: [],
  deductions: egp(0),
  refund: egp(1000000),
  shortfall: egp(0),
  refund_transaction: null,
  open_charges: [rent],
  warnings: [],
  finalized_at: null,
  finalized_by: null,
  reversed_at: null,
  reversed_by: null,
  reverse_reason: null,
  created_at: '2028-01-02T10:00:00Z',
  ...over,
});
const withLines = {
  settled_on: '2026-12-02',
  refund_method: 'cash',
  lines: [
    { type: 'unpaid_charge', description: null, amount: egp(500000), charge: rent, applied: egp(500000) },
    { type: 'damage', description: 'كسر باب', amount: egp(100000), charge: null, applied: null },
  ],
  deductions: egp(600000),
  refund: egp(400000),
};
const contract = {
  id: CONTRACT,
  status: 'ended',
  state: 'ended',
  unit: { id: UNIT, name: 'شقة 12' },
  renter: { id: RENTER, name: 'منى علي' },
  start_date: '2027-01-01',
  end_date: '2027-12-31',
  tracking_start_date: null,
  termination_date: null,
  rent: egp(500000),
  frequency: 1,
  due_day: null,
  grace_days: 0,
  late_fee_type: 'none',
  late_fee_value: 0,
  increase_type: 'none',
  increase_value: 0,
  deposit: egp(1000000),
  deposit_carried_over: false,
  terms: null,
  renews_contract_id: null,
  renewed: false,
  activated_at: '2026-12-01T10:00:00Z',
  closed_at: null,
  opening_balance: null,
  amendments: [],
  charges: [],
};

test('staff find a held deposit, settle it against an unpaid charge and damage, and finalize it', async ({ page }) => {
  let current = settlement();
  let puts = 0;
  const requests = await mockApi(page, {
    'GET me': () => ({ status: 200, body: { data: me([manager], manager) } }),
    'GET deposits': () => ({
      status: 200,
      body: {
        data: [{ contract: contractRef, renter: { id: RENTER, name: 'منى علي' }, held: egp(1000000), settlement: null }],
        meta: { page: 1, per_page: 25, total: 1 },
      },
    }),
    [`GET contracts/${CONTRACT}`]: () => ({ status: 200, body: { data: contract } }),
    [`GET contracts/${CONTRACT}/deposit`]: () => ({
      status: 200,
      body: { data: { contract: contractRef, held: egp(1000000), moved_to: null, settlement: null, warnings: [] } },
    }),
    [`POST contracts/${CONTRACT}/deposit-settlement`]: () => ({ status: 201, body: { data: current } }),
    [`GET deposit-settlements/${SETTLEMENT}`]: () => ({ status: 200, body: { data: current } }),
    [`PUT deposit-settlements/${SETTLEMENT}`]: () => {
      puts += 1;
      if (puts === 1) {
        return { status: 400, body: error('validation_failed', 'x', 'r', { fields: { 'lines.1.amount': 'required' } }) };
      }
      current = settlement(withLines);
      return { status: 200, body: { data: current } };
    },
    [`POST deposit-settlements/${SETTLEMENT}/finalize`]: () => {
      current = settlement({
        ...withLines,
        status: 'finalized',
        open_charges: [],
        refund_transaction: { id: '01TXREFUNDAAAAAAAAAAAAAAAA', status: 'posted' },
        finalized_at: '2028-01-02T11:00:00Z',
        finalized_by: 'أحمد',
      });
      return { status: 200, body: { data: current } };
    },
  });

  await page.goto('/app/');
  await page.getByRole('navigation', { name: ar.mainNav }).first().getByRole('link', { name: ar.deposits }).click();
  await page.getByRole('link', { name: /منى علي/ }).click();
  await expect(page).toHaveURL(new RegExp(`/app/contracts/${CONTRACT}$`));
  await expect(page.getByRole('heading', { name: ar.depositHeld })).toBeVisible();
  await page.getByRole('button', { name: ar.startSettlement }).click();
  await expect(page).toHaveURL(new RegExp(`/app/deposit-settlements/${SETTLEMENT}$`));
  await expect(page.getByText(ar.noSettlementLines)).toBeVisible();

  await page.getByRole('button', { name: ar.addUnpaidCharge }).click();
  await page.getByLabel(ar.creditCharge).selectOption(RENT);
  await page.getByRole('button', { name: ar.addDeduction }).click();
  await page.getByLabel(ar.lineDescription).fill('كسر باب');
  await page.getByLabel(ar.settledOn).fill('2026-12-02');
  await page.getByLabel(ar.refundMethod).selectOption('cash');
  await page.getByRole('button', { name: ar.save }).click();
  await expect(page.getByText(ar.fieldRequired)).toBeVisible();

  await page.getByLabel(ar.amount).fill('1000');
  await page.getByRole('button', { name: ar.finalizeSettlement }).click();
  await page.getByRole('alertdialog').getByRole('button', { name: ar.finalizeSettlement }).click();
  await expect(page.getByText(ar.settlementFinalized, { exact: true })).toBeVisible();
  await expect(page.getByRole('button', { name: ar.save })).toHaveCount(0);

  const saves = requests.filter((request) => request.key === `PUT deposit-settlements/${SETTLEMENT}`);
  expect(saves[1].body).toEqual({
    settled_on: '2026-12-02',
    refund_method: 'cash',
    refund_reference: null,
    note: null,
    lines: [
      { type: 'unpaid_charge', description: null, charge_id: RENT },
      { type: 'damage', description: 'كسر باب', amount: egp(100000) },
    ],
  });
  // The changed form is saved before it is finalized, and every change goes with an idempotency key.
  const keys = requests.map((request) => request.key);
  expect(keys.lastIndexOf(`PUT deposit-settlements/${SETTLEMENT}`)).toBeLessThan(
    keys.indexOf(`POST deposit-settlements/${SETTLEMENT}/finalize`),
  );
  for (const request of requests.filter((r) => r.key.startsWith('PUT') || r.key.startsWith('POST'))) {
    expect(request.headers['idempotency-key']).toBeTruthy();
  }
});

test('the owner reverses a finalized settlement with a reason and their password', async ({ page }) => {
  const finalized = settlement({ ...withLines, status: 'finalized', open_charges: [], finalized_by: 'أحمد' });
  let attempts = 0;
  const requests = await mockApi(page, {
    'GET me': () => ({ status: 200, body: { data: me([owner], owner) } }),
    [`GET deposit-settlements/${SETTLEMENT}`]: () => ({ status: 200, body: { data: finalized } }),
    [`POST deposit-settlements/${SETTLEMENT}/reverse`]: () => {
      attempts += 1;
      if (attempts === 1) return { status: 422, body: error('password_incorrect', 'كلمة المرور غير صحيحة.') };
      return {
        status: 200,
        body: { data: { ...finalized, status: 'reversed', reversed_by: 'أحمد', reverse_reason: 'خصم غلط' } },
      };
    },
  });

  await page.goto(`/app/deposit-settlements/${SETTLEMENT}`);
  await expect(page.getByText('كسر باب')).toBeVisible();
  await page.getByRole('button', { name: ar.reverseSettlement }).click();
  const dialog = page.getByRole('dialog', { name: ar.reverseSettlement });
  await dialog.getByLabel(ar.voidReason).fill('خصم غلط');
  await dialog.getByLabel(ar.confirmPassword).fill('wrong');
  await dialog.getByRole('button', { name: ar.reverseSettlement }).click();
  await expect(dialog.getByText('كلمة المرور غير صحيحة.')).toBeVisible();
  await dialog.getByLabel(ar.confirmPassword).fill('right');
  await dialog.getByRole('button', { name: ar.reverseSettlement }).click();
  await expect(dialog).toBeHidden();
  await expect(page.getByText(ar.settlementReversed, { exact: true })).toBeVisible();
  await expect(page.getByRole('button', { name: ar.reverseSettlement })).toHaveCount(0);
  const reversals = requests.filter((request) => request.key === `POST deposit-settlements/${SETTLEMENT}/reverse`);
  expect(reversals.map((request) => request.body)).toEqual([
    { reason: 'خصم غلط', password: 'wrong' },
    { reason: 'خصم غلط', password: 'right' },
  ]);
});

test('a manager cannot reverse a settlement and a renter has no deposits page', async ({ page }) => {
  await mockApi(page, {
    'GET me': () => ({ status: 200, body: { data: me([manager], manager) } }),
    [`GET deposit-settlements/${SETTLEMENT}`]: () => ({
      status: 200,
      body: { data: settlement({ ...withLines, status: 'finalized', open_charges: [] }) },
    }),
  });
  await page.goto(`/app/deposit-settlements/${SETTLEMENT}`);
  await expect(page.getByText(ar.settlementFinalized, { exact: true })).toBeVisible();
  await expect(page.getByRole('button', { name: ar.reverseSettlement })).toHaveCount(0);

  const renter = membership('renter');
  await mockApi(page, { 'GET me': () => ({ status: 200, body: { data: me([renter], renter) } }) });
  await page.goto('/app/deposits');
  await expect(page.getByRole('heading', { name: ar.notFound })).toBeVisible();
  await expect(page.getByRole('link', { name: ar.deposits })).toHaveCount(0);
});
