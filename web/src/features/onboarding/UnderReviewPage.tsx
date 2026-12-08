import { CheckCircle2Icon, ClockIcon, ShieldAlertIcon } from 'lucide-react';
import { useEffect } from 'react';
import { useNavigate } from 'react-router';
import { useTranslation } from 'react-i18next';
import type { Profile } from '@paydesk/shared';
import { useMerchantProfile } from '@/api/merchant';
import { queryClient, queryKeys } from '@/api/queryClient';
import { ErrorState } from '@/components/ErrorState';
import { StatusPill } from '@/components/StatusPill';
import { Card, CardContent } from '@/components/ui/card';
import { Skeleton } from '@/components/ui/skeleton';
import { homePath, useAuth } from '@/features/auth/authContext';
import { cn } from '@/lib/utils';

/**
 * Friendly holding page while KYC is reviewed (no payment actions). It checks
 * back every 15 s and moves on by itself when there is a decision. Also shown
 * to suspended merchants.
 */
export default function UnderReviewPage() {
  const { t } = useTranslation();
  const navigate = useNavigate();
  const { user } = useAuth();
  const profile = useMerchantProfile({ refetchInterval: 15_000 });
  const status = profile.data?.merchant.status;

  // Approved or rejected meanwhile: refresh the session profile and go where the user now belongs.
  useEffect(() => {
    if (!user || !profile.data || !status) return;
    if (['active', 'rejected', 'draft'].includes(status)) {
      queryClient.setQueryData<Profile>(queryKeys.me, { user, merchant: profile.data.merchant });
      navigate(homePath(user, profile.data.merchant), { replace: true });
    }
  }, [status, user, profile.data, navigate]);

  if (profile.isPending) return <Skeleton className="mx-auto h-72 max-w-xl" />;
  if (profile.isError)
    return <ErrorState error={profile.error} onRetry={() => void profile.refetch()} />;

  const { merchant } = profile.data;

  if (merchant.status === 'suspended') {
    return (
      <Card className="mx-auto max-w-xl text-center">
        <CardContent className="flex flex-col items-center gap-3 py-6">
          <ShieldAlertIcon className="size-10 text-tone-danger" aria-hidden="true" />
          <h1 className="text-xl">{t('review.suspendedTitle')}</h1>
          <p className="text-muted-foreground">
            {t('review.suspendedBody', { name: merchant.business_name })}
          </p>
        </CardContent>
      </Card>
    );
  }

  const steps = [
    { label: t('review.stepSubmitted'), done: true },
    { label: t('review.stepChecks'), done: merchant.status === 'under_review' },
    { label: t('review.stepDecision'), done: false },
  ];

  return (
    <Card className="mx-auto max-w-xl">
      <CardContent className="flex flex-col items-center gap-5 py-6 text-center">
        <span className="flex size-14 items-center justify-center rounded-full bg-tone-pending-bg">
          <ClockIcon className="size-7 text-tone-pending" aria-hidden="true" />
        </span>
        <div>
          <h1 className="text-xl">{t('review.title')}</h1>
          <p className="mt-2 text-muted-foreground">
            {t('review.body', { name: user?.name ?? '' })}
          </p>
        </div>
        <StatusPill kind="merchant" status={merchant.status} />
        <ol className="w-full max-w-xs text-left">
          {steps.map((step, i) => (
            <li key={step.label} className="flex items-center gap-3 py-1.5">
              {step.done ? (
                <CheckCircle2Icon className="size-5 text-tone-success" aria-hidden="true" />
              ) : (
                <span
                  className={cn(
                    'size-5 rounded-full border-2',
                    i === steps.findIndex((s) => !s.done) ? 'border-tone-pending' : 'border-border',
                  )}
                  aria-hidden="true"
                />
              )}
              <span className={cn('text-sm', step.done ? 'font-medium' : 'text-muted-foreground')}>
                {step.label}
              </span>
            </li>
          ))}
        </ol>
        <p className="text-sm text-muted-foreground">{t('review.noPayments')}</p>
      </CardContent>
    </Card>
  );
}
