import { Suspense } from 'react';
import { Link, Outlet, useLocation } from 'react-router';
import { ErrorBoundary } from '@/components/ErrorBoundary';
import { LanguageToggle } from '@/components/LanguageToggle';
import { Logo } from '@/components/Logo';
import { OfflineBanner } from '@/components/OfflineBanner';
import { PageSpinner } from '@/components/PageSpinner';

/** Public pages (landing, register, login): logo bar and a centred column. */
export function AuthLayout() {
  const location = useLocation();

  return (
    <div className="min-h-svh">
      <header className="flex h-14 items-center justify-between border-b bg-card px-4 lg:px-8">
        <Link to="/" className="rounded-md">
          <Logo />
        </Link>
        <LanguageToggle />
      </header>
      <OfflineBanner />
      <main id="main" className="mx-auto max-w-5xl px-4 py-10">
        <ErrorBoundary resetKey={location.pathname}>
          <Suspense fallback={<PageSpinner />}>
            <Outlet />
          </Suspense>
        </ErrorBoundary>
      </main>
    </div>
  );
}
