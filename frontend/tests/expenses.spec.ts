import { expect, test } from '@playwright/test';
import ar from '../src/locales/ar.json' with { type: 'json' };
import { error, me, membership, mockApi } from './support/api-mock';

const manager = membership('manager');
const renter = membership('renter');
const UNIT = '01UN1TAAAAAAAAAAAAAAAAAAAA';
const EXPENSE = '01EXPENSEAAAAAAAAAAAAAAAAA';
const INVOICE = '01D0CUMENTAAAAAAAAAAAAAAAA';
const egp = (amount: number) => ({ amount, currency: 'EGP' });
const unit = {
  id: UNIT,
  name: 'شقة 12',
  type: 'apartment',
  status: 'rented',
  availability_flag: 'available',
  address: null,
  notes: null,
  archived_at: null as string | null,
  created_at: '2026-01-01T10:00:00Z',
  updated_at: '2026-01-01T10:00:00Z',
};
const expense = (over: Record<string, unknown> = {}) => ({
  id: EXPENSE,
  unit: { id: UNIT, name: 'شقة 12' },
  spent_on: '2026-11-20',
  category: 'electricity',
  amount: egp(35000),
  supplier: 'شركة الكهرباء',
  method: 'cash',
  responsibility: 'renter',
  charge: { id: '01CHARGEAAAAAAAAAAAAAAAAAA', type: 'utility', status: 'open', amount: egp(35000), paid: egp(0), due_date: '2026-12-16' },
  archived_at: null as string | null,
  note: null,
  documents: [{ id: INVOICE, type: 'expense_invoice' }],
  created_at: '2026-12-16T10:00:00Z',
  updated_at: '2026-12-16T10:00:00Z',
  ...over,
});

test('staff record an expense billed to the renter with an invoice, and see it on the board with the total', async ({ page }) => {
  let posts = 0;
  const requests = await mockApi(page, {
    'GET me': () => ({ status: 200, body: { data: me([manager], manager) } }),
    'GET units': () => ({ status: 200, body: { data: [unit], meta: { page: 1, per_page: 100, total: 1 } } }),
    'GET expenses': () => ({
      status: 200,
      body: { data: posts > 1 ? [expense()] : [], meta: { page: 1, per_page: 25, total: posts > 1 ? 1 : 0, sum: egp(posts > 1 ? 35000 : 0) } },
    }),
    'POST documents': () => ({ status: 201, body: { data: { id: INVOICE, type: 'expense_invoice' } } }),
    'POST expenses': () => {
      posts += 1;
      if (posts === 1) {
        return {
          status: 400,
          body: error('validation_failed', 'x', 'r', { fields: { responsibility: 'no_active_contract' } }),
        };
      }
      return { status: 201, body: { data: expense() } };
    },
    [`GET expenses/${EXPENSE}`]: () => ({ status: 200, body: { data: expense() } }),
    [`GET documents/${INVOICE}/download`]: () => ({ status: 404, body: error('not_found', 'x') }),
  });

  await page.goto('/app/');
  await page.getByRole('navigation', { name: ar.mainNav }).first().getByRole('link', { name: ar.expenses }).click();
  await expect(page.getByText(ar.noExpensesYet)).toBeVisible();
  await page.getByRole('link', { name: ar.newExpense }).first().click();
  await expect(page).toHaveURL(/\/app\/expenses\/new$/);
  await expect(page.getByRole('heading', { name: ar.newExpense })).toBeVisible();
  await page.getByLabel(ar.unitLabel).selectOption(UNIT);
  await page.getByLabel(ar.spentOn).fill('2026-11-20');
  await page.getByLabel(ar.expenseCategory).selectOption('electricity');
  await page.getByLabel(ar.amount).fill('350');
  await page.getByRole('radio', { name: ar.billedToRenter }).check();
  await expect(page.getByText(ar.billedToRenterHint)).toBeVisible();
  await page.getByLabel(ar.supplier).fill('شركة الكهرباء');
  await page.getByLabel(ar.paymentMethod).selectOption('cash');
  await page.locator('input[type=file]').setInputFiles({ name: 'invoice.pdf', mimeType: 'application/pdf', buffer: Buffer.from('%PDF-1.4') });
  await expect(page.getByText('invoice.pdf')).toBeVisible();
  await page.getByRole('button', { name: ar.save }).click();
  await expect(page.getByText(ar.noActiveContract)).toBeVisible();

  await page.getByRole('button', { name: ar.save }).click();
  await expect(page).toHaveURL(new RegExp(`/app/expenses/${EXPENSE}$`));
  await expect(page.getByRole('heading', { name: ar.renterCharge })).toBeVisible();

  const upload = requests.find((request) => request.key === 'POST documents');
  expect(String(upload?.body)).toContain('expense_invoice');
  const saves = requests.filter((request) => request.key === 'POST expenses');
  expect(saves[1].body).toEqual({
    unit_id: UNIT,
    spent_on: '2026-11-20',
    category: 'electricity',
    amount: egp(35000),
    responsibility: 'renter',
    supplier: 'شركة الكهرباء',
    method: 'cash',
    note: null,
    document_id: INVOICE,
  });
  expect(saves[0].headers['idempotency-key']).toBeTruthy();

  await page.getByRole('navigation', { name: ar.mainNav }).first().getByRole('link', { name: ar.expenses }).click();
  await expect(page.getByRole('link', { name: /شقة 12/ })).toBeVisible();
  await expect(page.getByText(ar.expensesTotal)).toBeVisible();
});

