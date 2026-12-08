import { act, fireEvent, screen, waitFor } from '@testing-library/react';
import type { Payment } from '@paydesk/shared';
import { setLocale } from '@/i18n';
import { renderWithProviders } from '@/test/render';
import { setInitialUrl } from '@/test/searchParams';
import { NewPaymentSheet } from './NewPaymentSheet';
import TransactionsPage from './TransactionsPage';

jest.mock(
  'react-router',
  () =>
    (jest.requireActual('@/test/searchParams') as typeof import('@/test/searchParams')).routerMock,
);

const PAYMENT: Payment = {
  id: 7,
  merchant_id: 1,
  reference: 'INV-7',
  description: null,
  amount: 1500,
  payer_phone: '254712345678',
  channel: 'mpesa',
  status: 'pending',
  is_terminal: false,
  checkout_request_id: 'ws_CO_1',
  mpesa_receipt: null,
  result_code: null,
  failure_reason: null,
  paid_at: null,
  expires_at: null,
  created_at: '2026-12-08T09:00:00Z',
  updated_at: '2026-12-08T09:00:00Z',
};

/** Fake API: answers every request from `route`, and records URL + init. */
function mockApi(route: (url: string, init: RequestInit) => [number, unknown]) {
  const fetchMock = jest.fn((url: string, init: RequestInit = {}) => {
    const [status, body] = route(url, init);
    return Promise.resolve({ status, ok: status < 300, json: () => Promise.resolve(body) });
  });
  globalThis.fetch = fetchMock as unknown as typeof fetch;
  return fetchMock;
}

const page = (data: Payment[]) => ({
  data,
  meta: { current_page: 1, last_page: 1, per_page: 20, total: data.length },
});

afterEach(() => setLocale('en'));

describe('New payment validation', () => {
  function open() {
    const fetchMock = mockApi((url) =>
      url.endsWith('/payments') ? [201, { data: PAYMENT }] : [200, { data: PAYMENT }],
    );
    renderWithProviders(<NewPaymentSheet open onOpenChange={() => {}} />);
    return fetchMock;
  }
  const submit = () =>
    fireEvent.click(screen.getByRole('button', { name: 'Send payment request' }));

  it('blocks bad input on the client, with a message per field', async () => {
    const fetchMock = open();
    fireEvent.change(screen.getByLabelText('Amount (KES)'), { target: { value: '99.50' } });
    fireEvent.change(screen.getByLabelText('Payer phone'), { target: { value: '0712345678' } });
    submit();

    expect(await screen.findByText('Whole shillings only.')).toBeInTheDocument();
    expect(screen.getByText('Use the format 2547XXXXXXXX.')).toBeInTheDocument();
    expect(screen.getByText('This field is required.')).toBeInTheDocument(); // reference
    expect(screen.getByLabelText('Amount (KES)')).toHaveAttribute('aria-invalid', 'true');
    expect(fetchMock).not.toHaveBeenCalled();
  });

  it('rejects amounts above the M-Pesa limit', async () => {
    open();
    fireEvent.change(screen.getByLabelText('Amount (KES)'), { target: { value: '250001' } });
    submit();
    expect(await screen.findByText('Enter at most 250,000.')).toBeInTheDocument();
  });

  it('shows the messages in Kiswahili', async () => {
    act(() => setLocale('sw'));
    open();
    fireEvent.change(screen.getByLabelText('Kiasi (KES)'), { target: { value: '1.5' } });
    fireEvent.click(screen.getByRole('button', { name: 'Tuma ombi la malipo' }));
    expect(await screen.findByText('Shilingi kamili tu.')).toBeInTheDocument();
    expect(screen.getByText('Tumia muundo 2547XXXXXXXX.')).toBeInTheDocument();
  });

  it('sends valid input once, with an Idempotency-Key, as whole KES', async () => {
    const fetchMock = open();
    fireEvent.change(screen.getByLabelText('Amount (KES)'), { target: { value: '1500' } });
    fireEvent.change(screen.getByLabelText('Payer phone'), { target: { value: '254712345678' } });
    fireEvent.change(screen.getByLabelText('Reference'), { target: { value: 'INV-7' } });
    submit();

    await waitFor(() => expect(fetchMock).toHaveBeenCalled());
    const [url, init = {}] = fetchMock.mock.calls[0]!;
    expect(url).toBe('/api/v1/payments');
    expect(init.method).toBe('POST');
    expect((init.headers as Record<string, string>)['Idempotency-Key']).toMatch(/^[0-9a-f-]{36}$/);
    expect(JSON.parse(init.body as string)).toEqual({
      amount: 1500,
      payer_phone: '254712345678',
      reference: 'INV-7',
    });
  });

  it('shows the API field error when the server refuses', async () => {
    mockApi(() => [
      422,
      {
        message: 'Validation failed',
        code: 'validation_error',
        errors: { reference: ['Already used.'] },
      },
    ]);
    renderWithProviders(<NewPaymentSheet open onOpenChange={() => {}} />);
    fireEvent.change(screen.getByLabelText('Amount (KES)'), { target: { value: '10' } });
    fireEvent.change(screen.getByLabelText('Payer phone'), { target: { value: '254712345678' } });
    fireEvent.change(screen.getByLabelText('Reference'), { target: { value: 'INV-1' } });
    submit();
    expect(await screen.findByText('Already used.')).toBeInTheDocument();
  });
});

