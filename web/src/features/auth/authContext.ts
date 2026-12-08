import { createContext, useContext } from 'react';
import type { Merchant, Profile, User } from '@paydesk/shared';

export type AuthStatus = 'loading' | 'anonymous' | 'authenticated';

export interface AuthContextValue {
  status: AuthStatus;
  user: User | null;
  merchant: Merchant | null;
  /** Store the token from verify-otp and the profile that came with it. */
  signIn: (token: string, profile: Profile) => void;
  /** Revoke the token and forget everything cached for this user. */
  signOut: () => Promise<void>;
}

export const AuthContext = createContext<AuthContextValue | null>(null);

export function useAuth(): AuthContextValue {
  const value = useContext(AuthContext);
  if (!value) throw new Error('useAuth must be used inside <AuthProvider>.');
  return value;
}

/**
 * Where a signed-in user belongs (spec 6.2):
 * admins → KYC queue; merchants → onboarding, the under-review page or the
 * dashboard depending on KYC status; payers → the "use the mobile app" page.
 */
export function homePath(user: User, merchant: Merchant | null): string {
  if (user.role === 'admin') return '/admin/kyc';
  if (user.role === 'payer') return '/payer';
  switch (merchant?.status) {
    case 'active':
      return '/dashboard';
    case 'submitted':
    case 'under_review':
    case 'suspended':
      return '/under-review';
    default:
      return '/onboarding';
  }
}
