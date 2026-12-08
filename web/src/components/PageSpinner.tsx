import { Loader2Icon } from 'lucide-react';
import { useTranslation } from 'react-i18next';

/** Full-area loading state for route-level suspense and session checks. */
export function PageSpinner() {
  const { t } = useTranslation();
  return (
    <div
      role="status"
      className="flex min-h-[40vh] items-center justify-center gap-2 text-muted-foreground"
    >
      <Loader2Icon className="size-5 animate-spin" aria-hidden="true" />
      <span>{t('app.loading')}</span>
    </div>
  );
}
