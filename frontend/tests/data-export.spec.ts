import { expect, test } from '@playwright/test';
import ar from '../src/locales/ar.json' with { type: 'json' };
import { me, membership, mockApi } from './support/api-mock';

const owner = membership('owner');

function ownerMe(access?: unknown) {
  const body = me([owner], owner);
  return { data: { ...body, current: { ...body.current, permissions: ['account.export'], access } } };
}

const ready = {
  id: '01EXP0RTAAAAAAAAAAAAAAAAAA', state: 'ready', include_documents: false, size_bytes: 20480,
  requested_at: '2026-12-17T10:00:00+00:00', expires_at: '2026-12-18T10:05:00+00:00',
};

test('the owner prepares an export with documents from Settings', async ({ page }) => {
  let items: unknown[] = [];
  const requests = await mockApi(page, {
    'GET me': () => ({ status: 200, body: ownerMe() }),
    'GET exports': () => ({ status: 200, body: { data: items } }),
    'POST exports': () => {
      items = [{ ...ready, id: '01EXP0RTBBBBBBBBBBBBBBBBBB', state: 'pending', include_documents: true, size_bytes: null,
        expires_at: null }];
      return { status: 202, body: { data: items[0] } };
    },
  });
  await page.goto('/app/settings');
  const card = page.getByTestId('export-card');
  await card.getByLabel(ar.exportIncludeDocuments).check();
  await card.getByRole('button', { name: ar.exportRequest }).click();
  await expect(card).toContainText(ar.exportStatePending);
  await expect(card.getByRole('button', { name: ar.exportRequest })).toBeDisabled();
  expect(requests.find((r) => r.key === 'POST exports')?.body).toEqual({ include_documents: true });
});

test('a blocked owner can still download a ready export', async ({ page }) => {
  await mockApi(page, {
    'GET me': () => ({
      status: 200,
      body: ownerMe({ mode: 'blocked', banner: { kind: 'blocked', ends_at: null, message: '' } }),
    }),
    'GET exports': () => ({ status: 200, body: { data: [ready] } }),
  });
  await page.goto('/app/units');
  await expect(page.getByRole('heading', { name: ar.accessBlockedTitle })).toBeVisible();
  await expect(page.getByText(ar.accessBlockedPurge)).toBeVisible();
  const card = page.getByTestId('export-card');
  await expect(card).toContainText('20 KB');
  await expect(card.getByRole('button', { name: ar.exportDownload })).toBeVisible();
});
