/**
 * Design tokens (spec 6.1), mirrored from the web portal: primary green, navy
 * text, status colours, Inter, a 4 px spacing scale and 8 px radius. Text and
 * status colours meet WCAG AA on white.
 */
import type { StatusTone } from '@paydesk/shared';

export const colors = {
  primary: '#0E9F6E',
  /** Pressed / darker primary; also used for primary text on white (AA). */
  primaryDark: '#057A55',
  primarySoft: '#E7F6F0',
  navy: '#0B1F3A',
  text: '#0B1F3A',
  muted: '#4B5563',
  border: '#D1D5DB',
  surface: '#FFFFFF',
  background: '#F6F7F9',
  danger: '#DC2626',
  white: '#FFFFFF',
} as const;

/** Foreground / background per status tone (text always paired with an icon). */
export const toneColors: Record<StatusTone, { fg: string; bg: string }> = {
  success: { fg: '#046C4E', bg: '#DEF7EC' },
  pending: { fg: '#8A4B08', bg: '#FEF3C7' },
  danger: { fg: '#B91C1C', bg: '#FDE8E8' },
  info: { fg: '#1E40AF', bg: '#E1EFFE' },
  neutral: { fg: '#374151', bg: '#F3F4F6' },
};

/** 4 px scale: space(4) = 16. */
export const space = (n: number): number => n * 4;

export const radius = 8;

export const fonts = {
  regular: 'Inter_400Regular',
  medium: 'Inter_500Medium',
  semibold: 'Inter_600SemiBold',
  bold: 'Inter_700Bold',
} as const;

export const type = {
  body: { fontFamily: fonts.regular, fontSize: 16, lineHeight: 24, color: colors.text },
  small: { fontFamily: fonts.regular, fontSize: 14, lineHeight: 20, color: colors.muted },
  label: { fontFamily: fonts.medium, fontSize: 14, lineHeight: 20, color: colors.text },
  h1: { fontFamily: fonts.bold, fontSize: 32, lineHeight: 40, color: colors.navy },
  h2: { fontFamily: fonts.semibold, fontSize: 24, lineHeight: 32, color: colors.navy },
  /** Amounts line up in lists. */
  amount: { fontFamily: fonts.semibold, fontVariant: ['tabular-nums' as const] },
} as const;
