import { expect, test } from '@playwright/test';
import ar from '../src/locales/ar.json' with { type: 'json' };
import { error, me, membership, mockApi } from './support/api-mock';

const manager = membership('manager');
const ID = '01RENTERAAAAAAAAAAAAAAAAAA';
const renter = (over: Record<string, unknown> = {}) => ({
  id: ID,
  party_type: 'individual',
  full_name: 'منى حسن',
  mobile: '+201001234567',
  email: null,
  employer: null,
  emergency_contact: null,
  id_number_last4: null,
  portal: 'none',
  archived_at: null,
  created_at: '2026-12-14T10:00:00+00:00',
  updated_at: '2026-12-14T10:00:00+00:00',
  ...over,
});

test('staff search and filter the renters list', async ({ page }) => {
  const queries: Record<string, string>[] = [];
  await mockApi(page, {
    'GET me': () => ({ status: 200, body: { data: me([manager], manager) } }),
    'GET renters': (request) => {
      const query = new URL(request.url()).searchParams;
      queries.push(Object.fromEntries(query));
      const rows = query.get('party_type') === 'company' ? [renter({ full_name: 'شركة الأمل', party_type: 'company' })] : [renter()];
      return { status: 200, body: { data: rows, meta: { page: 1, per_page: 25, total: rows.length } } };
    },
  });
  await page.goto('/app/');
  await page.getByRole('navigation', { name: ar.mainNav }).getByRole('link', { name: ar.renters }).click();
  await expect(page.getByRole('heading', { name: ar.renters })).toBeVisible();
  await expect(page.getByRole('link', { name: /منى حسن/ })).toContainText(ar.partyIndividual);

  await page.getByLabel(ar.partyType).selectOption('company');
  await expect(page.getByRole('link', { name: /شركة الأمل/ })).toBeVisible();
  await page.getByLabel(ar.searchRenters).fill('الأمل');
  await page.getByRole('button', { name: ar.search }).click();
  await expect(page).toHaveURL(/q=/);
  // The address change lands in a transition, so click and then wait for the box to follow.
  await page.getByLabel(ar.showArchivedRenters).click();
  await expect(page.getByLabel(ar.showArchivedRenters)).toBeChecked();
  expect(queries[0]).toEqual({ page: '1', per_page: '25' });
  await expect.poll(() => queries.at(-1)).toEqual({ party_type: 'company', archived: '1', q: 'الأمل', page: '1', per_page: '25' });
});

