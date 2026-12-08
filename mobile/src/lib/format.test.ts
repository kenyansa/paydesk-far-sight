import type { Payment } from '@paydesk/shared';
import i18n from '@/i18n';
import {
  formatCountdown,
  formatDateTime,
  formatKes,
  maskPhone,
  receiptText,
  secondsLeft,
} from './format';

describe('format helpers', () => {
  it('groups whole shillings', () => {
    expect(formatKes(1)).toBe('1');
    expect(formatKes(1500)).toBe('1,500');
    expect(formatKes(250000)).toBe('250,000');
  });

  it('shows timestamps in Nairobi time (UTC+3)', () => {
    expect(formatDateTime('2026-12-08T21:30:00Z')).toBe('09 Dec 2026, 00:30');
    expect(formatDateTime('2026-08-01T09:05:00Z', 'sw')).toBe('01 Ago 2026, 12:05');
    expect(formatDateTime(null)).toBe('—');
  });

  it('counts down to the STK expiry and never goes negative', () => {
    const now = Date.parse('2026-12-08T10:00:00Z');
    expect(secondsLeft('2026-12-08T10:02:00Z', now)).toBe(120);
    expect(secondsLeft('2026-12-08T09:59:00Z', now)).toBe(0);
    expect(secondsLeft(null, now)).toBeNull();
    expect(formatCountdown(95)).toBe('1:35');
    expect(formatCountdown(5)).toBe('0:05');
  });

  it('builds a shareable receipt with a masked phone', () => {
    const payment = {
      amount: 1500,
      reference: 'INV-2041',
      mpesa_receipt: 'TLK3XYZ123',
      payer_phone: '254712345678',
      paid_at: '2026-12-08T07:00:00Z',
      created_at: '2026-12-08T06:59:00Z',
      merchant: { id: 1, business_name: 'Mama Mboga Ltd' },
    } as Payment;

    expect(maskPhone('254712345678')).toBe('2547•••••678');
    const text = receiptText(payment, i18n.t, 'en');
    expect(text).toContain('Paid to: Mama Mboga Ltd');
    expect(text).toContain('Amount: KES 1,500');
    expect(text).toContain('M-Pesa receipt: TLK3XYZ123');
    expect(text).toContain('08 Dec 2026, 10:00');
    expect(text).not.toContain('254712345678');
  });
});
