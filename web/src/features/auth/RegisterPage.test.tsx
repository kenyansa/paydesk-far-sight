import { fireEvent, screen, waitFor } from '@testing-library/react';
import type { ReactNode } from 'react';
import { renderWithProviders } from '@/test/render';
import RegisterPage from './RegisterPage';

// react-router 8 is ESM-only (see @/test/searchParams), so stub what the page uses.
const navigate = jest.fn();
jest.mock('react-router', () => ({
  useSearchParams: () => [new URLSearchParams('type=payer')],
  useNavigate: () => navigate,
  Link: ({ children, to }: { children: ReactNode; to: string }) => <a href={to}>{children}</a>,
}));

const challenge = {
  challenge_id: '6a1e2c34-0000-4000-8000-000000000000',
  purpose: 'email_verify',
  expires_at: '2026-12-10T10:05:00Z',
};

describe('Payer registration', () => {
  it('is one step and sends only the account fields', async () => {
    const fetchMock = jest.fn((_url: string, _init?: RequestInit) =>
      Promise.resolve({
        status: 201,
        ok: true,
        json: () => Promise.resolve({ user: {}, merchant: null, challenge }),
      }),
    );
    globalThis.fetch = fetchMock as unknown as typeof fetch;
    renderWithProviders(<RegisterPage />);

    // No business-details step for payers.
    expect(screen.queryByText('Business details')).not.toBeInTheDocument();

    fireEvent.change(screen.getByLabelText('Full name'), { target: { value: 'Amina Payer' } });
    fireEvent.change(screen.getByLabelText('Email'), { target: { value: 'amina@example.com' } });
    fireEvent.change(screen.getByLabelText('M-Pesa phone number'), {
      target: { value: '254712000111' },
    });
    fireEvent.change(screen.getByLabelText('Password'), { target: { value: 'secret123' } });
    fireEvent.click(screen.getByRole('button', { name: 'Create account' }));

    await waitFor(() => expect(fetchMock).toHaveBeenCalled());
    const [url, init] = fetchMock.mock.calls[0] as [string, RequestInit];
    expect(url).toMatch(/\/auth\/register$/);
    expect(JSON.parse(String(init.body))).toEqual({
      type: 'payer',
      name: 'Amina Payer',
      email: 'amina@example.com',
      phone: '254712000111',
      password: 'secret123',
      locale: 'en',
    });
    await waitFor(() => expect(navigate).toHaveBeenCalledWith('/verify-email', expect.anything()));
  });
});
