/**
 * Routes (spec 6.2). Pages are lazy-loaded so the first screen stays small
 * on slow connections. Guards decide who may see what:
 *
 *   public       /, /register, /verify-email, /login
 *   merchant     /onboarding, /under-review (by KYC status), /dashboard, /transactions (active only)
 *   admin        /admin/kyc, /admin/merchants/:id, /admin/transactions
 *   any role     /settings, /home (redirects to the user's place)
 */
import { lazy } from 'react';
import { createBrowserRouter, Outlet } from 'react-router';
import { AuthLayout } from '@/components/layout/AuthLayout';
import { AppShell } from '@/components/layout/AppShell';
import {
  GuestOnly,
  HomeRedirect,
  RequireAuth,
  RequireMerchantStatus,
} from '@/features/auth/guards';

const LandingPage = lazy(() => import('@/features/auth/LandingPage'));
const RegisterPage = lazy(() => import('@/features/auth/RegisterPage'));
const VerifyEmailPage = lazy(() => import('@/features/auth/VerifyEmailPage'));
const LoginPage = lazy(() => import('@/features/auth/LoginPage'));
const PayerNoticePage = lazy(() => import('@/features/auth/PayerNoticePage'));
const OnboardingPage = lazy(() => import('@/features/onboarding/OnboardingPage'));
const UnderReviewPage = lazy(() => import('@/features/onboarding/UnderReviewPage'));
const DashboardPage = lazy(() => import('@/features/dashboard/DashboardPage'));
const TransactionsPage = lazy(() => import('@/features/payments/TransactionsPage'));
const KycQueuePage = lazy(() => import('@/features/admin/KycQueuePage'));
const MerchantReviewPage = lazy(() => import('@/features/admin/MerchantReviewPage'));
const SettingsPage = lazy(() => import('@/features/settings/SettingsPage'));
const NotFoundPage = lazy(() => import('@/components/NotFoundPage'));

function Guest() {
  return (
    <GuestOnly>
      <Outlet />
    </GuestOnly>
  );
}

export const router = createBrowserRouter([
  {
    element: <AuthLayout />,
    children: [
      {
        element: <Guest />,
        children: [
          { path: '/', element: <LandingPage /> },
          { path: '/register', element: <RegisterPage /> },
          { path: '/verify-email', element: <VerifyEmailPage /> },
          { path: '/login', element: <LoginPage /> },
        ],
      },
      { path: '/home', element: <HomeRedirect /> },
      {
        path: '/payer',
        element: (
          <RequireAuth roles={['payer']}>
            <PayerNoticePage />
          </RequireAuth>
        ),
      },
    ],
  },
  {
    element: (
      <RequireAuth roles={['merchant', 'admin']}>
        <AppShell />
      </RequireAuth>
    ),
    children: [
      {
        element: (
          <RequireAuth roles={['merchant']}>
            <Outlet />
          </RequireAuth>
        ),
        children: [
          {
            path: '/onboarding',
            element: (
              <RequireMerchantStatus statuses={['draft', 'rejected']}>
                <OnboardingPage />
              </RequireMerchantStatus>
            ),
          },
          {
            path: '/under-review',
            element: (
              <RequireMerchantStatus statuses={['submitted', 'under_review', 'suspended']}>
                <UnderReviewPage />
              </RequireMerchantStatus>
            ),
          },
          {
            element: (
              <RequireMerchantStatus statuses={['active']}>
                <Outlet />
              </RequireMerchantStatus>
            ),
            children: [
              { path: '/dashboard', element: <DashboardPage /> },
              { path: '/transactions', element: <TransactionsPage /> },
            ],
          },
        ],
      },
      {
        element: (
          <RequireAuth roles={['admin']}>
            <Outlet />
          </RequireAuth>
        ),
        children: [
          { path: '/admin/kyc', element: <KycQueuePage /> },
          { path: '/admin/merchants/:id', element: <MerchantReviewPage /> },
          { path: '/admin/transactions', element: <TransactionsPage scope="admin" /> },
        ],
      },
      { path: '/settings', element: <SettingsPage /> },
      { path: '*', element: <NotFoundPage /> },
    ],
  },
]);
