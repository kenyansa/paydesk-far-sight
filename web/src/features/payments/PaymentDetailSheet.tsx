import { RotateCcwIcon } from 'lucide-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { toast } from 'sonner';
import { usePayment, useReversePayment } from '@/api/payments';
import { ErrorState } from '@/components/ErrorState';
import { ReasonDialog } from '@/components/ReasonDialog';
import { StatusPill } from '@/components/StatusPill';
import { Button } from '@/components/ui/button';
import { Separator } from '@/components/ui/separator';
import {
  Sheet,
  SheetContent,
  SheetDescription,
  SheetHeader,
  SheetTitle,
} from '@/components/ui/sheet';
import { Skeleton } from '@/components/ui/skeleton';
import { errorMessage } from '@/lib/errors';
import { formatAmount, formatDateTime, formatKES } from '@/lib/format';

/**
 * Transaction detail drawer with the event timeline (spec 6.2). Polls while
 * open payments change. Admins can reverse a successful payment here.
 */
export function PaymentDetailSheet({
  paymentId,
  scope = 'merchant',
  onClose,
}: {
  paymentId: number | null;
  scope?: 'merchant' | 'admin';
  onClose: () => void;
}) {
  const { t, i18n } = useTranslation();
  const query = usePayment(paymentId, scope);
  const p = query.data;
  const locale = i18n.resolvedLanguage === 'sw' ? 'sw-KE' : 'en-KE';
  const reverse = useReversePayment();
  const [reversing, setReversing] = useState(false);

  const rows: [string, string | null | undefined][] = p
    ? [
        [t('payments.table.phone'), p.payer_phone],
        [t('payments.table.receipt'), p.mpesa_receipt],
        [t('payments.detail.description'), p.description],
        [t('payments.detail.failureReason'), p.failure_reason],
        [t('payments.detail.createdAt'), formatDateTime(p.created_at, locale)],
        [t('payments.detail.paidAt'), p.paid_at ? formatDateTime(p.paid_at, locale) : null],
        [t('payments.detail.checkoutId'), p.checkout_request_id],
        ...(p.merchant
          ? ([[t('payments.table.merchant'), p.merchant.business_name]] as [string, string][])
          : []),
      ]
    : [];

  return (
    <Sheet open={paymentId !== null} onOpenChange={(open) => !open && onClose()}>
      <SheetContent className="w-full overflow-y-auto sm:max-w-md">
        <SheetHeader>
          <SheetTitle>
            {p ? t('payments.detail.title', { reference: p.reference }) : t('app.loading')}
          </SheetTitle>
          <SheetDescription className="sr-only">{t('payments.detail.timeline')}</SheetDescription>
        </SheetHeader>
        <div className="flex flex-col gap-5 px-4 pb-6">
          {query.isError && <ErrorState error={query.error} onRetry={() => void query.refetch()} />}
          {query.isPending && <Skeleton className="h-64" />}
          {p && (
            <>
              <div className="flex items-center justify-between gap-3">
                <p className="text-2xl font-semibold tabular-nums">{formatKES(p.amount)}</p>
                <StatusPill kind="payment" status={p.status} />
              </div>
              {scope === 'admin' && p.status === 'success' && (
                <Button variant="outline" className="self-start" onClick={() => setReversing(true)}>
                  <RotateCcwIcon aria-hidden="true" />
                  {t('payments.reverse.action')}
                </Button>
              )}
              <dl className="grid grid-cols-[auto_1fr] gap-x-4 gap-y-2 text-sm">
                {rows
                  .filter(([, value]) => value)
                  .map(([label, value]) => (
                    <div key={label} className="contents">
                      <dt className="text-muted-foreground">{label}</dt>
                      <dd className="break-all">{value}</dd>
                    </div>
                  ))}
              </dl>
              <Separator />
              <section aria-labelledby="timeline-heading">
                <h3 id="timeline-heading" className="mb-3 text-sm">
                  {t('payments.detail.timeline')}
                </h3>
                <ol className="relative flex flex-col gap-4 border-l pl-5">
                  {(p.events ?? []).map((event) => (
                    <li key={event.id} className="relative">
                      <span
                        className="absolute top-1.5 -left-[25px] size-2.5 rounded-full border-2 border-card bg-brand"
                        aria-hidden="true"
                      />
                      <div className="flex flex-wrap items-center gap-2">
                        <StatusPill kind="payment" status={event.to_status} />
                        <span className="text-xs text-muted-foreground">
                          {t(`payments.source.${event.source}`)}
                        </span>
                      </div>
                      <time
                        className="mt-1 block text-xs text-muted-foreground"
                        dateTime={event.created_at}
                      >
                        {formatDateTime(event.created_at, locale)}
                      </time>
                      {typeof event.payload?.receipt === 'string' && (
                        <p className="font-mono text-xs">{event.payload.receipt}</p>
                      )}
                      {typeof event.payload?.result_desc === 'string' && (
                        <p className="text-xs text-muted-foreground">{event.payload.result_desc}</p>
                      )}
                    </li>
                  ))}
                </ol>
              </section>
            </>
          )}
        </div>
      </SheetContent>
      {p && (
        <ReasonDialog
          open={reversing}
          onOpenChange={setReversing}
          title={t('payments.reverse.title', { reference: p.reference })}
          description={t('payments.reverse.body', { amount: formatAmount(p.amount) })}
          confirmLabel={t('payments.reverse.confirm')}
          pending={reverse.isPending}
          onConfirm={(reason) =>
            reverse.mutate(
              { id: p.id, reason },
              {
                onSuccess: () => {
                  toast.success(t('payments.reverse.done'));
                  setReversing(false);
                },
                onError: (e) => toast.error(errorMessage(e, t)),
              },
            )
          }
        />
      )}
    </Sheet>
  );
}
