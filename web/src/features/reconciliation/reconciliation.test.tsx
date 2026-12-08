import { render, screen } from '@testing-library/react';
import i18n from 'i18next';
import { reconciliationRunSchema, type ReconciliationItem } from '@paydesk/shared';
import { MismatchChip } from '@/components/MismatchChip';
import { todayInNairobi } from '@/lib/format';
import { itemDetails } from './itemDetails';

function item(partial: Partial<ReconciliationItem>): ReconciliationItem {
  return {
    id: 1,
    run_id: 1,
    type: 'amount_mismatch',
    details: {},
    payment: null,
    callback_id: null,
    resolved_at: null,
    resolved_by: null,
    resolution_note: null,
    created_at: '2026-12-08T09:00:00Z',
    ...partial,
  };
}

describe('reconciliation UI helpers', () => {
  const t = i18n.t.bind(i18n);

  it('describes an amount mismatch, including a missing ledger entry', () => {
    expect(
      itemDetails(item({ details: { source: 'callback', expected: 1500, actual: 1000 } }), t),
    ).toEqual(['Callback: expected KES 1,500, found KES 1,000']);
    expect(itemDetails(item({ details: { source: 'ledger_credit', expected: 700 } }), t)).toEqual([
      'Ledger credit: expected KES 700, found missing',
    ]);
  });

  it('describes callback, receipt and stuck findings', () => {
    expect(
      itemDetails(
        item({
          type: 'callback_success_payment_not_success',
          details: {
            reason: 'no_matching_payment',
            checkout_request_id: 'ws_CO_X',
            receipt: 'SKX1',
          },
        }),
        t,
      ),
    ).toEqual(['Checkout ws_CO_X matches no payment', 'Receipt SKX1']);
    expect(
      itemDetails(
        item({
          type: 'payment_success_no_callback',
          details: { settled_by: 'sweeper', payment_status: 'success' },
        }),
        t,
      ),
    ).toEqual(['PayDesk status: Paid', 'Settled by: Status check']);
    expect(
      itemDetails(item({ type: 'stuck_pending', details: { minutes_overdue: 10 } }), t),
    ).toEqual(['10 min past expiry']);
  });

  it('labels mismatch types with an icon and tone', () => {
    const { container } = render(<MismatchChip type="duplicate_receipt" />);
    expect(screen.getByText('Duplicate receipt')).toBeInTheDocument();
    expect(container.querySelector('svg')).not.toBeNull();
    expect(container.firstChild).toHaveAttribute('data-tone', 'danger');
  });

  it('validates run ranges like the API', () => {
    expect(
      reconciliationRunSchema.safeParse({ from: '2026-12-01', to: '2026-12-08' }).success,
    ).toBe(true);
    expect(
      reconciliationRunSchema.safeParse({ from: '2026-12-08', to: '2026-12-01' }).success,
    ).toBe(false);
    expect(
      reconciliationRunSchema.safeParse({ from: '2026-01-01', to: '2026-12-08' }).success,
    ).toBe(false);
    expect(
      reconciliationRunSchema.safeParse({ from: '2026-09-08', to: '2026-12-08' }).success,
    ).toBe(true); // 92 days
  });

  it('knows the Nairobi date (UTC+3)', () => {
    expect(todayInNairobi(new Date('2026-12-08T21:30:00Z'))).toBe('2026-12-09');
    expect(todayInNairobi(new Date('2026-12-08T20:59:00Z'))).toBe('2026-12-08');
  });
});
