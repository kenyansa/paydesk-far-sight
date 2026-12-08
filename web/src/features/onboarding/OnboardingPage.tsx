import { AlertCircleIcon, SendIcon } from 'lucide-react';
import { useNavigate } from 'react-router';
import { useTranslation } from 'react-i18next';
import { toast } from 'sonner';
import { useMerchantProfile, useSubmitKyc } from '@/api/merchant';
import { ErrorState } from '@/components/ErrorState';
import { PageHeader } from '@/components/PageHeader';
import { StatusPill } from '@/components/StatusPill';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Progress } from '@/components/ui/progress';
import { Skeleton } from '@/components/ui/skeleton';
import { errorMessage } from '@/lib/errors';
import { BusinessDetailsCard } from './BusinessDetailsCard';
import { DocumentCard } from './DocumentCard';

/**
 * Onboarding checklist (spec 6.2): progress bar, one card per required
 * document, and "Submit for review" once everything is uploaded.
 */
export default function OnboardingPage() {
  const { t } = useTranslation();
  const navigate = useNavigate();
  const profile = useMerchantProfile();
  const submit = useSubmitKyc();

  if (profile.isPending) {
    return (
      <div className="flex flex-col gap-4">
        <Skeleton className="h-8 w-64" />
        <Skeleton className="h-28" />
        <Skeleton className="h-24" />
        <Skeleton className="h-24" />
      </div>
    );
  }
  if (profile.isError)
    return <ErrorState error={profile.error} onRetry={() => void profile.refetch()} />;

  const { merchant, checklist } = profile.data;
  const percent = Math.round((checklist.uploaded_count / checklist.required_count) * 100);

  return (
    <div className="flex flex-col gap-6">
      <PageHeader
        title={t('onboarding.title')}
        description={t('onboarding.subtitle')}
        actions={<StatusPill kind="merchant" status={merchant.status} />}
      />

      {merchant.status === 'rejected' && (
        <Alert variant="destructive">
          <AlertCircleIcon aria-hidden="true" />
          <AlertTitle>{t('onboarding.rejectedTitle')}</AlertTitle>
          <AlertDescription>
            {merchant.rejection_reason && (
              <p className="font-medium">{merchant.rejection_reason}</p>
            )}
            <p>{t('onboarding.rejectedBody')}</p>
          </AlertDescription>
        </Alert>
      )}

      <BusinessDetailsCard merchant={merchant} editable={checklist.editable} />

      <section aria-labelledby="documents-heading" className="flex flex-col gap-3">
        <div className="flex flex-wrap items-end justify-between gap-2">
          <h2 id="documents-heading" className="text-lg">
            {t('onboarding.documents')}
          </h2>
          <p className="text-sm text-muted-foreground">
            {t('onboarding.progress', {
              done: checklist.uploaded_count,
              total: checklist.required_count,
            })}
          </p>
        </div>
        <Progress
          value={percent}
          aria-label={t('onboarding.progress', {
            done: checklist.uploaded_count,
            total: checklist.required_count,
          })}
        />
        {checklist.items.map((item) => (
          <DocumentCard
            key={item.doc_type}
            docType={item.doc_type}
            document={item.document}
            editable={checklist.editable}
          />
        ))}
      </section>

      {checklist.editable && (
        <div className="flex flex-col items-start gap-2 sm:flex-row sm:items-center">
          <Button
            size="lg"
            disabled={!checklist.can_submit || submit.isPending}
            onClick={() =>
              submit.mutate(undefined, {
                onSuccess: () => {
                  toast.success(t('onboarding.submitted'));
                  navigate('/under-review', { replace: true });
                },
                onError: (e) => toast.error(errorMessage(e, t)),
              })
            }
          >
            <SendIcon aria-hidden="true" />
            {submit.isPending ? t('onboarding.submitting') : t('onboarding.submit')}
          </Button>
          {!checklist.can_submit && (
            <p className="text-sm text-muted-foreground">{t('onboarding.submitHint')}</p>
          )}
        </div>
      )}
    </div>
  );
}
