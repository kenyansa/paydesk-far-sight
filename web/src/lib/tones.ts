import type { StatusTone } from '@paydesk/shared';

/** Tint + text colour per tone (also used by MismatchChip). */
export const TONE_CLASSES: Record<StatusTone, string> = {
  success: 'bg-tone-success-bg text-tone-success ring-tone-success/20',
  pending: 'bg-tone-pending-bg text-tone-pending ring-tone-pending/25',
  danger: 'bg-tone-danger-bg text-tone-danger ring-tone-danger/20',
  info: 'bg-tone-info-bg text-tone-info ring-tone-info/20',
  neutral: 'bg-tone-neutral-bg text-tone-neutral ring-tone-neutral/15',
};
