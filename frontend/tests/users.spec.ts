import { expect, test } from '@playwright/test';
import ar from '../src/locales/ar.json' with { type: 'json' };
import { error, me, membership, mockApi, SETTINGS } from './support/api-mock';

const owner = membership('owner');
const members = [
  { id: '01MEMBER0WNER0000000000000', role: 'owner', display_name: 'أحمد', email: 'owner@example.test', mobile: null, is_me: true },
  { id: '01MEMBERMANAGER00000000000', role: 'manager', display_name: 'سارة', email: null, mobile: '+201001234567', is_me: false },
  { id: '01MEMBERRENTER000000000000', role: 'renter', display_name: 'كريم', email: 'renter@example.test', mobile: null, is_me: false },
];
const pending = [
  { id: '01NV1TAT10N000000000000001', role: 'manager', email: 'old@example.test', mobile: null, status: 'pending',
    expires_at: '2026-12-20T10:00:00+00:00', created_at: '2026-12-13T10:00:00+00:00' },
];

test('owner manages users from settings: role, remove, invite and revoke', async ({ page }) => {
  const requests = await mockApi(page, {
    'GET me': () => ({ status: 200, body: { data: me([owner], owner) } }),
    'GET settings': () => ({ status: 200, body: { data: SETTINGS } }),
    'GET members': () => ({ status: 200, body: { data: members } }),
    'GET invitations': () => ({ status: 200, body: { data: pending } }),
    'PATCH members/01MEMBERMANAGER00000000000': () => ({ status: 204 }),
    'DELETE members/01MEMBERRENTER000000000000': () => ({ status: 204 }),
    'DELETE invitations/01NV1TAT10N000000000000001': () => ({ status: 204 }),
    'POST invitations': () => ({ status: 201, body: { data: { ...pending[0], token: 'tok_en-123' } } }),
  });
  await page.goto('/app/');
  await page.getByRole('navigation', { name: ar.mainNav }).getByRole('link', { name: ar.settings }).click();
  await expect(page.getByRole('heading', { name: ar.usersTitle })).toBeVisible();

  const rows = page.getByRole('row');
  await expect(rows.filter({ hasText: 'أحمد' })).toContainText(ar.you);
  await expect(rows.filter({ hasText: 'أحمد' }).getByRole('combobox')).toHaveCount(0);
  await expect(rows.filter({ hasText: 'أحمد' }).getByRole('button')).toHaveCount(0);
  await expect(rows.filter({ hasText: 'سارة' })).toContainText('+201001234567');
  await expect(rows.filter({ hasText: 'كريم' })).toContainText(ar.roleRenter);

  await page.getByRole('combobox', { name: `${ar.roleFor} سارة` }).selectOption('owner');
  await expect.poll(() => requests.find((r) => r.key.startsWith('PATCH members'))?.body).toEqual({ role: 'owner' });

  await page.getByRole('button', { name: `${ar.remove} كريم` }).click();
  const dialog = page.getByRole('alertdialog', { name: ar.removeTitle });
  await expect(dialog).toBeVisible();
  await dialog.getByRole('button', { name: ar.cancel }).click();
  expect(requests.some((r) => r.key.startsWith('DELETE members'))).toBe(false);
  await page.getByRole('button', { name: `${ar.remove} كريم` }).click();
  await page.getByRole('alertdialog').getByRole('button', { name: ar.remove }).click();
  await expect.poll(() => requests.some((r) => r.key === 'DELETE members/01MEMBERRENTER000000000000')).toBe(true);

  await page.getByRole('button', { name: ar.createInvite }).click();
  await expect(page.getByRole('alert')).toHaveText(ar.contactRequired);
  await page.getByLabel(ar.email).fill('new@example.test');
  await page.getByRole('button', { name: ar.createInvite }).click();
  await expect(page.getByLabel(ar.inviteLink)).toHaveValue(/\/app\/invite#tok_en-123$/);
  expect(requests.find((r) => r.key === 'POST invitations')?.body).toEqual({
    role: 'manager', email: 'new@example.test', mobile: '',
  });

  await expect(page.getByText('old@example.test')).toBeVisible();
  await page.getByRole('button', { name: ar.revoke }).click();
  await expect.poll(() => requests.some((r) => r.key === 'DELETE invitations/01NV1TAT10N000000000000001')).toBe(true);
});

test('a refused change shows the server message in the toast', async ({ page }) => {
  await mockApi(page, {
    'GET me': () => ({ status: 200, body: { data: me([owner], owner) } }),
    'GET settings': () => ({ status: 200, body: { data: SETTINGS } }),
    'GET members': () => ({ status: 200, body: { data: members } }),
    'GET invitations': () => ({ status: 200, body: { data: [] } }),
    'PATCH members/01MEMBERMANAGER00000000000': () => ({
      status: 422, body: error('last_owner', 'يجب أن يكون للحساب مالك واحد على الأقل.', 'req-7'),
    }),
  });
  await page.goto('/app/settings');
  await expect(page.getByText(ar.noPendingInvites)).toBeVisible();
  await page.getByRole('combobox', { name: `${ar.roleFor} سارة` }).selectOption('owner');
  const toast = page.getByRole('listitem').filter({ hasText: 'يجب أن يكون للحساب مالك واحد على الأقل.' });
  await expect(toast).toContainText('req-7');
});

test('managers have no settings link and no settings page', async ({ page }) => {
  const manager = membership('manager');
  await mockApi(page, { 'GET me': () => ({ status: 200, body: { data: me([manager], manager) } }) });
  await page.goto('/app/settings');
  await expect(page.getByRole('heading', { name: ar.notFound })).toBeVisible();
  await expect(page.getByRole('link', { name: ar.settings })).toHaveCount(0);
});

test('a guest accepts an invitation and creates a login', async ({ page }) => {
  const requests = await mockApi(page, {
    'GET me': () => ({ status: 401, body: error('authentication_required', 'Sign in to continue.') }),
    'POST invitations/accept': () => ({ status: 200, body: { data: { membership_id: '01MEMBERMANAGER00000000000' } } }),
  });
  await page.goto('/app/invite#tok_en-123');
  await expect(page.getByRole('heading', { name: ar.acceptTitle })).toBeVisible();
  await page.getByLabel(ar.displayName).fill('سارة');
  await page.getByLabel(ar.newPassword).fill('long enough');
  await page.getByRole('button', { name: ar.join }).click();
  await expect(page.getByText(ar.joined)).toBeVisible();
  expect(requests.find((r) => r.key === 'POST invitations/accept')?.body).toEqual({
    token: 'tok_en-123', password: 'long enough', display_name: 'سارة',
  });
});

test('an invited user with a login signs in first, then joins', async ({ page }) => {
  let signedIn = false;
  const manager = membership('manager');
  const requests = await mockApi(page, {
    'GET me': () =>
      signedIn
        ? { status: 200, body: { data: me([manager], manager) } }
        : { status: 401, body: error('authentication_required', 'Sign in to continue.') },
    'POST invitations/accept': () =>
      signedIn
        ? { status: 200, body: { data: { membership_id: '01MEMBERMANAGER00000000000' } } }
        : { status: 409, body: error('sign_in_required', 'لديك حساب بالفعل. سجّل الدخول أولًا.') },
    'POST auth/login': () => {
      signedIn = true;
      return { status: 200, body: { data: { nonce: 'n' } } };
    },
  });
  await page.goto('/app/invite#tok_en-123');
  await page.getByLabel(ar.displayName).fill('سارة');
  await page.getByLabel(ar.newPassword).fill('long enough');
  await page.getByRole('button', { name: ar.join }).click();
  await page.getByRole('alert').getByRole('link', { name: ar.signIn }).click();
  await page.getByLabel(ar.identifier).fill('sara@example.test');
  await page.getByLabel(ar.password).fill('secret');
  await page.getByRole('button', { name: ar.signIn, exact: true }).click();
  await expect(page).toHaveURL(/\/app\/invite#tok_en-123$/);
  await expect(page.getByText(ar.acceptSignedIn)).toBeVisible();
  await page.getByRole('button', { name: ar.join }).click();
  await expect(page.getByRole('heading', { name: ar.dashboard })).toBeVisible();
  expect(requests.filter((r) => r.key === 'POST invitations/accept').at(-1)?.body).toEqual({ token: 'tok_en-123' });
});

test('an invitation link without a token says so', async ({ page }) => {
  await mockApi(page, { 'GET me': () => ({ status: 401, body: error('authentication_required', 'x') }) });
  await page.goto('/app/invite');
  await expect(page.getByRole('alert')).toHaveText(ar.inviteMissing);
});
