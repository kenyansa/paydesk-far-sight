import { api, ApiError, buildUrl, newIdempotencyKey, resolveApiBase, tokenStore } from './client';

const fetchMock = jest.fn();
globalThis.fetch = fetchMock as unknown as typeof fetch;

function respond(status: number, body: unknown) {
  fetchMock.mockResolvedValueOnce({ status, ok: status < 400, json: async () => body });
}

afterEach(async () => {
  fetchMock.mockReset();
  await tokenStore.clear();
});

describe('API base URL', () => {
  it('prefers EXPO_PUBLIC_API_URL, else the Expo dev host on port 8000', () => {
    expect(resolveApiBase('https://api.example.test/api/v1/', undefined)).toBe('https://api.example.test/api/v1');
    expect(resolveApiBase('', '192.168.1.20:8081')).toBe('http://192.168.1.20:8000/api/v1');
    expect(resolveApiBase('', '')).toBe('http://localhost:8000/api/v1');
  });

  it('uses the same site on web unless EXPO_PUBLIC_API_URL is set', () => {
    expect(resolveApiBase('', undefined, 'web')).toBe('/api/v1');
    expect(resolveApiBase('https://api.example.test/api/v1', undefined, 'web')).toBe(
      'https://api.example.test/api/v1',
    );
  });

  it('skips empty query values', () => {
    expect(buildUrl('/public/merchants', { q: 'mama mboga', page: undefined })).toBe(
      'http://192.168.1.20:8000/api/v1/public/merchants?q=mama%20mboga',
    );
  });
});

describe('api()', () => {
  it('sends the bearer token, language and Idempotency-Key', async () => {
    await tokenStore.set('tok-123');
    respond(202, { data: { id: 1 } });

    await api('/pay', { method: 'POST', body: { amount: 10 }, idempotencyKey: 'key-1' });

    const [, init] = fetchMock.mock.calls[0] as [string, RequestInit];
    expect(init.headers).toMatchObject({
      Authorization: 'Bearer tok-123',
      'Idempotency-Key': 'key-1',
      'Accept-Language': 'en',
      'Content-Type': 'application/json',
    });
    expect(init.body).toBe('{"amount":10}');
  });

  it('turns API errors into ApiError with the { message, code, errors } shape', async () => {
    respond(403, { message: 'Not active.', code: 'merchant_not_active' });
    const error = (await api('/pay', { method: 'POST' }).catch((e: unknown) => e)) as ApiError;
    expect(error).toBeInstanceOf(ApiError);
    expect(error.status).toBe(403);
    expect(error.code).toBe('merchant_not_active');
  });

  it('reports an unreachable API as network_error', async () => {
    fetchMock.mockRejectedValueOnce(new TypeError('Network request failed'));
    const error = (await api('/me').catch((e: unknown) => e)) as ApiError;
    expect(error.isNetworkError).toBe(true);
  });

  it('clears the saved token on 401', async () => {
    await tokenStore.set('expired');
    respond(401, { message: 'Unauthenticated.', code: 'unauthenticated' });
    await api('/me').catch(() => undefined);
    expect(tokenStore.get()).toBeNull();
  });

  it('makes a fresh idempotency key each time', () => {
    expect(newIdempotencyKey()).not.toBe(newIdempotencyKey());
  });
});
