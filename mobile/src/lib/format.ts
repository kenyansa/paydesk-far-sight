/**
 * Display helpers. Money is whole KES (integers, CLAUDE.md), so formatting is
 * only digit grouping. Dates show in Nairobi time.
 */
import type { TFunction } from 'i18next';
import type { Payment } from '@paydesk/shared';

/** 1500 → "1,500". */
export function formatKes(amount: number): string {
  return Math.trunc(amount)
    .toString()
    .replace(/\B(?=(\d{3})+(?!\d))/g, ',');
}

const pad = (n: number) => String(n).padStart(2, '0');

/**
 * ISO timestamp → "08 Dec 2026, 14:05" in East Africa Time (UTC+3, no DST).
 * Done by hand because Hermes' Intl time-zone support varies by build.
 */
export function formatDateTime(iso: string | null | undefined, locale: string = 'en'): string {
  if (!iso) return '—';
  const ms = Date.parse(iso);
  if (Number.isNaN(ms)) return '—';
  const eat = new Date(ms + 3 * 3_600_000);
  const months =
    locale === 'sw'
      ? ['Jan', 'Feb', 'Mac', 'Apr', 'Mei', 'Jun', 'Jul', 'Ago', 'Sep', 'Okt', 'Nov', 'Des']
      : ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
  return `${pad(eat.getUTCDate())} ${months[eat.getUTCMonth()]} ${eat.getUTCFullYear()}, ${pad(eat.getUTCHours())}:${pad(eat.getUTCMinutes())}`;
}

/** Seconds left until `expiresAt` (never negative), or null without an expiry. */
export function secondsLeft(
  expiresAt: string | null | undefined,
  now: number = Date.now(),
): number | null {
  if (!expiresAt) return null;
  const ms = Date.parse(expiresAt);
  if (Number.isNaN(ms)) return null;
  return Math.max(0, Math.ceil((ms - now) / 1000));
}

/** 95 → "1:35". */
export function formatCountdown(seconds: number): string {
  return `${Math.floor(seconds / 60)}:${pad(seconds % 60)}`;
}

/** Hide the middle of a phone number on shared receipts: 254712345678 → 2547•••••678. */
export function maskPhone(phone: string): string {
  return phone.length < 8 ? phone : `${phone.slice(0, 4)}•••••${phone.slice(-3)}`;
}

/** Plain-text receipt for the share sheet (successful payments only). */
export function receiptText(payment: Payment, t: TFunction, locale: string): string {
  return [
    t('mobile.receipt.shareTitle'),
    `${t('mobile.receipt.merchant')}: ${payment.merchant?.business_name ?? '—'}`,
    `${t('mobile.receipt.amount')}: KES ${formatKes(payment.amount)}`,
    `${t('mobile.receipt.mpesaReceipt')}: ${payment.mpesa_receipt ?? '—'}`,
    `${t('mobile.receipt.reference')}: ${payment.reference}`,
    `${t('mobile.receipt.date')}: ${formatDateTime(payment.paid_at ?? payment.created_at, locale)}`,
    `${t('mobile.receipt.phone')}: ${maskPhone(payment.payer_phone)}`,
  ].join('\n');
}
