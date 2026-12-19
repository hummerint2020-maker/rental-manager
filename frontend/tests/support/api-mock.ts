import type { Page, Request } from '@playwright/test';

export type Role = 'owner' | 'manager' | 'accountant' | 'renter';
type Membership = { id: string; role: Role; account: { id: string; name: string } };

export const ACCOUNT_A = '01JAAAAAAAAAAAAAAAAAAAAAAA';
export const ACCOUNT_B = '01JBBBBBBBBBBBBBBBBBBBBBBB';

export function membership(role: Role, accountId = ACCOUNT_A, name = 'عقارات النيل'): Membership {
  return { id: `M${accountId.slice(1)}`, role, account: { id: accountId, name } };
}

export function me(memberships: Membership[], current: Membership | null, locale = 'ar') {
  return {
    user: { display_name: 'أحمد', email: 'owner@example.test' },
    memberships,
    current: current && {
      account_id: current.account.id,
      role: current.role,
      permissions: {
        owner: [
          'account.settings.manage', 'account.users.manage', 'units.view', 'units.manage',
          'renters.view', 'renters.manage', 'renters.sensitive.view', 'contracts.view', 'contracts.manage',
          'charges.view', 'charges.manage', 'payments.view', 'payments.approve', 'payments.reverse', 'receipts.view',
          'documents.view', 'documents.manage', 'deposits.view', 'deposits.manage', 'expenses.view', 'expenses.manage',
          'maintenance.view', 'maintenance.create', 'maintenance.manage', 'notifications.view', 'activity.view',
        ],
        manager: [
          'units.view', 'units.manage', 'renters.view', 'renters.manage', 'renters.sensitive.view', 'contracts.view',
          'contracts.manage', 'charges.view', 'charges.manage', 'payments.view', 'payments.approve', 'receipts.view',
          'documents.view', 'documents.manage', 'deposits.view', 'deposits.manage', 'expenses.view', 'expenses.manage',
          'maintenance.view', 'maintenance.create', 'maintenance.manage', 'notifications.view', 'activity.view',
        ],
        accountant: [
          'units.view', 'renters.view', 'contracts.view', 'charges.view', 'payments.view', 'receipts.view',
          'documents.view', 'deposits.view', 'expenses.view', 'reports.view',
        ],
        renter: ['units.view', 'renters.view', 'renters.sensitive.view', 'contracts.view', 'charges.view', 'payments.view',
          'receipts.view', 'payments.submit', 'documents.view', 'maintenance.view', 'maintenance.create',
          'notifications.view'],
      }[current.role],
      locale,
      currency: 'EGP',
    },
  };
}

export function error(code: string, message: string, requestId = 'req-test', details: Record<string, unknown> = {}) {
  return { error: { code, message, details, request_id: requestId } };
}

type Handler = (request: Request) => { status: number; body?: unknown } | undefined;

/** Answers the SPA's REST calls; `requests` records each one with its headers for assertions. */
export async function mockApi(page: Page, handlers: Record<string, Handler>) {
  const requests: { key: string; headers: Record<string, string>; body: unknown }[] = [];
  await page.route('**/wp-json/rental-manager/v1/**', async (route) => {
    const request = route.request();
    const path = new URL(request.url()).pathname.replace(/^.*\/rental-manager\/v1\//, '');
    const key = `${request.method()} ${path}`;
    if (key === 'GET notifications/unread-count' && !handlers[key]) {
      // The header bell asks on every page; tests that do not care get an empty bell and no recorded call.
      return route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ data: { count: 0 } }) });
    }
    let body: unknown = null;
    try {
      body = request.postDataJSON();
    } catch {
      // A multipart upload is not JSON; tests read it through `headers` and the handler's request.
      body = request.postData();
    }
    requests.push({ key, headers: request.headers(), body });
    const answer = handlers[key]?.(request) ?? { status: 404, body: error('rest_no_route', 'No route') };
    if (answer.status === 204) return route.fulfill({ status: 204 });
    await route.fulfill({ status: answer.status, contentType: 'application/json', body: JSON.stringify(answer.body) });
  });
  return requests;
}

export const SETTINGS = {
  timezone: 'Africa/Cairo',
  currency: 'EGP',
  locale: 'ar',
  receipt_prefix: 'RCPT-',
  display_name: null,
  rounding_mode: 'half_up',
  rounding_unit: 100,
  default_grace_days: 0,
};