test('a paid charge blocks deleting the expense, and the expense can be archived instead', async ({ page }) => {
  let current: ReturnType<typeof expense> = expense({ charge: { ...expense().charge, status: 'settled', paid: egp(35000) } });
  await mockApi(page, {
    'GET me': () => ({ status: 200, body: { data: me([manager], manager) } }),
    [`GET expenses/${EXPENSE}`]: () => ({ status: 200, body: { data: current } }),
    [`GET documents/${INVOICE}/download`]: () => ({ status: 404, body: error('not_found', 'x') }),
    [`DELETE expenses/${EXPENSE}`]: () => ({ status: 409, body: error('expense_charge_paid', 'x') }),
    [`POST expenses/${EXPENSE}/archive`]: () => {
      current = { ...current, archived_at: '2026-12-16T11:00:00Z' };
      return { status: 200, body: { data: current } };
    },
  });

  await page.goto(`/app/expenses/${EXPENSE}`);
  await page.getByRole('button', { name: ar.deleteExpense }).click();
  await page.getByRole('alertdialog').getByRole('button', { name: ar.deleteExpense }).click();
  await expect(page.getByRole('alert')).toHaveText(ar.expenseChargePaid);
  await page.getByRole('button', { name: ar.archive }).click();
  await expect(page.getByRole('button', { name: ar.restore })).toBeVisible();
});

test('renters have no expenses link or page', async ({ page }) => {
  await mockApi(page, {
    'GET me': () => ({ status: 200, body: { data: me([renter], renter) } }),
  });
  await page.goto('/app/expenses');
  await expect(page.getByRole('link', { name: ar.expenses })).toHaveCount(0);
});

test('an expense sent empty says which fields are needed', async ({ page }) => {
  await mockApi(page, {
    'GET me': () => ({ status: 200, body: { data: me([manager], manager) } }),
    'GET units': () => ({ status: 200, body: { data: [unit], meta: { page: 1, per_page: 100, total: 1 } } }),
    'POST expenses': () => ({
      status: 400,
      body: error('validation_failed', 'x', 'r', { fields: { unit_id: 'required', category: 'invalid', amount: 'too_small' } }),
    }),
  });
  await page.goto('/app/expenses/new');
  await page.getByRole('button', { name: ar.save, exact: true }).click();
  await expect(page.getByText(ar.fieldRequired)).toHaveCount(3);
  await expect(page.getByText(ar.fieldOutOfRange)).toHaveCount(0);
});
