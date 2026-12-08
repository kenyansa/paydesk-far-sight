import { api, ApiError, buildUrl, newIdempotencyKey, onUnauthorized, tokenStore } from './client';

function respond(status: number, body: unknown) {
  globalThis.fetch = jest.fn().mockResolvedValue({
    status,
    ok: status >= 200 && status < 300,
    json: () => Promise.resolve(body),
  }) as unknown as typeof fetch;
}

describe('api client', () => {
  afterEach(() => {
    localStorage.clear();
    onUnauthorized(null);
  });

  it('builds URLs under /api/v1 and skips empty query values', () => {
    expect(buildUrl('/payments', { status: 'success', q: '', page: 2, from: undefined })).toBe(
      '/api/v1/payments?status=success&page=2',
    );
  });

  it('sends the bearer token and Idempotency-Key', async () => {
    tokenStore.set('tok');
    respond(201, { data: { id: 1 } });
    await api('/payments', { method: 'POST', body: { amount: 10 }, idempotencyKey: 'key-1' });
    const [, init] = (globalThis.fetch as jest.Mock).mock.calls[0];
    expect(init.headers).toMatchObject({
      Authorization: 'Bearer tok',
      'Idempotency-Key': 'key-1',
      'Content-Type': 'application/json',
    });
    expect(init.body).toBe('{"amount":10}');
  });

  it('turns the API error shape into an ApiError', async () => {
    respond(422, {
      message: 'Invalid.',
      code: 'validation_failed',
      errors: { amount: ['Too big.'] },
    });
    const error = await api('/payments').catch((e: unknown) => e);
    expect(error).toBeInstanceOf(ApiError);
    expect(error).toMatchObject({ status: 422, code: 'validation_failed', message: 'Invalid.' });
    expect((error as ApiError).fieldError('amount')).toBe('Too big.');
  });

  it('reports network failures as network_error', async () => {
    globalThis.fetch = jest
      .fn()
      .mockRejectedValue(new TypeError('Failed to fetch')) as unknown as typeof fetch;
    const error = (await api('/me').catch((e: unknown) => e)) as ApiError;
    expect(error.isNetworkError).toBe(true);
    expect(error.status).toBe(0);
  });

  it('clears the token and notifies on 401', async () => {
    tokenStore.set('expired');
    const handler = jest.fn();
    onUnauthorized(handler);
    respond(401, { message: 'Unauthenticated.', code: 'unauthenticated' });
    await expect(api('/me')).rejects.toBeInstanceOf(ApiError);
    expect(tokenStore.get()).toBeNull();
    expect(handler).toHaveBeenCalledTimes(1);
  });
});

describe('newIdempotencyKey', () => {
  it('makes a v4 UUID even without crypto.randomUUID (insecure http context)', () => {
    const original = crypto.randomUUID;
    Object.defineProperty(crypto, 'randomUUID', { value: undefined, configurable: true });
    try {
      const key = newIdempotencyKey();
      expect(key).toMatch(/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/);
      expect(newIdempotencyKey()).not.toBe(key);
    } finally {
      Object.defineProperty(crypto, 'randomUUID', { value: original, configurable: true });
    }
  });
});