test('staff add a renter, reveal the id and send a portal invite', async ({ page }) => {
  let current = renter();
  let reveals = 0;
  const requests = await mockApi(page, {
    'GET me': () => ({ status: 200, body: { data: me([manager], manager) } }),
    'GET renters': () => ({ status: 200, body: { data: [], meta: { page: 1, per_page: 25, total: 0 } } }),
    'POST renters': (request) => {
      const body = request.postDataJSON();
      if (body.mobile === '0100') {
        return { status: 400, body: error('validation_failed', 'x', 'r', { fields: { mobile: 'invalid' } }) };
      }
      current = renter({ ...body, id_number: undefined, id_number_last4: body.id_number ? String(body.id_number).slice(-4) : null });
      return { status: 201, body: { data: current } };
    },
    [`GET renters/${ID}`]: () => ({ status: 200, body: { data: current } }),
    [`POST renters/${ID}/reveal-id`]: () => {
      reveals += 1;
      return { status: 200, body: { data: { id_number: '29001011234567' } } };
    },
    [`POST renters/${ID}/invite`]: () => {
      current = renter({ ...current, portal: 'invited' });
      return { status: 201, body: { data: { id: '01INVITEAAAAAAAAAAAAAAAAAA', token: 'tok-123', expires_at: '2026-12-21T10:00:00+00:00' } } };
    },
  });
  await page.goto('/app/renters');
  await expect(page.getByText(ar.noRenters)).toBeVisible();
  await page.getByRole('link', { name: ar.addRenter }).click();
  await page.getByLabel(ar.renterName).fill('منى حسن');
  await page.locator('#renter-mobile').fill('0100');
  await page.getByRole('button', { name: ar.renterExtras }).click();
  await page.getByLabel(ar.idNumber).fill('29001011234567');
  await page.getByRole('button', { name: ar.addRenter }).click();
  await expect(page.locator('#renter-mobile')).toHaveAttribute('aria-invalid', 'true');
  await expect(page.getByText(ar.fieldInvalid)).toBeVisible();

  await page.locator('#renter-mobile').fill('+201001234567');
  await page.getByRole('button', { name: ar.addRenter }).click();
  await expect(page.getByRole('heading', { name: 'منى حسن' })).toBeVisible();
  const created = requests.filter((r) => r.key === 'POST renters').at(-1)?.body as Record<string, unknown>;
  expect(created).toMatchObject({ full_name: 'منى حسن', mobile: '+201001234567', id_number: '29001011234567' });

  await expect(page.getByText('•••• 4567')).toBeVisible();
  await expect(page.getByText('29001011234567')).toHaveCount(0);
  await page.getByRole('button', { name: ar.revealId }).click();
  await expect(page.getByText('29001011234567')).toBeVisible();
  await page.getByRole('button', { name: ar.hideId }).click();
  await expect(page.getByText('•••• 4567')).toBeVisible();
  expect(reveals).toBe(1);

  await expect(page.getByText(ar.portalNone)).toBeVisible();
  await page.getByRole('button', { name: ar.createInvite }).click();
  await expect(page.getByLabel(ar.inviteLink)).toHaveValue(/\/app\/invite#tok-123$/);
  await expect(page.getByText(ar.portalInvited)).toBeVisible();
});

test('staff see why an archive was refused, and the renter without contacts cannot be invited', async ({ page }) => {
  const current = renter({ mobile: null });
  await mockApi(page, {
    'GET me': () => ({ status: 200, body: { data: me([manager], manager) } }),
    [`GET renters/${ID}`]: () => ({ status: 200, body: { data: current } }),
    [`POST renters/${ID}/archive`]: () => ({
      status: 422,
      body: error('renter_has_active_contract', 'لا يمكن أرشفة مستأجر عليه عقد ساري.'),
    }),
  });
  await page.goto(`/app/renters/${ID}`);
  await expect(page.getByText(ar.inviteNeedsContact)).toBeVisible();
  await expect(page.getByRole('button', { name: ar.createInvite })).toHaveCount(0);
  await page.getByRole('button', { name: ar.archive }).click();
  await page.getByRole('alertdialog', { name: ar.archiveRenterTitle }).getByRole('button', { name: ar.archive }).click();
  await expect(page.getByRole('listitem').filter({ hasText: 'لا يمكن أرشفة مستأجر عليه عقد ساري.' })).toBeVisible();
  await expect(page.getByRole('button', { name: ar.restore })).toHaveCount(0);
});

test('the extra renter details open by themselves when one of them is refused', async ({ page }) => {
  await mockApi(page, {
    'GET me': () => ({ status: 200, body: { data: me([manager], manager) } }),
    'GET renters': () => ({ status: 200, body: { data: [], meta: { page: 1, per_page: 25, total: 0 } } }),
    'POST renters': () => ({ status: 400, body: error('validation_failed', 'x', 'r', { fields: { id_number: 'invalid' } }) }),
  });
  await page.goto('/app/renters/new');
  const extras = page.getByRole('button', { name: ar.renterExtras });
  await expect(extras).toHaveAttribute('aria-expanded', 'false');
  await page.getByLabel(ar.renterName).fill('منى حسن');
  await page.getByRole('button', { name: ar.addRenter }).click();
  await expect(extras).toHaveAttribute('aria-expanded', 'true');
  await expect(page.getByLabel(ar.idNumber)).toHaveAttribute('aria-invalid', 'true');
});
