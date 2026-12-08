import { ChevronLeftIcon, ChevronRightIcon } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import type { PageMeta } from '@paydesk/shared';
import { Button } from '@/components/ui/button';

/** Previous / next pager with "Page x of y" and the result count. */
export function Pager({ meta, onPage }: { meta: PageMeta; onPage: (page: number) => void }) {
  const { t } = useTranslation();
  return (
    <nav
      aria-label={t('common.pageOf', { page: meta.current_page, total: meta.last_page })}
      className="flex flex-wrap items-center justify-between gap-3 pt-4 text-sm"
    >
      <p className="text-muted-foreground">{t('common.results', { count: meta.total })}</p>
      <div className="flex items-center gap-2">
        <Button
          variant="outline"
          size="sm"
          disabled={meta.current_page <= 1}
          onClick={() => onPage(meta.current_page - 1)}
        >
          <ChevronLeftIcon aria-hidden="true" />
          {t('common.previous')}
        </Button>
        <span className="tabular-nums">
          {t('common.pageOf', { page: meta.current_page, total: Math.max(1, meta.last_page) })}
        </span>
        <Button
          variant="outline"
          size="sm"
          disabled={meta.current_page >= meta.last_page}
          onClick={() => onPage(meta.current_page + 1)}
        >
          {t('common.next')}
          <ChevronRightIcon aria-hidden="true" />
        </Button>
      </div>
    </nav>
  );
}
