import { boot } from './boot';

const ACCOUNT_KEY = 'rm.account';

export class ApiError extends Error {
  constructor(
    public readonly status: number,
    public readonly code: string,
    message: string,
    public readonly requestId: string | null,
    public readonly details: Record<string, unknown> = {},
  ) {
    super(message);
  }
}

let nonce = boot.nonce;
let account: string | null = readAccount();

function readAccount(): string | null {
  try {
    return window.localStorage.getItem(ACCOUNT_KEY);
  } catch {
    return null;
  }
}

export function setNonce(value: string): void {
  nonce = value;
}

export function currentAccount(): string | null {
  return account;
}

/** The account sent as X-RM-Account; the server still checks membership on every request. */
export function setAccount(value: string | null): void {
  account = value;
  try {
    if (value === null) window.localStorage.removeItem(ACCOUNT_KEY);
    else window.localStorage.setItem(ACCOUNT_KEY, value);
  } catch {
    // Private browsing: the choice lasts for this page only.
  }
}

async function refreshNonce(): Promise<boolean> {
  const response = await fetch(boot.nonceUrl, { credentials: 'same-origin' });
  if (!response.ok) return false;
  const body = (await response.json().catch(() => null)) as { success?: boolean; data?: { nonce?: unknown } } | null;
  if (body?.success && typeof body.data?.nonce === 'string') {
    nonce = body.data.nonce;
    return true;
  }
  return false;
}

type ErrorBody = {
  code?: string;
  message?: string;
  error?: { code?: string; message?: string; request_id?: string; details?: Record<string, unknown> };
};

export async function api<T>(method: string, path: string, body?: unknown, retry = true): Promise<T> {
  const headers: Record<string, string> = { Accept: 'application/json' };
  if (nonce) headers['X-WP-Nonce'] = nonce;
  if (account) headers['X-RM-Account'] = account;
  if (body !== undefined) headers['Content-Type'] = 'application/json';
  const response = await fetch(boot.restRoot + path.replace(/^\//, ''), {
    method,
    headers,
    credentials: 'same-origin',
    body: body === undefined ? undefined : JSON.stringify(body),
  });
  if (response.status === 204) return undefined as T;
  const payload = (await response.json().catch(() => null)) as (ErrorBody & { data?: unknown }) | null;
  if (!response.ok) {
    const error = payload?.error;
    const code = error?.code ?? payload?.code ?? 'internal_error';
    // WordPress rejects a stale cookie nonce before our code runs; fetch a fresh one and try once more.
    if (code === 'rest_cookie_invalid_nonce' && retry && (await refreshNonce())) {
      return api<T>(method, path, body, false);
    }
    throw new ApiError(
      response.status,
      code,
      error?.message ?? payload?.message ?? '',
      error?.request_id ?? null,
      error?.details ?? {},
    );
  }
  return (payload && 'data' in payload ? payload.data : payload) as T;
}
