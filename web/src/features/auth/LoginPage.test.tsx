import { fireEvent, screen, waitFor } from '@testing-library/react';
import type { ReactNode } from 'react';
import { renderWithProviders } from '@/test/render';
import { AuthContext, type AuthContextValue } from './authContext';
import LoginPage from './LoginPage';

// react-router 8 is ESM-only (see @/test/searchParams), so stub what the page uses.
jest.mock('react-router', () => ({
  useNavigate: () => jest.fn(),
  useLocation: () => ({ state: null }),
  Link: ({ children, to }: { children: ReactNode; to: string }) => <a href={to}>{children}</a>,
}));

// The OTP input (input-otp) calls this, and jsdom doesn't implement it.
beforeAll(() => {
  document.elementFromPoint = () => null;
});

const auth: AuthContextValue = {
  status: 'anonymous',
  user: null,
  merchant: null,
  signIn: jest.fn(),
  signOut: jest.fn(),
};

/** Fake API: answers by path, records every call. */
function mockApi(routes: Record<string, unknown>) {
  const fetchMock = jest.fn((url: string) => {
    const path = Object.keys(routes).find((p) => url.endsWith(p));
    return Promise.resolve({
      status: path ? 200 : 404,
      ok: Boolean(path),
      json: () => Promise.resolve(path ? routes[path] : { message: 'x', code: 'not_found' }),
    });
  });
  globalThis.fetch = fetchMock as unknown as typeof fetch;
  return fetchMock;
}

const renderPage = () =>
  renderWithProviders(
    <AuthContext.Provider value={auth}>
      <LoginPage />
    </AuthContext.Provider>,
  );

const challenge = {
  challenge_id: '6a1e2c34-0000-4000-8000-000000000000',
  purpose: 'login',
  expires_at: '2026-12-10T10:05:00Z',
};

describe('Login page demo accounts', () => {
  it('offers one-click demo logins and shows the demo code', async () => {
    const fetchMock = mockApi({
      '/demo': {
        enabled: true,
        password: 'demo-pass-1',
        accounts: [{ email: 'admin@paydesk.test', role: 'admin', name: 'PayDesk Admin' }],
      },
      '/auth/login': { challenge: { ...challenge, demo_code: '042137' } },
    });
    renderPage();

    fireEvent.click(await screen.findByRole('button', { name: /Log in as Admin: PayDesk Admin/ }));

    expect(await screen.findByText(/your code is 042137/)).toBeInTheDocument();
    expect(screen.queryByText(/We sent a 6-digit code/)).not.toBeInTheDocument();
    const login = fetchMock.mock.calls.find(([url]) => url.endsWith('/auth/login')) as unknown as [
      string,
      RequestInit,
    ];
    expect(JSON.parse(String(login[1].body))).toEqual({
      email: 'admin@paydesk.test',
      password: 'demo-pass-1',
    });
  });

  it('shows no demo section on a normal server', async () => {
    const fetchMock = mockApi({ '/demo': { enabled: false } });
    renderPage();

    await waitFor(() => expect(fetchMock).toHaveBeenCalled());
    expect(screen.queryByText('Demo accounts')).not.toBeInTheDocument();
  });
});