describe('Transactions filters', () => {
  function renderAt(url: string) {
    const fetchMock = mockApi(() => [200, page([PAYMENT])]);
    setInitialUrl(url);
    renderWithProviders(<TransactionsPage />);
    const listCalls = () =>
      fetchMock.mock.calls
        .map(([u]) => u)
        .filter((u) => u.startsWith('/api/v1/payments?') || u === '/api/v1/payments');
    return { fetchMock, listCalls };
  }

  it('reads filters from the URL and sends them to the API', async () => {
    const { listCalls } = renderAt(
      '/transactions?status=pending&from=2026-12-01&to=2026-12-08&q=INV',
    );
    expect(await screen.findByText('INV-7')).toBeInTheDocument();
    const query = new URL(listCalls()[0]!, 'http://x').searchParams;
    expect(Object.fromEntries(query)).toEqual({
      q: 'INV',
      status: 'pending',
      from: '2026-12-01',
      to: '2026-12-08',
      page: '1',
      per_page: '20',
    });
    expect(screen.getByLabelText('Search')).toHaveValue('INV');
    expect(screen.getByLabelText('From')).toHaveValue('2026-12-01');
    expect(screen.getByLabelText('From')).toHaveAttribute('max', '2026-12-08');
    expect(screen.getByLabelText('To')).toHaveAttribute('min', '2026-12-01');
  });

  it('a date filter refetches from page 1', async () => {
    const { listCalls } = renderAt('/transactions?page=3');
    await screen.findByText('INV-7');
    fireEvent.change(screen.getByLabelText('From'), { target: { value: '2026-12-02' } });
    await waitFor(() => expect(listCalls().at(-1)).toContain('from=2026-12-02'));
    expect(listCalls().at(-1)).toContain('page=1');
  });

  it('search waits for a pause in typing, then sends one request', async () => {
    const { listCalls } = renderAt('/transactions');
    await screen.findByText('INV-7');
    const before = listCalls().length;
    const box = screen.getByLabelText('Search');
    fireEvent.change(box, { target: { value: '2547' } });
    fireEvent.change(box, { target: { value: '25471' } });
    expect(listCalls()).toHaveLength(before);
    await waitFor(() => expect(listCalls().at(-1)).toContain('q=25471'));
    expect(listCalls().filter((u) => u.includes('q=2547&'))).toHaveLength(0);
  });

  it('clear filters resets the URL and the search box', async () => {
    const { listCalls } = renderAt('/transactions?status=failed&q=abc');
    await screen.findByText('INV-7');
    fireEvent.click(screen.getByRole('button', { name: 'Clear filters' }));
    await waitFor(() => expect(listCalls().at(-1)).not.toContain('status='));
    expect(screen.getByLabelText('Search')).toHaveValue('');
    expect(screen.queryByRole('button', { name: 'Clear filters' })).not.toBeInTheDocument();
  });

  it('says when nothing matches the filters', async () => {
    mockApi(() => [200, page([])]);
    setInitialUrl('/transactions?status=reversed');
    renderWithProviders(<TransactionsPage />);
    expect(await screen.findByText('No payments match these filters.')).toBeInTheDocument();
  });
});
