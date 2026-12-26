import { expect, test } from '@playwright/test';
import { readFile } from 'node:fs/promises';
import ar from '../src/locales/ar.json' with { type: 'json' };
import en from '../src/locales/en.json' with { type: 'json' };
import { ACCOUNT_A, ACCOUNT_B, error, me, membership, mockApi } from './support/api-mock';

const unauthenticated = { status: 401, body: error('authentication_required', 'Sign in to continue.') };

test('owner logs in and sees the empty dashboard in Arabic', async ({ page }) => {
  const errors: string[] = [];
  page.on('pageerror', (problem) => errors.push(problem.message));
  let signedIn = false;
  const owner = membership('owner');
  const requests = await mockApi(page, {
    'GET me': () => (signedIn ? { status: 200, body: { data: me([owner], owner) } } : unauthenticated),
    'POST auth/login': () => {
      signedIn = true;
      return { status: 200, body: { data: { nonce: 'fresh-nonce' } } };
    },
  });

  await page.goto('/app/');
  await expect(page).toHaveURL(/\/app\/login$/);
  await expect(page.getByRole('heading', { name: ar.signInTitle })).toBeVisible();
  await page.getByLabel(ar.identifier).fill('owner@example.test');
  await page.getByLabel(ar.password).fill(' secret ');
  await page.getByRole('button', { name: ar.signIn, exact: true }).click();

  await expect(page).toHaveURL(/\/app\/$/);
  await expect(page.getByRole('heading', { name: ar.dashboard })).toBeVisible();
  await expect(page.getByText(ar.dashboardEmpty)).toBeVisible();
  await expect(page.getByRole('navigation', { name: ar.mainNav }).getByRole('link', { name: ar.dashboard })).toBeVisible();
  await expect(page.locator('html')).toHaveAttribute('lang', 'ar');
  await expect(page.locator('html')).toHaveAttribute('dir', 'rtl');
  await expect(page.getByRole('main')).toHaveCSS('direction', 'rtl');
  await expect(page).toHaveTitle(ar.appName);

  const login = requests.find((request) => request.key === 'POST auth/login');
  expect(login?.body).toEqual({ identifier: 'owner@example.test', password: ' secret ', remember: false });
  const after = requests.filter((request) => request.key === 'GET me').at(-1);
  expect(after?.headers['x-wp-nonce']).toBe('fresh-nonce');
  expect(after?.headers['x-rm-account']).toBeUndefined();
  expect(errors).toEqual([]);
});

test('wrong password shows the server message on the form', async ({ page }) => {
  await mockApi(page, {
    'GET me': () => unauthenticated,
    'POST auth/login': () => ({ status: 401, body: error('invalid_credentials', 'بيانات الدخول غير صحيحة.') }),
  });
  await page.goto('/app/login');
  await page.getByLabel(ar.identifier).fill('owner@example.test');
  await page.getByLabel(ar.password).fill('wrong');
  await page.getByRole('button', { name: ar.signIn, exact: true }).click();
  await expect(page.getByRole('alert')).toHaveText('بيانات الدخول غير صحيحة.');
  await expect(page).toHaveURL(/\/app\/login$/);
});

test('renter sees the renter home with bottom navigation', async ({ page }) => {
  const renter = membership('renter');
  await mockApi(page, { 'GET me': () => ({ status: 200, body: { data: me([renter], renter) } }) });
  await page.goto('/app/');
  await expect(page.getByRole('heading', { name: 'أحمد' })).toBeVisible();
  await expect(page.getByText(ar.renterWelcome)).toBeVisible();
  const nav = page.getByRole('navigation', { name: ar.mainNav });
  await expect(nav.getByRole('link', { name: ar.renterHome })).toBeVisible();
  await expect(nav).toHaveCSS('position', 'fixed');
  // None of the owner's pages.
  await expect(page.getByRole('link', { name: ar.renters })).toHaveCount(0);
  await expect(page.getByRole('link', { name: ar.reports })).toHaveCount(0);
});

