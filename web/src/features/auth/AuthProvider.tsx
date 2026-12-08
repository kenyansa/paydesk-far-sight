import { useCallback, useEffect, useMemo, useState, type ReactNode } from 'react';
import { toast } from 'sonner';
import { useTranslation } from 'react-i18next';
import type { Profile } from '@paydesk/shared';
import { logout, useMe } from '@/api/auth';
import { onUnauthorized, tokenStore } from '@/api/client';
import { queryClient, queryKeys } from '@/api/queryClient';
import { setLocale } from '@/i18n';
import { AuthContext, type AuthContextValue } from './authContext';

/**
 * Holds the session: the bearer token (localStorage) and the current profile
 * (GET /me via React Query). A 401 anywhere signs the user out.
 */
export function AuthProvider({ children }: { children: ReactNode }) {
  const { t } = useTranslation();
  const [token, setToken] = useState<string | null>(() => tokenStore.get());
  const me = useMe(token !== null);

  const forget = useCallback(() => {
    tokenStore.clear();
    setToken(null);
    queryClient.clear();
  }, []);

  // Session expired or token revoked elsewhere.
  useEffect(() => {
    onUnauthorized(() => {
      forget();
      toast.info(t('auth.sessionExpired'));
    });
    return () => onUnauthorized(null);
  }, [forget, t]);

  // The portal speaks the user's language.
  const locale = me.data?.user.locale;
  useEffect(() => {
    if (locale) setLocale(locale);
  }, [locale]);

  const signIn = useCallback((newToken: string, profile: Profile) => {
    tokenStore.set(newToken);
    queryClient.setQueryData(queryKeys.me, profile);
    setToken(newToken);
  }, []);

  const signOut = useCallback(async () => {
    await logout();
    forget();
  }, [forget]);

  const value = useMemo<AuthContextValue>(() => {
    const status =
      token === null
        ? 'anonymous'
        : me.data
          ? 'authenticated'
          : me.isError
            ? 'anonymous'
            : 'loading';
    return {
      status,
      user: me.data?.user ?? null,
      merchant: me.data?.merchant ?? null,
      signIn,
      signOut,
    };
  }, [token, me.data, me.isError, signIn, signOut]);

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
}
