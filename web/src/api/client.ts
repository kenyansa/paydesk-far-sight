/**
 * Typed fetch wrapper for the PayDesk API (/api/v1, proxied by Vite).
 *
 * - Sends the Sanctum bearer token from tokenStore.
 * - Every failure becomes an ApiError carrying the API's { message, code, errors }
 *   shape, or code `network_error` when the API could not be reached.
 * - A 401 on an authenticated request clears the token and notifies the auth
 *   layer (session expired).
 */
import type { ApiError as ApiErrorBody } from '@paydesk/shared';

export const API_BASE = '/api/v1';

const TOKEN_KEY = 'paydesk.token';

/** Where the bearer token lives between page loads. */
export const tokenStore = {
  get: (): string | null => localStorage.getItem(TOKEN_KEY),
  set: (token: string): void => localStorage.setItem(TOKEN_KEY, token),
  clear: (): void => localStorage.removeItem(TOKEN_KEY),
};

export class ApiError extends Error {
  readonly status: number;
  readonly code: string;
  readonly errors: Record<string, string[]>;

  constructor(
    message: string,
    status: number,
    code: string,
    errors: Record<string, string[]> = {},
  ) {
    super(message);
    this.name = 'ApiError';
    this.status = status;
    this.code = code;
    this.errors = errors;
  }

  get isNetworkError(): boolean {
    return this.code === 'network_error';
  }

  /** First message for a field, for forms. */
  fieldError(field: string): string | undefined {
    return this.errors[field]?.[0];
  }
}

/** The portal's current language (set on <html lang> by i18n), so API messages match it. */
function uiLanguage(): string {
  return typeof document !== 'undefined' && document.documentElement.lang === 'sw' ? 'sw' : 'en';
}

let unauthorizedHandler: (() => void) | null = null;

/** Called by AuthProvider: what to do when the API says the token is no longer valid. */
export function onUnauthorized(handler: (() => void) | null): void {
  unauthorizedHandler = handler;
}

export interface RequestOptions {
  method?: 'GET' | 'POST' | 'PATCH' | 'PUT' | 'DELETE';
  /** JSON body, or FormData for uploads. */
  body?: unknown;
  /** Query string parameters; undefined/empty values are skipped. */
  query?: Record<string, string | number | undefined | null>;
  /** Sent as the Idempotency-Key header (payments). */
  idempotencyKey?: string;
  signal?: AbortSignal;
}

export function buildUrl(path: string, query?: RequestOptions['query']): string {
  const params = new URLSearchParams();
  for (const [key, value] of Object.entries(query ?? {})) {
    if (value !== undefined && value !== null && value !== '') params.set(key, String(value));
  }
  const qs = params.toString();
  return `${API_BASE}${path}${qs ? `?${qs}` : ''}`;
}

export async function api<T>(path: string, options: RequestOptions = {}): Promise<T> {
  const { method = 'GET', body, query, idempotencyKey, signal } = options;
  const token = tokenStore.get();
  const headers: Record<string, string> = {
    Accept: 'application/json',
    'Accept-Language': uiLanguage(),
  };

  if (token) headers.Authorization = `Bearer ${token}`;
  if (idempotencyKey) headers['Idempotency-Key'] = idempotencyKey;

  let payload: BodyInit | undefined;
  if (body instanceof FormData) {
    payload = body; // the browser sets the multipart boundary
  } else if (body !== undefined) {
    headers['Content-Type'] = 'application/json';
    payload = JSON.stringify(body);
  }

  let response: Response;
  try {
    response = await fetch(buildUrl(path, query), { method, headers, body: payload, signal });
  } catch (error) {
    if (error instanceof DOMException && error.name === 'AbortError') throw error;
    throw new ApiError('Could not reach PayDesk.', 0, 'network_error');
  }

  if (response.status === 204) return undefined as T;

  const data: unknown = await response.json().catch(() => null);

  if (!response.ok) {
    const err = (data ?? {}) as Partial<ApiErrorBody>;
    if (response.status === 401 && token) {
      tokenStore.clear();
      unauthorizedHandler?.();
    }
    throw new ApiError(
      err.message ?? `Request failed (${response.status}).`,
      response.status,
      err.code ?? 'http_error',
      err.errors ?? {},
    );
  }

  return data as T;
}

/**
 * Download a file the API streams (CSV exports). Uses fetch rather than a
 * plain link so the bearer token is sent; the browser then saves the blob
 * under the filename from Content-Disposition.
 */
export async function downloadFile(path: string, query?: RequestOptions['query']): Promise<void> {
  const token = tokenStore.get();
  let response: Response;
  try {
    response = await fetch(buildUrl(path, query), {
      headers: {
        Accept: 'text/csv, application/json',
        'Accept-Language': uiLanguage(),
        ...(token ? { Authorization: `Bearer ${token}` } : {}),
      },
    });
  } catch {
    throw new ApiError('Could not reach PayDesk.', 0, 'network_error');
  }

  if (!response.ok) {
    const err = ((await response.json().catch(() => null)) ?? {}) as Partial<ApiErrorBody>;
    if (response.status === 401 && token) {
      tokenStore.clear();
      unauthorizedHandler?.();
    }
    throw new ApiError(
      err.message ?? `Download failed (${response.status}).`,
      response.status,
      err.code ?? 'http_error',
    );
  }

  const disposition = response.headers.get('Content-Disposition') ?? '';
  const filename = /filename="?([^";]+)"?/.exec(disposition)?.[1] ?? 'paydesk-export.csv';
  const url = URL.createObjectURL(await response.blob());
  const link = document.createElement('a');
  link.href = url;
  link.download = filename;
  document.body.append(link);
  link.click();
  link.remove();
  URL.revokeObjectURL(url);
}

/**
 * A fresh Idempotency-Key (UUID v4) for one logical payment request.
 * crypto.randomUUID only exists in secure contexts (HTTPS or localhost), so
 * the portal opened over plain http on a LAN address (a phone during the demo)
 * builds the UUID from getRandomValues, which is available everywhere.
 */
export function newIdempotencyKey(): string {
  if (typeof crypto.randomUUID === 'function') return crypto.randomUUID();
  const bytes = crypto.getRandomValues(new Uint8Array(16));
  bytes[6] = (bytes[6]! & 0x0f) | 0x40; // version 4
  bytes[8] = (bytes[8]! & 0x3f) | 0x80; // RFC 4122 variant
  const hex = Array.from(bytes, (b) => b.toString(16).padStart(2, '0')).join('');
  return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`;
}
