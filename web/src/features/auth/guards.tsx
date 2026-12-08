import type { ReactNode } from 'react';
import { Navigate, useLocation } from 'react-router';
import type { MerchantStatus, UserRole } from '@paydesk/shared';
import { PageSpinner } from '@/components/PageSpinner';
import { homePath, useAuth } from './authContext';

/** Signed-in users only (optionally of certain roles); others go to /login. */
export function RequireAuth({ roles, children }: { roles?: UserRole[]; children: ReactNode }) {
  const { status, user, merchant } = useAuth();
  const location = useLocation();

  if (status === 'loading') return <PageSpinner />;
  if (status === 'anonymous' || !user) {
    return <Navigate to="/login" replace state={{ from: location.pathname + location.search }} />;
  }
  if (roles && !roles.includes(user.role))
    return <Navigate to={homePath(user, merchant)} replace />;

  return children;
}

/** Merchant pages that only make sense in some KYC states (e.g. dashboard: active only). */
export function RequireMerchantStatus({
  statuses,
  children,
}: {
  statuses: MerchantStatus[];
  children: ReactNode;
}) {
  const { user, merchant } = useAuth();
  if (!user) return null;
  if (!merchant || !statuses.includes(merchant.status)) {
    return <Navigate to={homePath(user, merchant)} replace />;
  }
  return children;
}

/** Login/register pages: a signed-in user is sent home instead. */
export function GuestOnly({ children }: { children: ReactNode }) {
  const { status, user, merchant } = useAuth();
  if (status === 'loading') return <PageSpinner />;
  if (status === 'authenticated' && user) return <Navigate to={homePath(user, merchant)} replace />;
  return children;
}

/** `/home`: wherever this user belongs. */
export function HomeRedirect() {
  const { status, user, merchant } = useAuth();
  if (status === 'loading') return <PageSpinner />;
  if (!user) return <Navigate to="/" replace />;
  return <Navigate to={homePath(user, merchant)} replace />;
}
