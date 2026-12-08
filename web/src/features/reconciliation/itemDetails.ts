import type { TFunction } from 'i18next';
import type { ReconciliationItem } from '@paydesk/shared';
import { formatAmount } from '@/lib/format';

/** The facts behind one mismatch, as short readable lines (details JSON → text). */
export function itemDetails(item: ReconciliationItem, t: TFunction): string[] {
  const d = item.details as Record<string, unknown>;
  const str = (key: string) => (typeof d[key] === 'string' ? (d[key] as string) : undefined);
  const num = (key: string) => (typeof d[key] === 'number' ? (d[key] as number) : undefined);
  const lines: string[] = [];

  if (str('reason') === 'no_matching_payment') {
    lines.push(
      t('reconciliation.detail.noMatchingPayment', { checkout: str('checkout_request_id') ?? '?' }),
    );
  }
  if (str('payment_status')) {
    lines.push(
      t('reconciliation.detail.paymentStatus', {
        status: t(`status.payment.${str('payment_status')}`),
      }),
    );
  }
  if (str('receipt')) lines.push(t('reconciliation.detail.receipt', { receipt: str('receipt') }));
  if (str('settled_by')) {
    lines.push(
      t('reconciliation.detail.settledBy', { source: t(`payments.source.${str('settled_by')}`) }),
    );
  }
  if (item.type === 'amount_mismatch' && str('source')) {
    const actual = num('actual');
    lines.push(
      t('reconciliation.detail.expectedActual', {
        source: t(`reconciliation.detail.source.${str('source')}`),
        expected: formatAmount(num('expected') ?? 0),
        actual:
          actual === undefined ? t('reconciliation.detail.missing') : `KES ${formatAmount(actual)}`,
      }),
    );
  }
  if (num('held_by_payment_id') !== undefined) {
    lines.push(t('reconciliation.detail.heldBy', { id: num('held_by_payment_id') }));
  }
  if (num('minutes_overdue') !== undefined) {
    lines.push(t('reconciliation.detail.overdue', { minutes: num('minutes_overdue') }));
  }
  return lines;
}
