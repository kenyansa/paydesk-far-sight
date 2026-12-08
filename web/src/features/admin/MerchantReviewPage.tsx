import { ArrowLeftIcon, CheckIcon, ShieldAlertIcon, XIcon } from 'lucide-react';
import { useState } from 'react';
import { Link, useParams } from 'react-router';
import { useTranslation } from 'react-i18next';
import { toast } from 'sonner';
import { useAdminMerchant, useMerchantDecision } from '@/api/admin';
import { ErrorState } from '@/components/ErrorState';
import { PageHeader } from '@/components/PageHeader';
import { StatusPill } from '@/components/StatusPill';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Skeleton } from '@/components/ui/skeleton';
import { errorMessage } from '@/lib/errors';
import { DocumentReviewCard } from './DocumentReviewCard';
import { ReasonDialog } from '@/components/ReasonDialog';

/**
 * Merchant review (spec 6.2): details, each document with preview and a
 * per-document decision, then approve / reject the application or suspend
 * an active merchant.
 */
export default function MerchantReviewPage() {
  const { t } = useTranslation();
  const id = Number(useParams().id);
  const detail = useAdminMerchant(id);
  const decision = useMerchantDecision(id);
  const [dialog, setDialog] = useState<'reject' | 'suspend' | null>(null);

  if (detail.isPending) return <Skeleton className="h-96" />;
  if (detail.isError)
    return <ErrorState error={detail.error} onRetry={() => void detail.refetch()} />;

  const { merchant, owner, checklist } = detail.data;
  const underReview = merchant.status === 'under_review';
  const allApproved = checklist.approved_count === checklist.required_count;

  function act(action: 'approve' | 'reject' | 'suspend', reason?: string) {
    decision.mutate(
      { action, reason },
      {
        onSuccess: () => {
          toast.success(
            t(
              `admin.merchant.${action === 'approve' ? 'approved' : action === 'reject' ? 'rejected' : 'suspended'}`,
            ),
          );
          setDialog(null);
        },
        onError: (e) => toast.error(errorMessage(e, t)),
      },
    );
  }

  const details: [string, string | null][] =
    merchant.type === 'private'
      ? [
          [t('auth.register.registrationNo'), merchant.registration_no],
          [t('auth.register.kraPin'), merchant.kra_pin],
        ]
      : [
          [t('auth.register.entityCode'), merchant.entity_code],
          [t('auth.register.department'), merchant.department],
        ];

  return (
    <div className="flex flex-col gap-6">
      <Button variant="ghost" size="sm" asChild className="self-start">
        <Link to="/admin/kyc">
          <ArrowLeftIcon aria-hidden="true" />
          {t('admin.merchant.back')}
        </Link>
      </Button>

      <PageHeader
        title={merchant.business_name}
        description={t(`merchantType.${merchant.type}`)}
        actions={<StatusPill kind="merchant" status={merchant.status} />}
      />

      <div className="grid gap-4 md:grid-cols-2">
        <Card>
          <CardHeader>
            <CardTitle>{t('admin.merchant.details')}</CardTitle>
          </CardHeader>
          <CardContent>
            <dl className="grid gap-3 text-sm">
              {details.map(([label, value]) => (
                <div key={label}>
                  <dt className="text-xs text-muted-foreground">{label}</dt>
                  <dd className="font-medium">{value || t('common.notAvailable')}</dd>
                </div>
              ))}
            </dl>
          </CardContent>
        </Card>
        <Card>
          <CardHeader>
            <CardTitle>{t('admin.merchant.owner')}</CardTitle>
          </CardHeader>
          <CardContent className="text-sm">
            <p className="font-medium">{owner.name}</p>
            <p className="text-muted-foreground">{owner.email}</p>
            <p className="text-muted-foreground tabular-nums">{owner.phone}</p>
          </CardContent>
        </Card>
      </div>

      <section aria-labelledby="docs-heading" className="flex flex-col gap-3">
        <h2 id="docs-heading" className="text-lg">
          {t('admin.merchant.documents')}
        </h2>
        {checklist.items.map((item) => (
          <DocumentReviewCard
            key={item.doc_type}
            merchantId={id}
            docType={item.doc_type}
            document={item.document}
            canDecide={underReview}
          />
        ))}
      </section>

      <Card>
        <CardHeader>
          <CardTitle>{t('admin.merchant.decisions')}</CardTitle>
        </CardHeader>
        <CardContent className="flex flex-wrap items-center gap-2">
          {underReview ? (
            <>
              <Button disabled={!allApproved || decision.isPending} onClick={() => act('approve')}>
                <CheckIcon aria-hidden="true" />
                {t('admin.merchant.approve')}
              </Button>
              <Button
                variant="outline"
                disabled={decision.isPending}
                onClick={() => setDialog('reject')}
              >
                <XIcon aria-hidden="true" />
                {t('admin.merchant.reject')}
              </Button>
              {!allApproved && (
                <p className="text-sm text-muted-foreground">{t('admin.merchant.approveHint')}</p>
              )}
            </>
          ) : merchant.status === 'active' ? (
            <Button
              variant="destructive"
              disabled={decision.isPending}
              onClick={() => setDialog('suspend')}
            >
              <ShieldAlertIcon aria-hidden="true" />
              {t('admin.merchant.suspend')}
            </Button>
          ) : (
            <p className="text-sm text-muted-foreground">{t('admin.merchant.notUnderReview')}</p>
          )}
        </CardContent>
      </Card>

      <ReasonDialog
        open={dialog === 'reject'}
        onOpenChange={(open) => setDialog(open ? 'reject' : null)}
        title={t('admin.merchant.rejectTitle')}
        description={t('admin.merchant.rejectBody')}
        confirmLabel={t('admin.merchant.reject')}
        pending={decision.isPending}
        onConfirm={(reason) => act('reject', reason)}
      />
      <ReasonDialog
        open={dialog === 'suspend'}
        onOpenChange={(open) => setDialog(open ? 'suspend' : null)}
        title={t('admin.merchant.suspendTitle', { name: merchant.business_name })}
        description={t('admin.merchant.suspendBody')}
        confirmLabel={t('admin.merchant.suspend')}
        pending={decision.isPending}
        onConfirm={(reason) => act('suspend', reason)}
      />
    </div>
  );
}
