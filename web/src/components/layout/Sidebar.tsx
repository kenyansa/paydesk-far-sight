import { NavLink } from 'react-router';
import { useTranslation } from 'react-i18next';
import { Logo } from '@/components/Logo';
import { useAuth } from '@/features/auth/authContext';
import { cn } from '@/lib/utils';
import { navItems } from './navigation';

/** Navy left sidebar. Rendered inline on desktop and inside a Sheet on mobile. */
export function Sidebar({ onNavigate }: { onNavigate?: () => void }) {
  const { t } = useTranslation();
  const { user, merchant } = useAuth();
  if (!user) return null;

  return (
    <div className="flex h-full flex-col bg-sidebar text-sidebar-foreground">
      <div className="flex h-14 items-center px-5">
        <Logo inverted />
      </div>
      <nav aria-label={t('nav.mainNavigation')} className="flex-1 px-3 py-2">
        <ul className="flex flex-col gap-1">
          {navItems(user, merchant).map(({ to, labelKey, icon: Icon }) => (
            <li key={to}>
              <NavLink
                to={to}
                onClick={onNavigate}
                className={({ isActive }) =>
                  cn(
                    'flex items-center gap-3 rounded-md border-l-2 border-transparent px-3 py-2 text-sm transition-colors hover:bg-sidebar-accent hover:text-sidebar-accent-foreground',
                    isActive && 'border-sidebar-primary bg-sidebar-accent font-medium text-white',
                  )
                }
              >
                <Icon className="size-4" aria-hidden="true" />
                {t(labelKey)}
              </NavLink>
            </li>
          ))}
        </ul>
      </nav>
      {merchant && (
        <div className="border-t border-sidebar-border px-5 py-4 text-xs text-sidebar-foreground/80">
          <p className="truncate font-medium text-white">{merchant.business_name}</p>
          <p>{t(`merchantType.${merchant.type}`)}</p>
        </div>
      )}
    </div>
  );
}
