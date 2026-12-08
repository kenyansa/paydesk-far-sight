import { DownloadIcon, PlusIcon, XIcon } from 'lucide-react';
import { useEffect, useState } from 'react';
import { useSearchParams } from 'react-router';
import { useTranslation } from 'react-i18next';
import { PAYMENT_STATUSES, type PaymentFilters, type PaymentStatus } from '@paydesk/shared';
import { toast } from 'sonner';
import { useExportPayments, usePayments } from '@/api/payments';
import { EmptyState } from '@/components/EmptyState';
import { ErrorState } from '@/components/ErrorState';
import { PageHeader } from '@/components/PageHeader';
import { Pager } from '@/components/Pager';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select';
import { Skeleton } from '@/components/ui/skeleton';
import { errorMessage } from '@/lib/errors';
import { cn } from '@/lib/utils';
import { NewPaymentSheet } from './NewPaymentSheet';
import { PaymentDetailSheet } from './PaymentDetailSheet';
import { PaymentsTable } from './PaymentsTable';

const ALL = 'all';

/**
 * Transactions (spec 6.2): filter by status, dates and search; rows open the
 * detail drawer. Filters live in the URL so a view can be shared or reloaded.
 * The admin version (scope="admin") lists every merchant's payments.
 */
export default function TransactionsPage({ scope = 'merchant' }: { scope?: 'merchant' | 'admin' }) {
  const { t } = useTranslation();
  const [params, setParams] = useSearchParams();
  const [search, setSearch] = useState(params.get('q') ?? '');
  const [detailId, setDetailId] = useState<number | null>(null);
  const [newOpen, setNewOpen] = useState(false);

  const filters: PaymentFilters = {
    q: params.get('q') || undefined,
    status: (params.get('status') as PaymentStatus | null) ?? undefined,
    from: params.get('from') || undefined,
    to: params.get('to') || undefined,
    page: Number(params.get('page')) || 1,
    per_page: 20,
  };

  function update(changes: Record<string, string | undefined>) {
    setParams(
      (prev) => {
        const next = new URLSearchParams(prev);
        for (const [key, value] of Object.entries(changes)) {
          if (value) next.set(key, value);
          else next.delete(key);
        }
        if (!('page' in changes)) next.delete('page'); // a new filter starts at page 1
        return next;
      },
      { replace: true },
    );
  }

  // Search waits for a pause in typing (fewer requests on slow links).
  useEffect(() => {
    const current = params.get('q') ?? '';
    if (search.trim() === current) return;
    const timer = window.setTimeout(() => update({ q: search.trim() || undefined }), 350);
    return () => window.clearTimeout(timer);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [search]);

  const list = usePayments(filters, scope);
  const exporter = useExportPayments(scope);
  const hasFilters = Boolean(filters.q || filters.status || filters.from || filters.to);

  return (
    <>
      <PageHeader
        title={scope === 'admin' ? t('admin.transactions.title') : t('nav.transactions')}
        description={scope === 'admin' ? t('admin.transactions.subtitle') : undefined}
        actions={
          <>
            <Button
              variant="outline"
              disabled={exporter.isPending}
              onClick={() =>
                exporter.mutate(filters, {
                  onSuccess: () => toast.success(t('payments.exported')),
                  onError: (e) => toast.error(errorMessage(e, t)),
                })
              }
            >
              <DownloadIcon aria-hidden="true" />
              {exporter.isPending ? t('payments.exporting') : t('payments.export')}
            </Button>
            {scope === 'merchant' && (
              <Button onClick={() => setNewOpen(true)}>
                <PlusIcon aria-hidden="true" />
                {t('payments.new')}
              </Button>
            )}
          </>
        }
      />

      <Card>
        <CardContent className="flex flex-col gap-4">
          <div className="flex flex-wrap items-end gap-3">
            <div className="flex min-w-56 flex-1 flex-col gap-1.5">
              <Label htmlFor="q">{t('common.search')}</Label>
              <Input
                id="q"
                type="search"
                placeholder={t('payments.filters.search')}
                value={search}
                onChange={(e) => setSearch(e.target.value)}
              />
            </div>
            <div className="flex flex-col gap-1.5">
              <Label htmlFor="status">{t('payments.filters.status')}</Label>
              <Select
                value={filters.status ?? ALL}
                onValueChange={(v) => update({ status: v === ALL ? undefined : v })}
              >
                <SelectTrigger id="status" className="w-40">
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  <SelectItem value={ALL}>{t('common.all')}</SelectItem>
                  {PAYMENT_STATUSES.map((s) => (
                    <SelectItem key={s} value={s}>
                      {t(`status.payment.${s}`)}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
            </div>
            <div className="flex flex-col gap-1.5">
              <Label htmlFor="from">{t('payments.filters.from')}</Label>
              <Input
                id="from"
                type="date"
                className="w-40"
                value={filters.from ?? ''}
                max={filters.to}
                onChange={(e) => update({ from: e.target.value || undefined })}
              />
            </div>
            <div className="flex flex-col gap-1.5">
              <Label htmlFor="to">{t('payments.filters.to')}</Label>
              <Input
                id="to"
                type="date"
                className="w-40"
                value={filters.to ?? ''}
                min={filters.from}
                onChange={(e) => update({ to: e.target.value || undefined })}
              />
            </div>
            {hasFilters && (
              <Button
                variant="ghost"
                onClick={() => {
                  setSearch('');
                  setParams(new URLSearchParams(), { replace: true });
                }}
              >
                <XIcon aria-hidden="true" />
                {t('payments.filters.clear')}
              </Button>
            )}
          </div>

          {list.isError ? (
            <ErrorState error={list.error} onRetry={() => void list.refetch()} />
          ) : !list.data ? (
            <div className="flex flex-col gap-2">
              {[0, 1, 2, 3, 4].map((i) => (
                <Skeleton key={i} className="h-10" />
              ))}
            </div>
          ) : list.data.data.length === 0 ? (
            <EmptyState message={hasFilters ? t('payments.empty') : t('dashboard.empty')} />
          ) : (
            <div
              aria-busy={list.isFetching}
              // Previous results stay visible while a new filter loads: dim them.
              className={cn('transition-opacity', list.isPlaceholderData && 'opacity-50')}
            >
              <PaymentsTable
                payments={list.data.data}
                onOpen={(p) => setDetailId(p.id)}
                showMerchant={scope === 'admin'}
              />
              <Pager meta={list.data.meta} onPage={(page) => update({ page: String(page) })} />
            </div>
          )}
        </CardContent>
      </Card>

      {scope === 'merchant' && <NewPaymentSheet open={newOpen} onOpenChange={setNewOpen} />}
      <PaymentDetailSheet paymentId={detailId} scope={scope} onClose={() => setDetailId(null)} />
    </>
  );
}