test('several accounts: the user picks one, then switches with the account switcher', async ({ page }) => {
  const a = membership('owner', ACCOUNT_A, 'عقارات النيل');
  const b = membership('manager', ACCOUNT_B, 'أبراج الدلتا');
  const requests = await mockApi(page, {
    'GET me': (request) => {
      const chosen = request.headers()['x-rm-account'];
      const current = chosen === ACCOUNT_A ? a : chosen === ACCOUNT_B ? b : null;
      return { status: 200, body: { data: me([a, b], current) } };
    },
  });
  await page.goto('/app/');
  await expect(page.getByRole('heading', { name: ar.chooseAccount })).toBeVisible();
  await page.getByRole('button', { name: /أبراج الدلتا/ }).click();
  await expect(page.getByRole('heading', { name: ar.dashboard })).toBeVisible();
  expect(requests.at(-1)?.headers['x-rm-account']).toBe(ACCOUNT_B);

  await page.getByRole('button', { name: ar.switchAccount }).click();
  await page.getByRole('menuitem', { name: 'عقارات النيل' }).click();
  await expect(page.getByRole('button', { name: ar.switchAccount })).toContainText('عقارات النيل');
  expect(requests.at(-1)?.headers['x-rm-account']).toBe(ACCOUNT_A);

  await page.reload();
  await expect(page.getByRole('button', { name: ar.switchAccount })).toContainText('عقارات النيل');
});

test('a remembered account that is gone is forgotten', async ({ page }) => {
  const owner = membership('owner');
  await page.addInitScript((id) => window.localStorage.setItem('rm.account', id), ACCOUNT_B);
  const requests = await mockApi(page, {
    'GET me': (request) =>
      request.headers()['x-rm-account'] === ACCOUNT_B
        ? { status: 404, body: error('account_not_found', 'No active membership in the requested account.') }
        : { status: 200, body: { data: me([owner], owner) } },
  });
  await page.goto('/app/');
  await expect(page.getByRole('heading', { name: ar.dashboard })).toBeVisible();
  // Asked again without the header; the single membership picks the account, which is then remembered.
  expect(requests.filter((request) => request.key === 'GET me').at(-1)?.headers['x-rm-account']).toBeUndefined();
  expect(await page.evaluate(() => window.localStorage.getItem('rm.account'))).toBe(ACCOUNT_A);
});

test('user with no memberships is told to ask for an invitation', async ({ page }) => {
  await mockApi(page, { 'GET me': () => ({ status: 200, body: { data: me([], null) } }) });
  await page.goto('/app/');
  await expect(page.getByRole('heading', { name: ar.noAccess })).toBeVisible();
});

test('stale nonce is refreshed once and the request retried', async ({ page }) => {
  const owner = membership('owner');
  await page.addInitScript(() => {
    window.RentalManager = { nonce: 'old-nonce', signedIn: true };
  });
  await page.route('**/wp-admin/admin-ajax.php?action=rm_rest_nonce', (route) =>
    route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ success: true, data: { nonce: 'new-nonce' } }) }),
  );
  const requests = await mockApi(page, {
    'GET me': (request) =>
      request.headers()['x-wp-nonce'] === 'new-nonce'
        ? { status: 200, body: { data: me([owner], owner) } }
        : { status: 403, body: { code: 'rest_cookie_invalid_nonce', message: 'Cookie check failed', data: { status: 403 } } },
  });
  await page.goto('/app/');
  await expect(page.getByRole('heading', { name: ar.dashboard })).toBeVisible();
  expect(requests.map((request) => request.headers['x-wp-nonce'])).toEqual(['old-nonce', 'new-nonce']);
});

