import { LanguagesIcon } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import type { Locale } from '@paydesk/shared';
import { useUpdateLocale } from '@/api/auth';
import { useAuth } from '@/features/auth/authContext';
import { LOCALES, setLocale } from '@/i18n';
import { Button } from '@/components/ui/button';
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuLabel,
  DropdownMenuRadioGroup,
  DropdownMenuRadioItem,
  DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';

/** EN/SW switch in the top bar. Saved to the account (PATCH /me/locale) when signed in. */
export function LanguageToggle() {
  const { t, i18n } = useTranslation();
  const { status } = useAuth();
  const updateLocale = useUpdateLocale();
  const current = (i18n.resolvedLanguage ?? 'en') as Locale;

  function choose(value: string) {
    const locale = value as Locale;
    setLocale(locale);
    if (status === 'authenticated') updateLocale.mutate(locale);
  }

  return (
    <DropdownMenu>
      <DropdownMenuTrigger asChild>
        <Button variant="ghost" size="sm" aria-label={t('nav.language')}>
          <LanguagesIcon aria-hidden="true" />
          {current.toUpperCase()}
        </Button>
      </DropdownMenuTrigger>
      <DropdownMenuContent align="end">
        <DropdownMenuLabel>{t('nav.language')}</DropdownMenuLabel>
        <DropdownMenuRadioGroup value={current} onValueChange={choose}>
          {LOCALES.map((locale) => (
            <DropdownMenuRadioItem key={locale} value={locale}>
              {t(`languages.${locale}`)}
            </DropdownMenuRadioItem>
          ))}
        </DropdownMenuRadioGroup>
      </DropdownMenuContent>
    </DropdownMenu>
  );
}
