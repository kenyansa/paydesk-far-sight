import { AlertTriangleIcon, RefreshCwIcon } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { errorMessage } from '@/lib/errors';
import { Button } from '@/components/ui/button';

/** Error panel with a retry button: used by every data view (spec 6.2). */
export function ErrorState({
  error,
  onRetry,
  boundary = false,
}: {
  error?: unknown;
  onRetry?: () => void;
  boundary?: boolean;
}) {
  const { t } = useTranslation();

  return (
    <div
      role="alert"
      className="flex flex-col items-center gap-3 rounded-lg border border-dashed bg-card px-6 py-10 text-center"
    >
      <AlertTriangleIcon className="size-6 text-tone-danger" aria-hidden="true" />
      <div>
        <p className="font-medium">{t('errors.title')}</p>
        <p className="text-sm text-muted-foreground">
          {boundary ? t('errors.boundary') : errorMessage(error, t)}
        </p>
      </div>
      <div className="flex gap-2">
        {onRetry && (
          <Button variant="outline" onClick={onRetry}>
            <RefreshCwIcon aria-hidden="true" />
            {t('common.retry')}
          </Button>
        )}
        {boundary && <Button onClick={() => window.location.reload()}>{t('errors.reload')}</Button>}
      </div>
    </div>
  );
}
