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

export type PageMeta = { page: number; per_page: number; total: number };

/** Joins the REST root and a path that may carry a query; plain permalinks put the route in ?rest_route=. */
export function restUrl(path: string): string {
  const clean = path.replace(/^\//, '');
  return boot.restRoot + (boot.restRoot.includes('?') ? clean.replace('?', '&') : clean);
}

export async function api<T>(method: string, path: string, body?: unknown, retry = true): Promise<T> {
  return (await request<T>(method, path, body, retry)).data;
}

/**
 * A financial write: sends a fresh Idempotency-Key, and the same key again on the nonce retry, so the server runs
 * it once even when the request is repeated.
 */
export async function apiOnce<T>(method: string, path: string, body?: unknown, key = newKey()): Promise<T> {
  return (await request<T>(method, path, body, true, key)).data;
}

/** A fresh Idempotency-Key; a form keeps one per submission so a repeated submit is run once. */
export function newKey(): string {
  if (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function') return crypto.randomUUID();
  const bytes = new Uint8Array(16);
  crypto.getRandomValues(bytes);
  return Array.from(bytes, (byte) => byte.toString(16).padStart(2, '0')).join('');
}

/**
 * Uploads one file as multipart `file` (a payment proof, or a document with a `type` field). The browser sets the
 * multipart boundary, so no Content-Type header is sent; a stale nonce is refreshed and the upload tried once more.
 */
export async function apiUpload<T>(path: string, file: File, fields: Record<string, string> = {}, retry = true): Promise<T> {
  const headers: Record<string, string> = { Accept: 'application/json' };
  if (nonce) headers['X-WP-Nonce'] = nonce;
  if (account) headers['X-RM-Account'] = account;
  const body = new FormData();
  for (const [name, value] of Object.entries(fields)) body.append(name, value);
  body.append('file', file, file.name);
  const response = await fetch(restUrl(path), { method: 'POST', headers, credentials: 'same-origin', body });
  const payload = (await response.json().catch(() => null)) as (ErrorBody & { data?: unknown }) | null;
  if (!response.ok) {
    const error = payload?.error;
    const code = error?.code ?? payload?.code ?? 'internal_error';
    if (code === 'rest_cookie_invalid_nonce' && retry && (await refreshNonce())) return apiUpload<T>(path, file, fields, false);
    throw new ApiError(response.status, code, error?.message ?? payload?.message ?? '', error?.request_id ?? null, error?.details ?? {});
  }
  return (payload && 'data' in payload ? payload.data : payload) as T;
}

/** A list endpoint's page and its {page, per_page, total}. */
export async function apiPage<T>(path: string): Promise<{ data: T[]; meta: PageMeta }> {
  const { data, meta } = await request<T[]>('GET', path);
  return { data, meta: meta as PageMeta };
}

/**
 * Downloads a file endpoint (a GET that answers a stream) and hands it to the browser as a save, named as the
 * server's Content-Disposition says or $fallback. Errors arrive as JSON and throw ApiError like any other call.
 */
/** A file endpoint (a GET that answers a stream); errors arrive as JSON and throw ApiError like any other call. */
async function fetchFile(path: string, retry = true): Promise<Response> {
  const headers: Record<string, string> = { Accept: 'application/octet-stream, application/json' };
  if (nonce) headers['X-WP-Nonce'] = nonce;
  if (account) headers['X-RM-Account'] = account;
  const response = await fetch(restUrl(path), { method: 'GET', headers, credentials: 'same-origin' });
  if (!response.ok) {
    const payload = (await response.json().catch(() => null)) as ErrorBody | null;
    const error = payload?.error;
    const code = error?.code ?? payload?.code ?? 'internal_error';
    if (code === 'rest_cookie_invalid_nonce' && retry && (await refreshNonce())) return fetchFile(path, false);
    throw new ApiError(response.status, code, error?.message ?? payload?.message ?? '', error?.request_id ?? null, error?.details ?? {});
  }
  return response;
}

/** A file endpoint's bytes, to show in the page (a proof picture). */
export async function apiBlob(path: string): Promise<Blob> {
  return (await fetchFile(path)).blob();
}

/**
 * Downloads a file endpoint and hands it to the browser as a save, named as the server's Content-Disposition says
 * or $fallback.
 */
export async function apiDownload(path: string, fallback: string): Promise<void> {
  const response = await fetchFile(path);
  const blob = await response.blob();
  const url = URL.createObjectURL(blob);
  const link = document.createElement('a');
  link.href = url;
  link.download = fileName(response.headers.get('Content-Disposition')) ?? fallback;
  document.body.append(link);
  link.click();
  link.remove();
  setTimeout(() => URL.revokeObjectURL(url), 1000);
}

function fileName(disposition: string | null): string | null {
  if (!disposition) return null;
  const encoded = /filename\*=UTF-8''([^;]+)/i.exec(disposition);
  if (encoded) {
    try {
      return decodeURIComponent(encoded[1]);
    } catch {
      // Fall through to the plain name.
    }
  }
  const plain = /filename="([^"]+)"/i.exec(disposition);
  return plain ? plain[1] : null;
}

async function request<T>(
  method: string,
  path: string,
  body?: unknown,
  retry = true,
  key?: string,
): Promise<{ data: T; meta?: unknown }> {
  const headers: Record<string, string> = { Accept: 'application/json' };
  if (nonce) headers['X-WP-Nonce'] = nonce;
  if (key) headers['Idempotency-Key'] = key;
  if (account) headers['X-RM-Account'] = account;
  if (body !== undefined) headers['Content-Type'] = 'application/json';
  const response = await fetch(restUrl(path), {
    method,
    headers,
    credentials: 'same-origin',
    body: body === undefined ? undefined : JSON.stringify(body),
  });
  if (response.status === 204) return { data: undefined as T };
  const payload = (await response.json().catch(() => null)) as (ErrorBody & { data?: unknown; meta?: unknown }) | null;
  if (!response.ok) {
    const error = payload?.error;
    const code = error?.code ?? payload?.code ?? 'internal_error';
    // WordPress rejects a stale cookie nonce before our code runs; fetch a fresh one and try once more.
    if (code === 'rest_cookie_invalid_nonce' && retry && (await refreshNonce())) {
      return request<T>(method, path, body, false, key);
    }
    throw new ApiError(
      response.status,
      code,
      error?.message ?? payload?.message ?? '',
      error?.request_id ?? null,
      error?.details ?? {},
    );
  }
  return payload && 'data' in payload ? { data: payload.data as T, meta: payload.meta } : { data: payload as T };
}
