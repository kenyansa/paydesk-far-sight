import {
  formatAmount,
  formatCompact,
  formatCountdown,
  formatDateTime,
  formatDay,
  formatKES,
} from './format';

describe('format', () => {
  it('formats whole-KES amounts with grouping and no decimals', () => {
    expect(formatKES(1500)).toBe('KES 1,500');
    expect(formatKES(0)).toBe('KES 0');
    expect(formatAmount(250000)).toBe('250,000');
  });

  it('shortens large numbers for chart axes', () => {
    expect(formatCompact(12900)).toBe('12.9K');
  });

  it('shows times in Nairobi (UTC+3)', () => {
    expect(formatDateTime('2026-12-08T21:30:00Z')).toContain('9 Dec 2026');
    expect(formatDateTime(null)).toBe('—');
  });

  it('keeps calendar days as given', () => {
    expect(formatDay('2026-12-01')).toBe('1 Dec');
  });

  it('formats the STK countdown', () => {
    expect(formatCountdown(65)).toBe('1:05');
    expect(formatCountdown(-3)).toBe('0:00');
  });
});
