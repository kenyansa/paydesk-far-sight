import { AlertTriangleIcon, ClockIcon } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { MISMATCH_TYPE_TONE, type MismatchType } from '@paydesk/shared';
import { TONE_CLASSES } from '@/lib/tones';
import { cn } from '@/lib/utils';

/** Reconciliation mismatch type: tinted chip, icon and label (never colour alone). */
export function MismatchChip({ type, className }: { type: MismatchType; className?: string }) {
  const { t } = useTranslation();
  const tone = MISMATCH_TYPE_TONE[type];
  const Icon = tone === 'pending' ? ClockIcon : AlertTriangleIcon;

  return (
    <span
      data-tone={tone}
      className={cn(
        'inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-medium whitespace-nowrap ring-1 ring-inset',
        TONE_CLASSES[tone],
        className,
      )}
    >
      <Icon className="size-3.5 shrink-0" aria-hidden="true" />
      {t(`reconciliation.type.${type}`)}
    </span>
  );
}
