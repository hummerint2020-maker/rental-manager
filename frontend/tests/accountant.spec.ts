import { expect, test } from '@playwright/test';
import ar from '../src/locales/ar.json' with { type: 'json' };
import { me, membership, mockApi, SETTINGS } from './support/api-mock';

const accountant = membership('accountant');
const owner = membership('owner');
const EXPENSE = '01EXPENSEAAAAAAAAAAAAAAAAA';
const INVOICE = '01D0CUMENTAAAAAAAAAAAAAAAA';
const egp = (amount: number) => ({ amount, currency: 'EGP' });
const expense = {
  id: EXPENSE,
  unit: { id: '01UN1TAAAAAAAAAAAAAAAAAAAA', name: 'شقة 12' },
  spent_on: '2026-11-20',
  category: 'electricity',
  amount: egp(35000),
  supplier: 'شركة الكهرباء',
  method: 'cash',
  responsibility: 'owner',
  charge: null,
  archived_at: null,
  note: null,
  documents: [{ id: INVOICE, type: 'expense_invoice' }],
  created_at: '2026-12-16T10:00:00Z',
  updated_at: '2026-12-16T10:00:00Z',
};

test('an accountant sees the money pages only, without edit buttons, but can open the invoice', async ({ page }) => {
  const requests = await mockApi(page, {
    'GET me': () => ({ status: 200, body: { data: me([accountant], accountant) } }),
    [`GET expenses/${EXPENSE}`]: () => ({ status: 200, body: { data: expense } }),
    [`GET documents/${INVOICE}/download`]: () => ({ status: 200, body: { pdf: true } }),
  });
  await page.goto(`/app/expenses/${EXPENSE}`);
  await expect(page.getByText('شركة الكهرباء')).toBeVisible();

  const nav = page.getByRole('navigation', { name: ar.mainNav }).first();
  for (const name of [ar.units, ar.renters, ar.contracts, ar.receipts, ar.deposits, ar.expenses, ar.reports]) {
    await expect(nav.getByRole('link', { name })).toBeVisible();
  }
  for (const name of [ar.maintenance, ar.settings]) {
    await expect(nav.getByRole('link', { name })).toHaveCount(0);
  }
  await expect(page.getByRole('button', { name: ar.deleteExpense })).toHaveCount(0);
  await expect(page.getByRole('button', { name: ar.downloadFile })).toBeVisible();
  await expect(page.getByText(ar.filesNotForRole)).toHaveCount(0);
  expect(requests.some((r) => r.key === `GET documents/${INVOICE}/download`)).toBe(true);
});

test('an owner invites an accountant from settings', async ({ page }) => {
  const requests = await mockApi(page, {
    'GET me': () => ({ status: 200, body: { data: me([owner], owner) } }),
    'GET settings': () => ({ status: 200, body: { data: SETTINGS } }),
    'GET members': () => ({ status: 200, body: { data: [] } }),
    'GET invitations': () => ({ status: 200, body: { data: [] } }),
    'POST invitations': () => ({ status: 201, body: { data: { token: 'tok_en-456' } } }),
  });
  await page.goto('/app/settings');
  await expect(page.getByText(ar.roleManagerHint)).toBeVisible();
  await page.getByLabel(ar.role, { exact: true }).selectOption('accountant');
  await expect(page.getByText(ar.roleAccountantHint)).toBeVisible();
  await page.getByLabel(ar.email).fill('books@example.test');
  await page.getByRole('button', { name: ar.createInvite }).click();
  await expect(page.getByLabel(ar.inviteLink)).toHaveValue(/\/app\/invite#tok_en-456$/);
  expect(requests.find((r) => r.key === 'POST invitations')?.body).toEqual({
    role: 'accountant', email: 'books@example.test', mobile: '',
  });
});
