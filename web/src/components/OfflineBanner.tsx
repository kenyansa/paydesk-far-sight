import { WifiOffIcon } from 'lucide-react';
import { useSyncExternalStore } from 'react';
import { useTranslation } from 'react-i18next';

function subscribe(callback: () => void) {
  window.addEventListener('online', callback);
  window.addEventListener('offline', callback);
  return () => {
    window.removeEventListener('online', callback);
    window.removeEventListener('offline', callback);
  };
}

/** Low-bandwidth support (spec 6.1): a banner while the browser is offline. */
export function OfflineBanner() {
  const { t } = useTranslation();
  const online = useSyncExternalStore(
    subscribe,
    () => navigator.onLine,
    () => true,
  );

  if (online) return null;
  return (
    <div
      role="status"
      className="flex items-center justify-center gap-2 bg-tone-pending-bg px-4 py-2 text-sm text-tone-pending"
    >
      <WifiOffIcon className="size-4" aria-hidden="true" />
      {t('app.offline')}
    </div>
  );
}
