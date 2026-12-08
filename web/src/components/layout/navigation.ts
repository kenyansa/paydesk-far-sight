import {
  ArrowLeftRightIcon,
  BookOpenIcon,
  ScaleIcon,
  ScrollTextIcon,
  ClipboardCheckIcon,
  LayoutDashboardIcon,
  type LucideIcon,
  ListChecksIcon,
  SettingsIcon,
} from 'lucide-react';
import type { Merchant, User } from '@paydesk/shared';
import { homePath } from '@/features/auth/authContext';

export interface NavItem {
  to: string;
  labelKey: string;
  icon: LucideIcon;
}

/** Role decides which sidebar items appear (spec 6.2). */
export function navItems(user: User, merchant: Merchant | null): NavItem[] {
  if (user.role === 'admin') {
    return [
      { to: '/admin/kyc', labelKey: 'nav.kycQueue', icon: ClipboardCheckIcon },
      { to: '/admin/transactions', labelKey: 'nav.allTransactions', icon: ArrowLeftRightIcon },
      { to: '/admin/reconciliation', labelKey: 'nav.reconciliation', icon: ScaleIcon },
      { to: '/admin/audit-log', labelKey: 'nav.auditLog', icon: ScrollTextIcon },
      { to: '/settings', labelKey: 'nav.settings', icon: SettingsIcon },
    ];
  }

  if (merchant?.status === 'active') {
    return [
      { to: '/dashboard', labelKey: 'nav.dashboard', icon: LayoutDashboardIcon },
      { to: '/transactions', labelKey: 'nav.transactions', icon: ArrowLeftRightIcon },
      { to: '/ledger', labelKey: 'nav.ledger', icon: BookOpenIcon },
      { to: '/settings', labelKey: 'nav.settings', icon: SettingsIcon },
    ];
  }

  return [
    { to: homePath(user, merchant), labelKey: 'nav.onboarding', icon: ListChecksIcon },
    { to: '/settings', labelKey: 'nav.settings', icon: SettingsIcon },
  ];
}
