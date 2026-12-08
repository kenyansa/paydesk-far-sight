import { useTranslation } from 'react-i18next';
import { toast } from 'sonner';
import type { Locale } from '@paydesk/shared';
import { useUpdateLocale } from '@/api/auth';
import { PageHeader } from '@/components/PageHeader';
import { StatusPill } from '@/components/StatusPill';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Label } from '@/components/ui/label';
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select';
import { useAuth } from '@/features/auth/authContext';
import { LOCALES, setLocale } from '@/i18n';
import { errorMessage } from '@/lib/errors';

/** Settings: language (saved to the account, used for emails too) and profile. */
export default function SettingsPage() {
  const { t } = useTranslation();
  const { user, merchant } = useAuth();
  const updateLocale = useUpdateLocale();
  if (!user) return null;

  function choose(value: string) {
    const locale = value as Locale;
    setLocale(locale);
    updateLocale.mutate(locale, {
      onSuccess: () => toast.success(t('settings.languageSaved')),
      onError: (e) => toast.error(errorMessage(e, t)),
    });
  }

  const profile: [string, string][] = [
    [t('auth.name'), user.name],
    [t('auth.email'), user.email],
    [t('auth.phone'), user.phone],
  ];

  return (
    <div className="flex max-w-2xl flex-col gap-6">
      <PageHeader title={t('settings.title')} />
      <Card>
        <CardHeader>
          <CardTitle>{t('settings.language')}</CardTitle>
          <CardDescription>{t('settings.languageHint')}</CardDescription>
        </CardHeader>
        <CardContent>
          <Label htmlFor="locale" className="sr-only">
            {t('settings.language')}
          </Label>
          <Select value={user.locale} onValueChange={choose} disabled={updateLocale.isPending}>
            <SelectTrigger id="locale" className="w-56">
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              {LOCALES.map((l) => (
                <SelectItem key={l} value={l}>
                  {t(`languages.${l}`)}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
        </CardContent>
      </Card>
      <Card>
        <CardHeader>
          <CardTitle>{t('settings.profile')}</CardTitle>
          <CardDescription>{t(`roles.${user.role}`)}</CardDescription>
        </CardHeader>
        <CardContent>
          <dl className="grid gap-3 text-sm sm:grid-cols-3">
            {profile.map(([label, value]) => (
              <div key={label}>
                <dt className="text-xs text-muted-foreground">{label}</dt>
                <dd className="break-all font-medium">{value}</dd>
              </div>
            ))}
          </dl>
        </CardContent>
      </Card>
      {merchant && (
        <Card>
          <CardHeader>
            <CardTitle>{t('settings.business')}</CardTitle>
            <CardDescription>{t(`merchantType.${merchant.type}`)}</CardDescription>
          </CardHeader>
          <CardContent className="flex flex-wrap items-center justify-between gap-2 text-sm">
            <span className="font-medium">{merchant.business_name}</span>
            <StatusPill kind="merchant" status={merchant.status} />
          </CardContent>
        </Card>
      )}
    </div>
  );
}
