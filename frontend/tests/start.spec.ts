import { expect, test } from '@playwright/test';
import ar from '../src/locales/ar.json' with { type: 'json' };
import { error, me, membership, mockApi } from './support/api-mock';

const owner = membership('owner');
const renter = membership('renter');
const mock = (role: typeof owner) => ({ 'GET me': () => ({ status: 200, body: { data: me([role], role) } }) });

test('a renter does not download the staff pages, and sign-in downloads neither', async ({ page }) => {
  const files: string[] = [];
  page.on('request', (request) => files.push(request.url()));
  // Someone signed in is taken from the sign-in page to their own area, so the first visit has to be a stranger's.
  let signedIn = false;
  await mockApi(page, {
    'GET me': () =>
      signedIn
        ? { status: 200, body: { data: me([renter], renter) } }
        : { status: 401, body: error('not_authenticated', 'x') },
  });
  await page.goto('/app/login');
  await expect(page.getByRole('heading', { name: ar.signInTitle })).toBeVisible();
  expect(files.filter((url) => url.includes('Area-'))).toEqual([]);

  signedIn = true;
  await page.goto('/app/payments');
  await expect(page.getByRole('navigation').first()).toBeVisible();
  expect(files.some((url) => url.includes('RenterArea-'))).toBe(true);
  expect(files.some((url) => url.includes('StaffArea-'))).toBe(false);
});

test('a page left open over an update loads the new files by itself', async ({ page }) => {
  let missing = 1;
  await page.route('**/StaffArea-*.js', (route) => (missing-- > 0 ? route.fulfill({ status: 404 }) : route.continue()));
  await mockApi(page, mock(owner));
  await page.goto('/app/settings');
  await expect(page.getByRole('heading', { name: ar.settings })).toBeVisible();
  expect(missing).toBeLessThan(1);
});

test('a page that cannot be shown says so and can be loaded again', async ({ page }) => {
  let broken = true;
  await page.route('**/StaffArea-*.js', (route) => (broken ? route.fulfill({ status: 404 }) : route.continue()));
  await mockApi(page, mock(owner));
  await page.goto('/app/settings');
  await expect(page.getByRole('heading', { name: ar.crashTitle })).toBeVisible();
  broken = false;
  await page.getByRole('button', { name: ar.reload }).click();
  await expect(page.getByRole('heading', { name: ar.settings })).toBeVisible();
});
