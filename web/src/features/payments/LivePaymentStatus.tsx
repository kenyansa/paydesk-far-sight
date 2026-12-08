import { CheckCircle2Icon, Loader2Icon, RotateCcwIcon, XCircleIcon } from 'lucide-react';
import { useEffect, useRef } from 'react';
import { useTranslation } from 'react-i18next';
import { toast } from 'sonner';
import { RETRYABLE_PAYMENT_STATUSES, type Payment } from '@paydesk/shared';
import { invalidatePaymentLists, usePayment, useRetryPayment } from '@/api/payments';
import { newIdempotencyKey } from '@/api/client';
import { ErrorState } from '@/components/ErrorState';
import { StatusPill } from '@/components/StatusPill';
import { Button } from '@/components/ui/button';
import { errorMessage } from '@/lib/errors';
import { formatCountdown, formatKES } from '@/lib/format';
import { useCountdown } from './useCountdown';

/**
 * Live status panel after "Send payment request" (spec 6.2): polls every 3 s,
 * shows the prompt's countdown, then the receipt or a clear failure reason
 * with Retry (a new STK Push, new Idempotency-Key).
 */
export function LivePaymentStatus({
  paymentId,
  onRetried,
  onNew,
}: {
  paymentId: number;
  onRetried: (payment: Payment) => void;
  onNew: () => void;
}) {
  const { t } = useTranslation();
  const query = usePayment(paymentId);
  const retry = useRetryPayment();
  const payment = query.data;
  const secondsLeft = useCountdown(payment?.status === 'pending' ? payment.expires_at : null);

  // When the outcome lands, refresh lists/KPIs once.
  const settled = useRef(false);
  useEffect(() => {
    if (payment?.is_terminal && !settled.current) {
      settled.current = true;
      invalidatePaymentLists();
    }
  }, [payment?.is_terminal]);

  if (query.isError) return <ErrorState error={query.error} onRetry={() => void query.refetch()} />;
  if (!payment) {
    return (
      <div role="status" className="flex items-center gap-2 py-8 text-muted-foreground">
        <Loader2Icon className="size-5 animate-spin" aria-hidden="true" />
        {t('app.loading')}
      </div>
    );
  }

  const waiting = payment.status === 'initiated' || payment.status === 'pending';

  return (
    <div className="flex flex-col gap-4">
      <div className="rounded-lg border bg-muted/40 p-4">
        <p className="text-sm text-muted-foreground">{payment.reference}</p>
        <p className="text-2xl font-semibold tabular-nums">{formatKES(payment.amount)}</p>
        <p className="text-sm text-muted-foreground tabular-nums">{payment.payer_phone}</p>
      </div>

      {/* Announced to screen readers as the status changes. */}
      <div aria-live="polite" className="flex flex-col items-center gap-3 py-4 text-center">
        {waiting && (
          <>
            <Loader2Icon className="size-10 animate-spin text-brand" aria-hidden="true" />
            <p className="font-medium">
              {payment.status === 'initiated' ? t('payments.sendingPush') : t('payments.waiting')}
            </p>
            {secondsLeft !== null && (
              <p className="text-sm text-muted-foreground tabular-nums">
                {t('payments.expiresIn', { time: formatCountdown(secondsLeft) })}
              </p>
            )}
          </>
        )}

        {payment.status === 'success' && (
          <>
            <CheckCircle2Icon className="size-12 text-tone-success" aria-hidden="true" />
            <p className="text-lg font-semibold">{t('payments.received')}</p>
            {payment.mpesa_receipt && (
              <p className="font-mono text-sm">
                {t('payments.receipt', { receipt: payment.mpesa_receipt })}
              </p>
            )}
          </>
        )}

        {payment.is_terminal && payment.status !== 'success' && (
          <>
            <XCircleIcon className="size-12 text-tone-danger" aria-hidden="true" />
            <p className="text-lg font-semibold">{t('payments.failedTitle')}</p>
            {payment.failure_reason && (
              <p className="text-sm text-muted-foreground">{payment.failure_reason}</p>
            )}
          </>
        )}

        <StatusPill kind="payment" status={payment.status} />
      </div>

      {payment.is_terminal && (
        <div className="flex flex-wrap justify-center gap-2">
          {RETRYABLE_PAYMENT_STATUSES.includes(payment.status) && (
            <Button
              disabled={retry.isPending}
              onClick={() =>
                retry.mutate(
                  { id: payment.id, idempotencyKey: newIdempotencyKey() },
                  {
                    onSuccess: (r) => onRetried(r.data),
                    onError: (e) => toast.error(errorMessage(e, t)),
                  },
                )
              }
            >
              <RotateCcwIcon aria-hidden="true" />
              {t('payments.retry')}
            </Button>
          )}
          <Button variant="outline" onClick={onNew}>
            {t('payments.another')}
          </Button>
        </div>
      )}
    </div>
  );
}
