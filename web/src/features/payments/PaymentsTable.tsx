import { useTranslation } from 'react-i18next';
import type { Payment } from '@paydesk/shared';
import { StatusPill } from '@/components/StatusPill';
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from '@/components/ui/table';
import { formatAmount, formatDateTime } from '@/lib/format';

/** Payments table. Rows open the detail drawer (click or Enter). */
export function PaymentsTable({
  payments,
  onOpen,
  showMerchant = false,
}: {
  payments: Payment[];
  onOpen: (payment: Payment) => void;
  showMerchant?: boolean;
}) {
  const { t, i18n } = useTranslation();
  const locale = i18n.resolvedLanguage === 'sw' ? 'sw-KE' : 'en-KE';

  return (
    <Table>
      <TableHeader>
        <TableRow>
          <TableHead className="hidden sm:table-cell">{t('payments.table.date')}</TableHead>
          <TableHead>{t('payments.table.reference')}</TableHead>
          {showMerchant && <TableHead>{t('payments.table.merchant')}</TableHead>}
          <TableHead className="hidden md:table-cell">{t('payments.table.phone')}</TableHead>
          <TableHead className="text-right">
            {t('payments.table.amount')}{' '}
            <span className="font-normal text-muted-foreground">(KES)</span>
          </TableHead>
          <TableHead>{t('payments.table.status')}</TableHead>
          <TableHead className="hidden lg:table-cell">{t('payments.table.receipt')}</TableHead>
        </TableRow>
      </TableHeader>
      <TableBody>
        {payments.map((p) => (
          <TableRow
            key={p.id}
            tabIndex={0}
            className="cursor-pointer focus-visible:bg-muted"
            onClick={() => onOpen(p)}
            onKeyDown={(e) => {
              if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                onOpen(p);
              }
            }}
            aria-label={t('payments.detail.title', { reference: p.reference })}
          >
            <TableCell className="hidden whitespace-nowrap text-muted-foreground sm:table-cell">
              {formatDateTime(p.created_at, locale)}
            </TableCell>
            <TableCell>
              <span className="font-medium">{p.reference}</span>
              {/* On phones the date column is hidden: show it under the reference. */}
              <span className="block text-xs text-muted-foreground sm:hidden">
                {formatDateTime(p.created_at, locale)}
              </span>
            </TableCell>
            {showMerchant && <TableCell>{p.merchant?.business_name}</TableCell>}
            <TableCell className="hidden tabular-nums md:table-cell">{p.payer_phone}</TableCell>
            <TableCell className="text-right font-medium tabular-nums">
              {formatAmount(p.amount)}
            </TableCell>
            <TableCell>
              <StatusPill kind="payment" status={p.status} />
            </TableCell>
            <TableCell className="hidden font-mono text-xs lg:table-cell">
              {p.mpesa_receipt ?? ''}
            </TableCell>
          </TableRow>
        ))}
      </TableBody>
    </Table>
  );
}
