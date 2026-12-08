/**
 * Display formatting. Amounts are whole KES integers from the API: never
 * floats. Dates are shown in Kenyan time, like everything else in PayDesk.
 */

const TIME_ZONE = 'Africa/Nairobi';

const kes = new Intl.NumberFormat('en-KE', { maximumFractionDigits: 0 });
const kesCompact = new Intl.NumberFormat('en-KE', {
  notation: 'compact',
  maximumFractionDigits: 1,
});

/** 1500 → "KES 1,500" */
export function formatKES(amount: number): string {
  return `KES ${kes.format(amount)}`;
}

/** 1500 → "1,500" (when the KES unit is shown elsewhere, e.g. a column header) */
export function formatAmount(amount: number): string {
  return kes.format(amount);
}

/** 12900 → "12.9K" (chart axes, tight tiles) */
export function formatCompact(amount: number): string {
  return kesCompact.format(amount);
}

/** ISO timestamp → "8 Dec 2026, 14:30" in Nairobi time. */
export function formatDateTime(iso: string | null | undefined, locale = 'en-KE'): string {
  if (!iso) return '—';
  return new Intl.DateTimeFormat(locale, {
    day: 'numeric',
    month: 'short',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
    timeZone: TIME_ZONE,
  }).format(new Date(iso));
}

/** "2026-12-08" (a Nairobi calendar day) → "8 Dec" */
export function formatDay(date: string, locale = 'en-KE'): string {
  // Noon UTC keeps the same calendar day in any time zone.
  return new Intl.DateTimeFormat(locale, {
    day: 'numeric',
    month: 'short',
    timeZone: 'UTC',
  }).format(new Date(`${date}T12:00:00Z`));
}

/** Seconds → "1:05" (STK prompt countdown) */
export function formatCountdown(totalSeconds: number): string {
  const s = Math.max(0, Math.floor(totalSeconds));
  return `${Math.floor(s / 60)}:${String(s % 60).padStart(2, '0')}`;
}

/** Bytes → "1.2 MB" */
export function formatBytes(bytes: number): string {
  if (bytes < 1024) return `${bytes} B`;
  if (bytes < 1024 * 1024) return `${Math.round(bytes / 1024)} KB`;
  return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
}

/** Today's date in Nairobi as YYYY-MM-DD (date inputs, reconciliation ranges). */
export function todayInNairobi(now: Date = new Date()): string {
  // en-CA formats dates as YYYY-MM-DD.
  return new Intl.DateTimeFormat('en-CA', { timeZone: TIME_ZONE }).format(now);
}
