import { ArrowDownLeftIcon, ArrowUpRightIcon } from 'lucide-react';
import { useSearchParams } from 'react-router';
import { useTranslation } from 'react-i18next';
import { useLedger } from '@/api/ledger';
import { EmptyState } from '@/components/EmptyState';
import { ErrorState } from '@/components/ErrorState';
import { PageHeader } from '@/components/PageHeader';
import { Pager } from '@/components/Pager';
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
import { formatAmount, formatDateTime, formatKES } from '@/lib/format';
import { cn } from '@/lib/utils';

/** Merchant ledger (spec 6.2): balance and every credit/reversal, newest first. */
export default function LedgerPage() {
  const { t, i18n } = useTranslation();
  const [params, setParams] = useSearchParams();
  const page = Number(params.get('page')) || 1;
  const ledger = useLedger(page);
  const locale = i18n.resolvedLanguage === 'sw' ? 'sw-KE' : 'en-KE';

  return (
    <>
      <PageHeader title={t('ledger.title')} description={t('ledger.subtitle')} />

      {ledger.isError ? (
        <ErrorState error={ledger.error} onRetry={() => void ledger.refetch()} />
      ) : !ledger.data ? (
        <div className="grid gap-4">
          <div className="grid gap-4 sm:grid-cols-3">
            {[0, 1, 2].map((i) => (
              <Skeleton key={i} className="h-24" />
            ))}
          </div>
          <Skeleton className="h-64" />
        </div>
      ) : (
        <div className="flex flex-col gap-6">
          <section className="grid gap-4 sm:grid-cols-3" aria-label={t('ledger.balance')}>
            <Card size="sm">
              <CardContent>
                <p className="text-sm text-muted-foreground">{t('ledger.balance')}</p>
                <p className="mt-1 text-2xl font-semibold tabular-nums text-navy">
                  {formatKES(ledger.data.summary.balance)}
                </p>
                <p className="mt-1 text-xs text-muted-foreground">{t('ledger.balanceHint')}</p>
              </CardContent>
            </Card>
            <Card size="sm">
              <CardContent>
                <p className="text-sm text-muted-foreground">{t('ledger.credits')}</p>
                <p className="mt-1 text-2xl font-semibold tabular-nums">
                  {formatKES(ledger.data.summary.credits.amount)}
                </p>
                <p className="mt-1 text-xs text-muted-foreground">
                  {t('ledger.count', { count: ledger.data.summary.credits.count })}
                </p>
              </CardContent>
            </Card>
            <Card size="sm">
              <CardContent>
                <p className="text-sm text-muted-foreground">{t('ledger.reversals')}</p>
                <p className="mt-1 text-2xl font-semibold tabular-nums">
                  {formatKES(ledger.data.summary.reversals.amount)}
                </p>
                <p className="mt-1 text-xs text-muted-foreground">
                  {t('ledger.count', { count: ledger.data.summary.reversals.count })}
                </p>
              </CardContent>
            </Card>
          </section>

          <Card>
            <CardContent>
              {ledger.data.data.length === 0 ? (
                <EmptyState message={t('ledger.empty')} />
              ) : (
                <div
                  aria-busy={ledger.isFetching}
                  // Previous results stay visible while a new filter loads: dim them.
                  className={cn('transition-opacity', ledger.isPlaceholderData && 'opacity-50')}
                >
                  <Table>
                    <TableHeader>
                      <TableRow>
                        <TableHead className="hidden sm:table-cell">
                          {t('ledger.table.date')}
                        </TableHead>
                        <TableHead>{t('ledger.table.type')}</TableHead>
                        <TableHead>{t('ledger.table.reference')}</TableHead>
                        <TableHead className="hidden md:table-cell">
                          {t('ledger.table.receipt')}
                        </TableHead>
                        <TableHead className="text-right">
                          {t('ledger.table.amount')}{' '}
                          <span className="font-normal text-muted-foreground">(KES)</span>
                        </TableHead>
                        <TableHead className="hidden text-right sm:table-cell">
                          {t('ledger.table.balance')}{' '}
                          <span className="font-normal text-muted-foreground">(KES)</span>
                        </TableHead>
                      </TableRow>
                    </TableHeader>
                    <TableBody>
                      {ledger.data.data.map((entry) => {
                        const credit = entry.type === 'credit';
                        const Icon = credit ? ArrowDownLeftIcon : ArrowUpRightIcon;
                        return (
                          <TableRow key={entry.id}>
                            <TableCell className="hidden whitespace-nowrap text-muted-foreground sm:table-cell">
                              {formatDateTime(entry.created_at, locale)}
                            </TableCell>
                            <TableCell>
                              <span
                                className={cn(
                                  'inline-flex items-center gap-1 text-sm font-medium',
                                  credit ? 'text-tone-success' : 'text-tone-danger',
                                )}
                              >
                                <Icon className="size-4" aria-hidden="true" />
                                {t(`ledger.type.${entry.type}`)}
                              </span>
                            </TableCell>
                            <TableCell>
                              <span className="font-medium">{entry.payment.reference}</span>
                              <span className="block text-xs text-muted-foreground sm:hidden">
                                {formatDateTime(entry.created_at, locale)}
                              </span>
                            </TableCell>
                            <TableCell className="hidden font-mono text-xs md:table-cell">
                              {entry.payment.mpesa_receipt ?? ''}
                            </TableCell>
                            <TableCell className="text-right font-medium tabular-nums">
                              {credit ? '+' : '−'}
                              {formatAmount(Math.abs(entry.amount))}
                            </TableCell>
                            <TableCell className="hidden text-right tabular-nums sm:table-cell">
                              {formatAmount(entry.balance_after)}
                            </TableCell>
                          </TableRow>
                        );
                      })}
                    </TableBody>
                  </Table>
                  <Pager meta={ledger.data.meta} onPage={(p) => setParams({ page: String(p) })} />
                </div>
              )}
            </CardContent>
          </Card>
        </div>
      )}
    </>
  );
}
