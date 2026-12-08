/**
 * Merchant, KYC document and payment status presentation, shared by web and
 * mobile. The UI never shows status by colour alone: each status maps to a
 * tone (colour family) and a translated label (`status.<kind>.<value>`); each
 * app pairs the tone with an icon.
 */
import type { KycDocumentStatus, MerchantStatus, PaymentStatus } from '../types';

/** success = green, pending = amber, danger = red, info = blue, neutral = grey. */
export type StatusTone = 'success' | 'pending' | 'danger' | 'info' | 'neutral';

export const PAYMENT_STATUS_TONE: Record<PaymentStatus, StatusTone> = {
  initiated: 'info',
  pending: 'pending',
  success: 'success',
  failed: 'danger',
  cancelled: 'neutral',
  timeout: 'neutral',
  reversed: 'info',
};

export const MERCHANT_STATUS_TONE: Record<MerchantStatus, StatusTone> = {
  draft: 'neutral',
  submitted: 'info',
  under_review: 'pending',
  active: 'success',
  rejected: 'danger',
  suspended: 'danger',
};

export const KYC_DOCUMENT_STATUS_TONE: Record<KycDocumentStatus, StatusTone> = {
  pending: 'pending',
  approved: 'success',
  rejected: 'danger',
};

export const PAYMENT_STATUSES = Object.keys(PAYMENT_STATUS_TONE) as PaymentStatus[];

/** Payment statuses that will not change any more (stop polling). */
export const TERMINAL_PAYMENT_STATUSES: readonly PaymentStatus[] = [
  'success',
  'failed',
  'cancelled',
  'timeout',
  'reversed',
];

/** Payments that can get a new STK Push via POST /payments/{id}/retry. */
export const RETRYABLE_PAYMENT_STATUSES: readonly PaymentStatus[] = ['failed', 'timeout'];

export type StatusKind = 'payment' | 'merchant' | 'kyc';

/** i18n key for a status label, e.g. statusLabelKey('payment', 'pending') → 'status.payment.pending'. */
export function statusLabelKey(kind: StatusKind, status: string): string {
  return `status.${kind}.${status}`;
}
