import { ArrowRightIcon, PlusIcon } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { Link } from 'react-router';
import { useTranslation } from 'react-i18next';
import { useDashboard } from '@/api/payments';
import { EmptyState } from '@/components/EmptyState';
import { ErrorState } from '@/components/ErrorState';
import { PageHeader } from '@/components/PageHeader';
import { Button } from '@/components/ui/button';
import {
  Card,
  CardAction,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
} from '@/components/ui/card';
import { Skeleton } from '@/components/ui/skeleton';
import { NewPaymentSheet } from '@/features/payments/NewPaymentSheet';
import { PaymentDetailSheet } from '@/features/payments/PaymentDetailSheet';
import { PaymentsTable } from '@/features/payments/PaymentsTable';
import { formatKES } from '@/lib/format';
import { CollectionsChart } from './CollectionsChart';

function Kpi({ label, value, hint }: { label: string; value: ReactNode; hint?: ReactNode }) {
  return (
    <Card size="sm">
      <CardContent>
        <p className="text-sm text-muted-foreground">{label}</p>
        <p className="mt-1 text-2xl font-semibold tabular-nums text-navy">{value}</p>
        {hint && <p className="mt-1 text-xs text-muted-foreground">{hint}</p>}
      </CardContent>
    </Card>
  );
}

/** Merchant dashboard (spec 6.2): KPI cards, 14-day chart, recent payments, "New payment". */
export default function DashboardPage() {
  const { t } = useTranslation();
  const summary = useDashboard();
  const [newOpen, setNewOpen] = useState(false);
  const [detailId, setDetailId] = useState<number | null>(null);

  const newButton = (
    <Button onClick={() => setNewOpen(true)}>
      <PlusIcon aria-hidden="true" />
      {t('payments.new')}
    </Button>
  );

  return (
    <>
      <PageHeader title={t('dashboard.title')} actions={newButton} />

      {summary.isError ? (
        <ErrorState error={summary.error} onRetry={() => void summary.refetch()} />
      ) : !summary.data ? (
        <div className="grid gap-4">
          <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            {[0, 1, 2, 3].map((i) => (
              <Skeleton key={i} className="h-24" />
            ))}
          </div>
          <Skeleton className="h-80" />
        </div>
      ) : (
        <div className="flex flex-col gap-6">
          <section
            className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4"
            aria-label={t('dashboard.title')}
          >
            <Kpi
              label={t('dashboard.today')}
              value={formatKES(summary.data.totals.today.amount)}
              hint={t('dashboard.last7', {
                amount: formatKES(summary.data.totals.last_7_days.amount),
              })}
            />
            <Kpi
              label={t('dashboard.successRate')}
              value={
                summary.data.success_rate === null
                  ? t('common.notAvailable')
                  : `${summary.data.success_rate}%`
              }
              hint={t('dashboard.successRateHint')}
            />
            <Kpi
              label={t('dashboard.pending')}
              value={summary.data.open_count}
              hint={t('dashboard.pendingHint')}
            />
            <Kpi
              label={t('dashboard.failed')}
              value={summary.data.status_counts.failed + summary.data.status_counts.timeout}
              hint={t('dashboard.failedHint')}
            />
          </section>

          <CollectionsChart daily={summary.data.daily} />

          <Card>
            <CardHeader>
              <CardTitle>{t('dashboard.recent')}</CardTitle>
              <CardDescription className="sr-only">{t('dashboard.recent')}</CardDescription>
              <CardAction>
                <Button variant="ghost" size="sm" asChild>
                  <Link to="/transactions">
                    {t('dashboard.viewAll')}
                    <ArrowRightIcon aria-hidden="true" />
                  </Link>
                </Button>
              </CardAction>
            </CardHeader>
            <CardContent>
              {summary.data.recent.length ? (
                <PaymentsTable payments={summary.data.recent} onOpen={(p) => setDetailId(p.id)} />
              ) : (
                <EmptyState message={t('dashboard.empty')} action={newButton} />
              )}
            </CardContent>
          </Card>
        </div>
      )}

      <NewPaymentSheet open={newOpen} onOpenChange={setNewOpen} />
      <PaymentDetailSheet paymentId={detailId} onClose={() => setDetailId(null)} />
    </>
  );
}
