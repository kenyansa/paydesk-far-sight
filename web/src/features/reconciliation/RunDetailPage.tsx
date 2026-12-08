import { ArrowLeftIcon, CheckCircle2Icon } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { Link, useParams, useSearchParams } from 'react-router';
import { useTranslation } from 'react-i18next';
import { toast } from 'sonner';
import { MISMATCH_TYPES, type ReconciliationItem } from '@paydesk/shared';
import { useReconciliationRun, useResolveItem, type ItemFilter } from '@/api/reconciliation';
import { EmptyState } from '@/components/EmptyState';
import { ErrorState } from '@/components/ErrorState';
import { MismatchChip } from '@/components/MismatchChip';
import { PageHeader } from '@/components/PageHeader';
import { ReasonDialog } from '@/components/ReasonDialog';
import { StatusPill } from '@/components/StatusPill';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Skeleton } from '@/components/ui/skeleton';
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from '@/components/ui/table';
import { Tabs, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { PaymentDetailSheet } from '@/features/payments/PaymentDetailSheet';
import { errorMessage } from '@/lib/errors';
import { formatAmount, formatDateTime } from '@/lib/format';
import { itemDetails } from './itemDetails';

function Tile({ label, value }: { label: string; value: ReactNode }) {
  return (
    <Card size="sm">
      <CardContent>
        <p className="text-sm text-muted-foreground">{label}</p>
        <p className="mt-1 text-2xl font-semibold tabular-nums text-navy">{value}</p>
      </CardContent>
    </Card>
  );
}

/**
 * One reconciliation run (spec 6.2): summary tiles (checked, matched,
 * mismatches), counts per type, and the mismatch table with Resolve.
 */
export default function RunDetailPage() {
  const { t, i18n } = useTranslation();
  const id = Number(useParams().id);
  const [params, setParams] = useSearchParams();
  const raw = params.get('status');
  const filter: ItemFilter = raw === 'resolved' ? 'resolved' : raw === 'all' ? undefined : 'open';
  const run = useReconciliationRun(id, filter);
  const resolve = useResolveItem();
  const [resolving, setResolving] = useState<ReconciliationItem | null>(null);
  const [paymentId, setPaymentId] = useState<number | null>(null);
  const locale = i18n.resolvedLanguage === 'sw' ? 'sw-KE' : 'en-KE';

  if (run.isError) return <ErrorState error={run.error} onRetry={() => void run.refetch()} />;
  if (!run.data) return <Skeleton className="h-96" />;
  const r = run.data;

  return (
    <div className="flex flex-col gap-6">
      <Button variant="ghost" size="sm" asChild className="self-start">
        <Link to="/admin/reconciliation">
          <ArrowLeftIcon aria-hidden="true" />
          {t('reconciliation.back')}
        </Link>
      </Button>

      <PageHeader
        title={t('reconciliation.detailTitle', { id: r.id })}
        description={`${t('reconciliation.range', { from: r.from_date, to: r.to_date })} · ${
          r.run_by?.name ?? t('reconciliation.nightly')
        } · ${formatDateTime(r.created_at, locale)}`}
        actions={<StatusPill kind="reconciliation" status={r.status} />}
      />

      <section
        className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4"
        aria-label={t('reconciliation.title')}
      >
        <Tile label={t('reconciliation.checked')} value={r.total_checked} />
        <Tile label={t('reconciliation.matched')} value={r.matched} />
        <Tile label={t('reconciliation.mismatches')} value={r.total_mismatches} />
        <Tile label={t('reconciliation.open')} value={r.open_count} />
      </section>

      {r.total_mismatches > 0 && (
        <ul className="flex flex-wrap gap-2" aria-label={t('reconciliation.table.type')}>
          {MISMATCH_TYPES.filter((type) => r.by_type[type]).map((type) => (
            <li key={type} className="flex items-center gap-1.5 text-sm">
              <MismatchChip type={type} />
              <span className="tabular-nums text-muted-foreground">× {r.by_type[type]}</span>
            </li>
          ))}
        </ul>
      )}

      <Card>
        <CardContent className="flex flex-col gap-4">
          <Tabs
            value={filter ?? 'all'}
            onValueChange={(v) => setParams(v === 'open' ? {} : { status: v }, { replace: true })}
          >
            <TabsList>
              <TabsTrigger value="open">{t('reconciliation.filterOpen')}</TabsTrigger>
              <TabsTrigger value="resolved">{t('reconciliation.filterResolved')}</TabsTrigger>
              <TabsTrigger value="all">{t('reconciliation.filterAll')}</TabsTrigger>
            </TabsList>
          </Tabs>

          {r.items.length === 0 ? (
            <EmptyState message={t('reconciliation.noItems')} />
          ) : (
            <div aria-busy={run.isFetching}>
              <Table>
                <TableHeader>
                  <TableRow>
                    <TableHead>{t('reconciliation.table.type')}</TableHead>
                    <TableHead>{t('reconciliation.table.payment')}</TableHead>
                    <TableHead className="hidden md:table-cell">
                      {t('reconciliation.table.details')}
                    </TableHead>
                    <TableHead>{t('reconciliation.table.status')}</TableHead>
                  </TableRow>
                </TableHeader>
                <TableBody>
                  {r.items.map((item) => (
                    <TableRow key={item.id} className="align-top">
                      <TableCell>
                        <MismatchChip type={item.type} />
                      </TableCell>
                      <TableCell className="whitespace-normal">
                        {item.payment ? (
                          <button
                            type="button"
                            className="text-left"
                            onClick={() => setPaymentId(item.payment!.id)}
                            aria-label={t('payments.detail.title', {
                              reference: item.payment.reference,
                            })}
                          >
                            <span className="font-medium text-primary underline-offset-4 hover:underline">
                              {item.payment.reference}
                            </span>
                            <span className="block text-xs text-muted-foreground">
                              {item.payment.merchant?.business_name} · KES{' '}
                              {formatAmount(item.payment.amount)}
                            </span>
                            <StatusPill
                              kind="payment"
                              status={item.payment.status}
                              className="mt-1"
                            />
                          </button>
                        ) : (
                          <span className="text-muted-foreground">
                            {t('reconciliation.noPayment')}
                          </span>
                        )}
                      </TableCell>
                      <TableCell className="hidden whitespace-normal md:table-cell">
                        <ul className="text-sm">
                          {itemDetails(item, t).map((line) => (
                            <li key={line}>{line}</li>
                          ))}
                        </ul>
                      </TableCell>
                      <TableCell className="whitespace-normal">
                        {item.resolved_at ? (
                          <div className="max-w-64 text-sm">
                            <span className="inline-flex items-center gap-1 font-medium text-tone-success">
                              <CheckCircle2Icon className="size-4" aria-hidden="true" />
                              {t('reconciliation.resolved')}
                            </span>
                            <p className="text-xs text-muted-foreground">
                              {t('reconciliation.resolvedBy', {
                                name: item.resolved_by?.name ?? '',
                              })}{' '}
                              · {formatDateTime(item.resolved_at, locale)}
                            </p>
                            <p className="mt-1">{item.resolution_note}</p>
                          </div>
                        ) : (
                          <Button size="sm" variant="outline" onClick={() => setResolving(item)}>
                            {t('reconciliation.resolve')}
                          </Button>
                        )}
                      </TableCell>
                    </TableRow>
                  ))}
                </TableBody>
              </Table>
            </div>
          )}
        </CardContent>
      </Card>

      <ReasonDialog
        open={resolving !== null}
        onOpenChange={(open) => !open && setResolving(null)}
        title={t('reconciliation.resolveTitle')}
        description={
          resolving
            ? `${t(`reconciliation.type.${resolving.type}`)}${resolving.payment ? ` · ${resolving.payment.reference}` : ''}. ${t('reconciliation.resolveBody')}`
            : ''
        }
        fieldLabel={t('reconciliation.note')}
        confirmLabel={t('reconciliation.resolve')}
        confirmVariant="default"
        pending={resolve.isPending}
        onConfirm={(note) =>
          resolving &&
          resolve.mutate(
            { id: resolving.id, note },
            {
              onSuccess: () => {
                toast.success(t('reconciliation.resolvedDone'));
                setResolving(null);
              },
              onError: (e) => toast.error(errorMessage(e, t)),
            },
          )
        }
      />
      <PaymentDetailSheet paymentId={paymentId} scope="admin" onClose={() => setPaymentId(null)} />
    </div>
  );
}