test('failed request shows the global error toast with its request id, and sign out works', async ({ page }) => {
  const owner = membership('owner');
  let failLogout = true;
  let signedOut = false;
  await mockApi(page, {
    // Like the server: once the logout succeeds, /me answers 401, so the login page stays.
    'GET me': () =>
      signedOut
        ? { status: 401, body: error('authentication_required', 'Sign in to continue.') }
        : { status: 200, body: { data: me([owner], owner) } },
    'POST auth/logout': () => {
      if (failLogout) return { status: 500, body: error('internal_error', 'حدث خطأ في الخادم.', 'req-42') };
      signedOut = true;
      return { status: 204 };
    },
  });
  await page.goto('/app/');
  await page.getByRole('button', { name: ar.userMenu }).click();
  await page.getByRole('menuitem', { name: ar.signOut }).click();
  // The toast itself, not Radix's visually hidden announcer that repeats its text.
  const toast = page.getByRole('listitem').filter({ hasText: 'حدث خطأ في الخادم.' });
  await expect(toast).toBeVisible();
  await expect(toast).toContainText(`${ar.requestId}: req-42`);
  await toast.getByRole('button', { name: ar.dismiss }).click();
  await expect(toast).toHaveCount(0);

  failLogout = false;
  await page.getByRole('button', { name: ar.userMenu }).click();
  await page.getByRole('menuitem', { name: ar.signOut }).click();
  await expect(page).toHaveURL(/\/app\/login$/);
  await expect(page.getByRole('button', { name: ar.userMenu })).toHaveCount(0);
});

test('account locale from /me sets the language, and the switch changes direction both ways', async ({ page }) => {
  const owner = membership('owner');
  await mockApi(page, { 'GET me': () => ({ status: 200, body: { data: me([owner], owner, 'en') } }) });
  await page.goto('/app/');
  await expect(page.getByRole('heading', { name: en.dashboard })).toBeVisible();
  await expect(page.locator('html')).toHaveAttribute('dir', 'ltr');
  await expect(page).toHaveTitle(en.appName);
  await page.getByRole('button', { name: en.userMenu }).click();
  await page.getByRole('menuitem', { name: 'العربية' }).click();
  await expect(page.getByRole('heading', { name: ar.dashboard })).toBeVisible();
  await expect(page.locator('html')).toHaveAttribute('dir', 'rtl');
  await page.getByRole('button', { name: ar.userMenu }).click();
  await page.getByRole('menuitem', { name: 'English' }).click();
  await expect(page.locator('html')).toHaveAttribute('lang', 'en');
});

test('unknown app URL shows not found inside the layout and links home', async ({ page }) => {
  const owner = membership('owner');
  await mockApi(page, { 'GET me': () => ({ status: 200, body: { data: me([owner], owner) } }) });
  await page.goto('/app/nested/missing/');
  await expect(page.getByRole('heading', { name: ar.notFound })).toBeVisible();
  await page.getByRole('main').getByRole('link', { name: ar.home, exact: true }).click();
  await expect(page).toHaveURL(/\/app\/$/);
  await expect(page.getByRole('heading', { name: ar.dashboard })).toBeVisible();
});

test('dictionaries have matching non-empty entries and build manifest resolves assets', async () => {
  expect(Object.keys(ar).sort()).toEqual(Object.keys(en).sort());
  for (const value of [...Object.values(ar), ...Object.values(en)]) expect(value.trim()).not.toBe('');
  const manifest = JSON.parse(await readFile(new URL('../../build/manifest.json', import.meta.url), 'utf8'));
  const entry = manifest['index.html'];
  expect(entry.isEntry).toBe(true);
  expect(entry.file).toMatch(/^assets\/.+\.js$/);
  expect(entry.css.length).toBeGreaterThan(0);
  for (const asset of [entry.file, ...entry.css]) {
    expect((await readFile(new URL(`../../build/${asset}`, import.meta.url))).length).toBeGreaterThan(0);
  }
  // The shell serves the font from assets/fonts; a copy in build/ would ship the font twice.
  expect(JSON.stringify(manifest)).not.toMatch(/\.(ttf|otf|woff2?)/);
});
