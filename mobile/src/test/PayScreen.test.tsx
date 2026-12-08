/**
 * Pay screen: validation, and the Idempotency-Key rule. Tapping Pay again
 * after a network failure must resend the same key (one payment, one
 * prompt); editing the form starts a new attempt with a new key.
 */
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { fireEvent, render, screen, waitFor } from '@testing-library/react-native';
import { router } from 'expo-router';
import PayScreen from '@/app/(tabs)/index';

jest.mock('expo-router', () => ({ router: { push: jest.fn() } }));
jest.mock('@/auth/AuthProvider', () => ({
  useAuth: () => ({
    status: 'signedIn',
    profile: { user: { phone: '254712345678', locale: 'en' }, merchant: null },
    setProfile: jest.fn(),
  }),
}));
jest.mock('@/api/queryClient', () => {
  const { QueryClient: Client } = jest.requireActual('@tanstack/react-query');
  return {
    queryClient: new Client({
      defaultOptions: {
        queries: { retry: false, gcTime: Infinity },
        mutations: { gcTime: Infinity },
      },
    }),
    queryKeys: jest.requireActual('@/api/queryClient').queryKeys,
  };
});

const fetchMock = jest.fn();
globalThis.fetch = fetchMock as unknown as typeof fetch;

const merchants = { data: [{ id: 7, business_name: 'Mama Mboga Ltd', type: 'private' }] };
const json = (status: number, body: unknown) => ({
  status,
  ok: status < 400,
  json: async () => body,
});

/** Route fetch by path; POST /pay answers come from `payAnswers` in order. */
function serve(payAnswers: (() => unknown)[]) {
  fetchMock.mockImplementation(async (url: string, init: RequestInit) => {
    if (url.includes('/public/merchants')) return json(200, merchants);
    if (url.endsWith('/pay') && init.method === 'POST') {
      const next = payAnswers.shift();
      if (!next) throw new Error('unexpected POST /pay');
      return next();
    }
    throw new Error(`unexpected ${url}`);
  });
}

const payCalls = () =>
  fetchMock.mock.calls.filter(
    ([url, init]) => String(url).endsWith('/pay') && init?.method === 'POST',
  );
const keyOf = (call: unknown[]) =>
  ((call[1] as RequestInit).headers as Record<string, string>)['Idempotency-Key'];

async function renderScreen() {
  const client = new QueryClient({
    defaultOptions: {
      queries: { retry: false, gcTime: Infinity },
      mutations: { gcTime: Infinity },
    },
  });
  await render(
    <QueryClientProvider client={client}>
      <PayScreen />
    </QueryClientProvider>,
  );
}

async function fillForm(amount: string) {
  await fireEvent.press(await screen.findByTestId('merchant-7'));
  await fireEvent.changeText(screen.getByTestId('amount'), amount);
}

beforeEach(() => {
  fetchMock.mockReset();
  jest.mocked(router.push).mockClear();
});

it('asks for a merchant and an amount', async () => {
  serve([]);
  await renderScreen();
  await fireEvent.press(screen.getByTestId('pay-submit'));

  expect(await screen.findByText('Choose the merchant you are paying.')).toBeOnTheScreen();
  expect(screen.getByText('This field is required.')).toBeOnTheScreen();
  expect(payCalls()).toHaveLength(0);
});

it('pays from the account phone and shows the amount on the button', async () => {
  serve([() => json(202, { data: { id: 88, status: 'pending' } })]);
  await renderScreen();
  await fillForm('1500');

  expect(screen.getByTestId('phone').props.value).toBe('254712345678');
  await fireEvent.press(screen.getByText('Pay KES 1,500'));

  await waitFor(() =>
    expect(router.push).toHaveBeenCalledWith({ pathname: '/payment/[id]', params: { id: '88' } }),
  );
  expect(JSON.parse(String(payCalls()[0]?.[1]?.body))).toEqual({ merchant_id: 7, amount: 1500 });
});

it('resends the same Idempotency-Key after a network failure', async () => {
  serve([
    () => Promise.reject(new TypeError('Network request failed')),
    () => json(202, { data: { id: 89, status: 'pending' } }),
  ]);
  await renderScreen();
  await fillForm('200');

  await fireEvent.press(screen.getByTestId('pay-submit'));
  expect(await screen.findByText(/Could not reach PayDesk/)).toBeOnTheScreen();
  await fireEvent.press(screen.getByTestId('pay-submit'));

  await waitFor(() => expect(router.push).toHaveBeenCalled());
  const [first, second] = payCalls();
  expect(keyOf(first!)).toBe(keyOf(second!));
});

it('uses a new key once the payer edits the form', async () => {
  serve([
    () => Promise.reject(new TypeError('Network request failed')),
    () => json(202, { data: { id: 90, status: 'pending' } }),
  ]);
  await renderScreen();
  await fillForm('200');

  await fireEvent.press(screen.getByTestId('pay-submit'));
  await screen.findByText(/Could not reach PayDesk/);
  await fireEvent.changeText(screen.getByTestId('amount'), '250');
  await fireEvent.press(screen.getByTestId('pay-submit'));

  await waitFor(() => expect(router.push).toHaveBeenCalled());
  const [first, second] = payCalls();
  expect(keyOf(first!)).not.toBe(keyOf(second!));
});
