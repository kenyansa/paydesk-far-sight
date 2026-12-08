import { zodResolver } from '@hookform/resolvers/zod';
import { PlayIcon } from 'lucide-react';
import { useForm } from 'react-hook-form';
import { useNavigate, useSearchParams } from 'react-router';
import { useTranslation } from 'react-i18next';
import { toast } from 'sonner';
import { reconciliationRunSchema, type ReconciliationRunInput } from '@paydesk/shared';
import { useReconciliationRuns, useStartRun } from '@/api/reconciliation';
import { EmptyState } from '@/components/EmptyState';
import { ErrorState } from '@/components/ErrorState';
import { PageHeader } from '@/components/PageHeader';
import { Pager } from '@/components/Pager';
import { StatusPill } from '@/components/StatusPill';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Field, FieldError, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Skeleton } from '@/components/ui/skeleton';
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from '@/components/ui/table';
import { errorMessage } from '@/lib/errors';
import { applyApiErrors } from '@/lib/forms';
import { formatDateTime, todayInNairobi } from '@/lib/format';

/** Admin reconciliation (spec 6.2): run form (date range) and run history. */
export default function ReconciliationPage() {
  const { t, i18n } = useTranslation();
  const navigate = useNavigate();
  const [params, setParams] = useSearchParams();
  const page = Number(params.get('page')) || 1;
  const runs = useReconciliationRuns(page);
  const start = useStartRun();
  const today = todayInNairobi();
  const locale = i18n.resolvedLanguage === 'sw' ? 'sw-KE' : 'en-KE';

  const form = useForm<ReconciliationRunInput>({
    resolver: zodResolver(reconciliationRunSchema),
    defaultValues: { from: today, to: today },
  });
  const { errors } = form.formState;

  async function run(input: ReconciliationRunInput) {
    try {
      const { data } = await start.mutateAsync(input);
      toast.success(t('reconciliation.runDone', { count: data.total_mismatches }));
      navigate(`/admin/reconciliation/${data.id}`);
    } catch (error) {
      if (!applyApiErrors(error, form.setError, ['from', 'to']))
        toast.error(errorMessage(error, t));
    }
  }

  return (
    <>
      <PageHeader title={t('reconciliation.title')} description={t('reconciliation.subtitle')} />

      <div className="flex flex-col gap-6">
        <Card>
          <CardHeader>
            <CardTitle>{t('reconciliation.runTitle')}</CardTitle>
          </CardHeader>
          <CardContent>
            <form
              noValidate
              className="flex flex-wrap items-start gap-3"
              onSubmit={(e) => void form.handleSubmit(run)(e)}
            >
              <Field className="w-44" data-invalid={errors.from ? true : undefined}>
                <FieldLabel htmlFor="from">{t('reconciliation.from')}</FieldLabel>
                <Input id="from" type="date" max={today} {...form.register('from')} />
                <FieldError errors={[errors.from]} />
              </Field>
              <Field className="w-44" data-invalid={errors.to ? true : undefined}>
                <FieldLabel htmlFor="to">{t('reconciliation.to')}</FieldLabel>
                <Input id="to" type="date" max={today} {...form.register('to')} />
                <FieldError errors={[errors.to]} />
              </Field>
              <Button type="submit" className="mt-6" disabled={start.isPending}>
                <PlayIcon aria-hidden="true" />
                {start.isPending ? t('reconciliation.running') : t('reconciliation.run')}
              </Button>
            </form>
          </CardContent>
        </Card>

        <Card>
          <CardHeader>
            <CardTitle>{t('reconciliation.history')}</CardTitle>
          </CardHeader>
          <CardContent>
            {runs.isError ? (
              <ErrorState error={runs.error} onRetry={() => void runs.refetch()} />
            ) : !runs.data ? (
              <Skeleton className="h-40" />
            ) : runs.data.data.length === 0 ? (
              <EmptyState message={t('reconciliation.emptyHistory')} />
            ) : (
              <>
                <Table>
                  <TableHeader>
                    <TableRow>
                      <TableHead>#</TableHead>
                      <TableHead>{t('reconciliation.dateRange')}</TableHead>
                      <TableHead className="hidden md:table-cell">
                        {t('reconciliation.runBy')}
                      </TableHead>
                      <TableHead className="text-right">{t('reconciliation.checked')}</TableHead>
                      <TableHead className="text-right">{t('reconciliation.mismatches')}</TableHead>
                      <TableHead className="hidden text-right sm:table-cell">
                        {t('reconciliation.open')}
                      </TableHead>
                      <TableHead className="hidden sm:table-cell">
                        {t('payments.table.status')}
                      </TableHead>
                    </TableRow>
                  </TableHeader>
                  <TableBody>
                    {runs.data.data.map((r) => (
                      <TableRow
                        key={r.id}
                        tabIndex={0}
                        className="cursor-pointer"
                        onClick={() => navigate(`/admin/reconciliation/${r.id}`)}
                        onKeyDown={(e) =>
                          e.key === 'Enter' && navigate(`/admin/reconciliation/${r.id}`)
                        }
                        aria-label={t('reconciliation.detailTitle', { id: r.id })}
                      >
                        <TableCell className="tabular-nums text-muted-foreground">{r.id}</TableCell>
                        <TableCell>
                          <span className="font-medium tabular-nums">
                            {t('reconciliation.range', { from: r.from_date, to: r.to_date })}
                          </span>
                          <span className="block text-xs text-muted-foreground">
                            {formatDateTime(r.created_at, locale)}
                          </span>
                        </TableCell>
                        <TableCell className="hidden md:table-cell">
                          {r.run_by?.name ?? t('reconciliation.nightly')}
                        </TableCell>
                        <TableCell className="text-right tabular-nums">{r.total_checked}</TableCell>
                        <TableCell className="text-right font-medium tabular-nums">
                          {r.total_mismatches}
                        </TableCell>
                        <TableCell className="hidden text-right tabular-nums sm:table-cell">
                          {r.open_count}
                        </TableCell>
                        <TableCell className="hidden sm:table-cell">
                          <StatusPill kind="reconciliation" status={r.status} />
                        </TableCell>
                      </TableRow>
                    ))}
                  </TableBody>
                </Table>
                <Pager meta={runs.data.meta} onPage={(p) => setParams({ page: String(p) })} />
              </>
            )}
          </CardContent>
        </Card>
      </div>
    </>
  );
}
