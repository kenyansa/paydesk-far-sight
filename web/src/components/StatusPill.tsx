import {
  BanIcon,
  CheckCircle2Icon,
  CircleDashedIcon,
  ClockIcon,
  InfoIcon,
  Loader2Icon,
  type LucideIcon,
  RotateCcwIcon,
  SendIcon,
  ShieldAlertIcon,
  TimerOffIcon,
  XCircleIcon,
} from 'lucide-react';
import { useTranslation } from 'react-i18next';
import {
  KYC_DOCUMENT_STATUS_TONE,
  MERCHANT_STATUS_TONE,
  PAYMENT_STATUS_TONE,
  RECONCILIATION_RUN_STATUS_TONE,
  statusLabelKey,
  type KycDocumentStatus,
  type MerchantStatus,
  type PaymentStatus,
  type ReconciliationRunStatus,
} from '@paydesk/shared';
import { TONE_CLASSES } from '@/lib/tones';
import { cn } from '@/lib/utils';

/** One icon per status, so state never depends on colour alone. */
const ICONS: Record<string, LucideIcon> = {
  // payments
  initiated: SendIcon,
  pending: ClockIcon,
  success: CheckCircle2Icon,
  failed: XCircleIcon,
  cancelled: BanIcon,
  timeout: TimerOffIcon,
  reversed: RotateCcwIcon,
  // merchants
  draft: CircleDashedIcon,
  submitted: SendIcon,
  under_review: ClockIcon,
  active: CheckCircle2Icon,
  rejected: XCircleIcon,
  suspended: ShieldAlertIcon,
  // kyc documents
  approved: CheckCircle2Icon,
  // reconciliation runs
  running: Loader2Icon,
  completed: CheckCircle2Icon,
};

type Props =
  | { kind: 'payment'; status: PaymentStatus; className?: string }
  | { kind: 'merchant'; status: MerchantStatus; className?: string }
  | { kind: 'kyc'; status: KycDocumentStatus; className?: string }
  | { kind: 'reconciliation'; status: ReconciliationRunStatus; className?: string };

/** Status badge: tinted background, AA-contrast text, an icon and a translated label. */
export function StatusPill({ kind, status, className }: Props) {
  const { t } = useTranslation();
  const tone =
    kind === 'payment'
      ? PAYMENT_STATUS_TONE[status]
      : kind === 'merchant'
        ? MERCHANT_STATUS_TONE[status]
        : kind === 'kyc'
          ? KYC_DOCUMENT_STATUS_TONE[status]
          : RECONCILIATION_RUN_STATUS_TONE[status];
  // A pending KYC document reads better with the clock than the "send" icon.
  const Icon = (kind === 'kyc' && status === 'pending' ? ClockIcon : ICONS[status]) ?? InfoIcon;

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
      {t(statusLabelKey(kind, status))}
    </span>
  );
}
