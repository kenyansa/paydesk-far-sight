/**
 * Auth state for the payer app.
 *
 * Start-up: load the saved token, then GET /me. Sign-in: the login screen
 * runs password → OTP and hands the token here. Only `payer` accounts may use
 * the app; a merchant or admin token is revoked straight away and the screen
 * says why. A 401 anywhere signs the payer out ("session expired").
 */
import { createContext, useCallback, useContext, useEffect, useMemo, useState } from 'react';
import type { ReactNode } from 'react';
import type { Profile, VerifyOtpResponse } from '@paydesk/shared';
import { fetchMe, logout } from '@/api/auth';
import { ApiError, onUnauthorized, tokenStore } from '@/api/client';
import { queryClient, queryKeys } from '@/api/queryClient';
import { setLocale } from '@/i18n';

/** `unreachable`: a saved session exists but the API could not be reached at start-up. */
type Status = 'loading' | 'signedOut' | 'signedIn' | 'unreachable';

/** Why the payer is on the login screen (shown as a notice there). */
export type SignedOutReason = 'expired' | 'notPayer' | 'signedOut' | null;

interface AuthContextValue {
  status: Status;
  profile: Profile | null;
  reason: SignedOutReason;
  /** After POST /auth/verify-otp. Returns false for a non-payer account. */
  signIn: (response: VerifyOtpResponse) => Promise<boolean>;
  signOut: () => Promise<void>;
  /** Try restoring the saved session again (after `unreachable`). */
  retry: () => void;
  setProfile: (profile: Profile) => void;
}

const AuthContext = createContext<AuthContextValue | null>(null);

export function AuthProvider({ children }: { children: ReactNode }) {
  const [status, setStatus] = useState<Status>('loading');
  const [profile, setProfileState] = useState<Profile | null>(null);
  const [reason, setReason] = useState<SignedOutReason>(null);

  const setProfile = useCallback((next: Profile) => {
    setProfileState(next);
    setLocale(next.user.locale);
    queryClient.setQueryData(queryKeys.me, next);
  }, []);

  const clearSession = useCallback(async (why: SignedOutReason) => {
    await tokenStore.clear();
    queryClient.clear();
    setProfileState(null);
    setReason(why);
    setStatus('signedOut');
  }, []);

  // Restore a saved session. `attempt` bumps on retry.
  const [attempt, setAttempt] = useState(0);
  const retry = useCallback(() => {
    setStatus('loading');
    setAttempt((n) => n + 1);
  }, []);

  useEffect(() => {
    let cancelled = false;
    void (async () => {
      const token = await tokenStore.load();
      if (!token) {
        if (!cancelled) setStatus('signedOut');
        return;
      }
      try {
        const me = await fetchMe();
        if (cancelled) return;
        if (me.user.role !== 'payer') return void (await clearSession('notPayer'));
        setProfile(me);
        setStatus('signedIn');
      } catch (error) {
        if (cancelled) return;
        // A 401 already signed out through onUnauthorized. Otherwise keep the
        // token: being offline at launch should not cost the payer their session.
        if (!(error instanceof ApiError && error.status === 401)) setStatus('unreachable');
      }
    })();
    return () => {
      cancelled = true;
    };
  }, [attempt, clearSession, setProfile]);

  useEffect(() => {
    onUnauthorized(() => void clearSession('expired'));
    return () => onUnauthorized(null);
  }, [clearSession]);

  const signIn = useCallback(
    async (response: VerifyOtpResponse) => {
      await tokenStore.set(response.token);
      if (response.user.role !== 'payer') {
        await logout(); // revoke the token we were just given
        await clearSession('notPayer');
        return false;
      }
      setProfile({ user: response.user, merchant: null });
      setReason(null);
      setStatus('signedIn');
      return true;
    },
    [clearSession, setProfile],
  );

  const signOut = useCallback(async () => {
    await logout();
    await clearSession('signedOut');
  }, [clearSession]);

  const value = useMemo(
    () => ({ status, profile, reason, signIn, signOut, retry, setProfile }),
    [status, profile, reason, signIn, signOut, retry, setProfile],
  );

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
}

export function useAuth(): AuthContextValue {
  const ctx = useContext(AuthContext);
  if (!ctx) throw new Error('useAuth must be used inside <AuthProvider>');
  return ctx;
}
