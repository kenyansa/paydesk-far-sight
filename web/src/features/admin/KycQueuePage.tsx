import { useNavigate, useSearchParams } from 'react-router';
import { useTranslation } from 'react-i18next';
import { useKycQueue } from '@/api/admin';
import { EmptyState } from '@/components/EmptyState';
import { ErrorState } from '@/components/ErrorState';
import { PageHeader } from '@/components/PageHeader';
import { Pager } from '@/components/Pager';
import { StatusPill } from '@/components/StatusPill';
import { Card, CardContent } from '@/components/ui/card';
import { Skeleton } from '@/components/ui/skeleton';
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from '@/components/ui/table';
import { formatDateTime } from '@/lib/format';

/** Admin KYC queue (spec 6.2): merchants waiting for a decision, oldest submission first. */
export default function KycQueuePage() {
  const { t, i18n } = useTranslation();
  const navigate = useNavigate();
  const [params, setParams] = useSearchParams();
  const page = Number(params.get('page')) || 1;
  const queue = useKycQueue({ page, per_page: 20 });
  const locale = i18n.resolvedLanguage === 'sw' ? 'sw-KE' : 'en-KE';

  return (
    <>
      <PageHeader title={t('admin.queue.title')} description={t('admin.queue.subtitle')} />
      <Card>
        <CardContent>
          {queue.isError ? (
            <ErrorState error={queue.error} onRetry={() => void queue.refetch()} />
          ) : !queue.data ? (
            <div className="flex flex-col gap-2">
              {[0, 1, 2].map((i) => (
                <Skeleton key={i} className="h-10" />
              ))}
            </div>
          ) : queue.data.data.length === 0 ? (
            <EmptyState message={t('admin.queue.empty')} />
          ) : (
            <>
              <Table>
                <TableHeader>
                  <TableRow>
                    <TableHead>{t('admin.queue.business')}</TableHead>
                    <TableHead className="hidden sm:table-cell">{t('admin.queue.type')}</TableHead>
                    <TableHead className="hidden md:table-cell">{t('admin.queue.owner')}</TableHead>
                    <TableHead>{t('admin.queue.submitted')}</TableHead>
                    <TableHead className="hidden text-right sm:table-cell">
                      {t('admin.queue.documents')}
                    </TableHead>
                    <TableHead>{t('admin.queue.status')}</TableHead>
                  </TableRow>
                </TableHeader>
                <TableBody>
                  {queue.data.data.map((m) => (
                    <TableRow
                      key={m.id}
                      tabIndex={0}
                      className="cursor-pointer"
                      onClick={() => navigate(`/admin/merchants/${m.id}`)}
                      onKeyDown={(e) => e.key === 'Enter' && navigate(`/admin/merchants/${m.id}`)}
                    >
                      <TableCell className="font-medium">{m.business_name}</TableCell>
                      <TableCell className="hidden sm:table-cell">
                        {t(`merchantType.${m.type}`)}
                      </TableCell>
                      <TableCell className="hidden md:table-cell">
                        <p>{m.owner.name}</p>
                        <p className="text-xs text-muted-foreground">{m.owner.email}</p>
                      </TableCell>
                      <TableCell className="whitespace-nowrap text-muted-foreground">
                        {formatDateTime(m.submitted_at, locale)}
                      </TableCell>
                      <TableCell className="hidden text-right tabular-nums sm:table-cell">
                        {m.documents_count}
                      </TableCell>
                      <TableCell>
                        <StatusPill kind="merchant" status={m.status} />
                      </TableCell>
                    </TableRow>
                  ))}
                </TableBody>
              </Table>
              <Pager meta={queue.data.meta} onPage={(p) => setParams({ page: String(p) })} />
            </>
          )}
        </CardContent>
      </Card>
    </>
  );
}
