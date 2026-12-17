import { expect, test } from '@playwright/test';
import ar from '../src/locales/ar.json' with { type: 'json' };
import { me, membership, mockApi, SETTINGS } from './support/api-mock';

const owner = membership('owner');

function ownerWithSupport() {
  const body = me([owner], owner);
  return { data: { ...body, current: { ...body.current, permissions: ['account.support.approve'] } } };
}

test('the owner approves a support request and can revoke it', async ({ page }) => {
  let state = 'pending';
  const requests = await mockApi(page, {
    'GET me': () => ({ status: 200, body: ownerWithSupport() }),
    'GET settings': () => ({ status: 200, body: { data: SETTINGS } }),
    'GET support-grants': () => ({
      status: 200,
      body: {
        data: [{
          id: '01SUPP0RTGRANTAAAAAAAAAAAA', scope: 'read_only', hours: 24, reason: 'تذكرة 512: الإيصالات',
          state, requested_by: 'Platform Admin', requested_at: '2026-12-17T10:00:00+00:00',
          expires_at: state === 'active' ? '2026-12-18T10:00:00+00:00' : null,
        }],
      },
    }),
    'POST support-grants/01SUPP0RTGRANTAAAAAAAAAAAA/approve': () => {
      state = 'active';
      return { status: 204 };
    },
    'POST support-grants/01SUPP0RTGRANTAAAAAAAAAAAA/revoke': () => {
      state = 'revoked';
      return { status: 204 };
    },
  });
  await page.goto('/app/settings');
  const card = page.getByTestId('support-card');
  await expect(card).toContainText('تذكرة 512: الإيصالات');
  await expect(card).toContainText(ar.supportStatePending);
  await card.getByRole('button', { name: ar.supportApprove }).click();
  await expect(card.getByRole('button', { name: ar.supportRevoke })).toBeVisible();
  await card.getByRole('button', { name: ar.supportRevoke }).click();
  await page.getByRole('alertdialog').getByRole('button', { name: ar.supportRevoke }).click();
  await expect(card).toContainText(ar.supportStateRevoked);
  expect(requests.map((r) => r.key)).toContain('POST support-grants/01SUPP0RTGRANTAAAAAAAAAAAA/revoke');
});

test('support mode shows a permanent banner', async ({ page }) => {
  const manager = { ...membership('manager'), role: 'support' as const };
  const body = me([manager as never], membership('manager'));
  await mockApi(page, {
    'GET me': () => ({
      status: 200,
      body: {
        data: {
          ...body,
          current: { ...body.current, support: { scope: 'read_only', expires_at: '2026-12-18 10:00:00' } },
        },
      },
    }),
  });
  await page.goto('/app/');
  await expect(page.getByTestId('support-banner')).toContainText(ar.supportBannerReadOnly.split('{date}')[0].trim());
});
