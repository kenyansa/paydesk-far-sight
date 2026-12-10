/**
 * Typed fetch wrapper for the PayDesk API, the mobile twin of web/src/api/client.ts.
 *
 * - Base URL: EXPO_PUBLIC_API_URL, else on web the same site's /api/v1 (the
 *   browser build is served next to the API, see docker/render), else in
 *   development the machine running the Expo dev server on port 8000
 *   (docker compose), so Expo Go on the same Wi-Fi works with no setup.
 * - Sends the Sanctum bearer token (device keychain, or browser storage on web;
 *   see tokenStore).
 * - Every failure becomes an ApiError with the API's { message, code, errors }
 *   shape, or code `network_error` when the API could not be reached.
 * - A 401 on an authenticated request clears the token and tells the auth layer.
 */
import Constants from 'expo-constants';
import { randomUUID } from 'expo-crypto';
import * as SecureStore from 'expo-secure-store';
import { Platform } from 'react-native';
import type { ApiError as ApiErrorBody } from '@paydesk/shared';
import i18n from '@/i18n';

/** Resolve the API base URL once at start-up. */
export function resolveApiBase(
  configured: string | undefined = process.env.EXPO_PUBLIC_API_URL,
  hostUri: string | undefined = Constants.expoConfig?.hostUri,
  platform: string = Platform.OS,
): string {
  if (configured?.trim()) return configured.trim().replace(/\/+$/, '');
  // The browser build is served by the same site as the API.
  if (platform === 'web') return '/api/v1';
  // hostUri is "192.168.1.20:8081" while running under `expo start`.
  const host = hostUri?.split(':')[0];
  return `http://${host || 'localhost'}:8000/api/v1`;
}

export const API_BASE = resolveApiBase();

const TOKEN_KEY = 'paydesk.token';
/** On web: its own key, so it never clashes with the web portal's token on the same site. */
const WEB_TOKEN_KEY = 'paydesk.payer.token';

/**
 * Where the token persists: SecureStore (Keychain / Keystore) on a phone.
 * SecureStore has no web version, so the browser build uses localStorage,
 * the same place the web portal keeps its token.
 */
const persisted =
  Platform.OS === 'web'
    ? {
        get: async () => globalThis.localStorage?.getItem(WEB_TOKEN_KEY) ?? null,
        set: async (token: string) => globalThis.localStorage?.setItem(WEB_TOKEN_KEY, token),
        remove: async () => globalThis.localStorage?.removeItem(WEB_TOKEN_KEY),
      }
    : {
        get: () => SecureStore.getItemAsync(TOKEN_KEY),
        set: (token: string) => SecureStore.setItemAsync(TOKEN_KEY, token),
        remove: () => SecureStore.deleteItemAsync(TOKEN_KEY),
      };

/**
 * The bearer token: in memory for requests, persisted (see above) so the
 * payer stays signed in between launches.
 */
let memoryToken: string | null = null;

export const tokenStore = {
  get: (): string | null => memoryToken,
  /** Read the saved token at start-up. */
  load: async (): Promise<string | null> => {
    memoryToken = await persisted.get().catch(() => null);
    return memoryToken;
  },
  set: async (token: string): Promise<void> => {
    memoryToken = token;
    await persisted.set(token);
  },
  clear: async (): Promise<void> => {
    memoryToken = null;
    await persisted.remove().catch(() => undefined);
  },
};

export class ApiError extends Error {
  readonly status: number;
  readonly code: string;
  readonly errors: Record<string, string[]>;

  constructor(message: string, status: number, code: string, errors: Record<string, string[]> = {}) {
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

let unauthorizedHandler: (() => void) | null = null;

/** Called by AuthProvider: what to do when the API says the token is no longer valid. */
export function onUnauthorized(handler: (() => void) | null): void {
  unauthorizedHandler = handler;
}

export interface RequestOptions {
  method?: 'GET' | 'POST' | 'PATCH' | 'DELETE';
  body?: unknown;
  /** Query string parameters; undefined/empty values are skipped. */
  query?: Record<string, string | number | undefined | null>;
  /** Sent as the Idempotency-Key header (POST /pay). */
  idempotencyKey?: string;
  signal?: AbortSignal;
}

export function buildUrl(path: string, query?: RequestOptions['query']): string {
  const qs = Object.entries(query ?? {})
    .filter(([, v]) => v !== undefined && v !== null && v !== '')
    .map(([k, v]) => `${encodeURIComponent(k)}=${encodeURIComponent(String(v))}`)
    .join('&');
  return `${API_BASE}${path}${qs ? `?${qs}` : ''}`;
}

/** Give up on a request that hangs (slow or lost connection) after this long. */
const TIMEOUT_MS = 20_000;

export async function api<T>(path: string, options: RequestOptions = {}): Promise<T> {
  const { method = 'GET', body, query, idempotencyKey, signal } = options;
  const token = tokenStore.get();
  const headers: Record<string, string> = {
    Accept: 'application/json',
    // The API answers (messages, failure reasons) in the app's language.
    'Accept-Language': i18n.language === 'sw' ? 'sw' : 'en',
  };
  if (token) headers.Authorization = `Bearer ${token}`;
  if (idempotencyKey) headers['Idempotency-Key'] = idempotencyKey;
  if (body !== undefined) headers['Content-Type'] = 'application/json';

  const controller = new AbortController();
  const timer = setTimeout(() => controller.abort(), TIMEOUT_MS);
  signal?.addEventListener('abort', () => controller.abort());

  let response: Response;
  try {
    response = await fetch(buildUrl(path, query), {
      method,
      headers,
      body: body === undefined ? undefined : JSON.stringify(body),
      signal: controller.signal,
    });
  } catch (error) {
    // A caller's own cancellation (React Query) is not a network failure.
    if (signal?.aborted) throw error;
    throw new ApiError('Could not reach PayDesk.', 0, 'network_error');
  } finally {
    clearTimeout(timer);
  }

  if (response.status === 204) return undefined as T;

  const data: unknown = await response.json().catch(() => null);

  if (!response.ok) {
    const err = (data ?? {}) as Partial<ApiErrorBody>;
    if (response.status === 401 && token) {
      await tokenStore.clear();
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

/** A fresh Idempotency-Key (UUID v4) for one logical payment attempt. */
export function newIdempotencyKey(): string {
  return randomUUID();
}
