import { XIcon } from 'lucide-react';
import { useState } from 'react';
import { useSearchParams } from 'react-router';
import { useTranslation } from 'react-i18next';
import type { AuditEntityType, AuditLogEntry, AuditLogFilters } from '@paydesk/shared';
import { useAuditLogs } from '@/api/audit';
import { EmptyState } from '@/components/EmptyState';
import { ErrorState } from '@/components/ErrorState';
import { PageHeader } from '@/components/PageHeader';
import { Pager } from '@/components/Pager';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select';
import { Skeleton } from '@/components/ui/skeleton';
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from '@/components/ui/table';
import { cn } from '@/lib/utils';
import { formatDateTime } from '@/lib/format';

const ALL = 'all';
const ENTITY_TYPES: AuditEntityType[] = [
  'payment',
  'merchant',
  'kyc_document',
  'user',
  'reconciliation_run',
  'reconciliation_item',
];

function Json({ value }: { value: unknown }) {
  return (
    <pre className="max-h-64 overflow-auto rounded-md bg-muted p-3 font-mono text-xs whitespace-pre-wrap">
      {value === null || value === undefined ? '—' : JSON.stringify(value, null, 2)}
    </pre>
  );
}

/** Admin audit log (spec 6.2): filterable, newest first, with before/after per row. */
export default function AuditLogPage() {
  const { t, i18n } = useTranslation();
  const [params, setParams] = useSearchParams();
  const [open, setOpen] = useState<AuditLogEntry | null>(null);
  const locale = i18n.resolvedLanguage === 'sw' ? 'sw-KE' : 'en-KE';

  const filters: AuditLogFilters = {
    action: params.get('action') || undefined,
    entity_type: (params.get('entity_type') as AuditEntityType | null) ?? undefined,
    entity_id: Number(params.get('entity_id')) || undefined,
    from: params.get('from') || undefined,
    to: params.get('to') || undefined,
    page: Number(params.get('page')) || 1,
  };
  // entity_id only means something together with a type.
  const query = filters.entity_type ? filters : { ...filters, entity_id: undefined };
  const logs = useAuditLogs(query);
  const hasFilters = Boolean(filters.action || filters.entity_type || filters.from || filters.to);

  function update(changes: Record<string, string | undefined>) {
    setParams(
      (prev) => {
        const next = new URLSearchParams(prev);
        for (const [key, value] of Object.entries(changes)) {
          if (value) next.set(key, value);
          else next.delete(key);
        }
        if (!('page' in changes)) next.delete('page');
        return next;
      },
      { replace: true },
    );
  }

  const entityLabel = (type: string | null) =>
    type && ENTITY_TYPES.includes(type as AuditEntityType)
      ? t(`audit.entityType.${type}`)
      : (type ?? '');

  return (
    <>
      <PageHeader title={t('audit.title')} description={t('audit.subtitle')} />
      <Card>
        <CardContent className="flex flex-col gap-4">
          <div className="flex flex-wrap items-end gap-3">
            <div className="flex flex-col gap-1.5">
              <Label htmlFor="action">{t('audit.action')}</Label>
              <Select
                value={filters.action ?? ALL}
                onValueChange={(v) => update({ action: v === ALL ? undefined : v })}
              >
                <SelectTrigger id="action" className="w-56">
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  <SelectItem value={ALL}>{t('audit.allActions')}</SelectItem>
                  {/* Area prefixes first (payment., kyc., …), then exact actions. */}
                  {[...new Set((logs.data?.actions ?? []).map((a) => `${a.split('.')[0]}.`))].map(
                    (prefix) => (
                      <SelectItem key={prefix} value={prefix}>
                        {prefix}*
                      </SelectItem>
                    ),
                  )}
                  {(logs.data?.actions ?? []).map((a) => (
                    <SelectItem key={a} value={a}>
                      {a}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
            </div>
            <div className="flex flex-col gap-1.5">
              <Label htmlFor="entity_type">{t('audit.entity')}</Label>
              <Select
                value={filters.entity_type ?? ALL}
                onValueChange={(v) =>
                  update({ entity_type: v === ALL ? undefined : v, entity_id: undefined })
                }
              >
                <SelectTrigger id="entity_type" className="w-48">
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  <SelectItem value={ALL}>{t('common.all')}</SelectItem>
                  {ENTITY_TYPES.map((type) => (
                    <SelectItem key={type} value={type}>
                      {t(`audit.entityType.${type}`)}
                    </SelectItem>
                  ))}
                </SelectContent>
              </Select>
            </div>
            {filters.entity_type && (
              <div className="flex flex-col gap-1.5">
                <Label htmlFor="entity_id">ID</Label>
                <Input
                  id="entity_id"
                  inputMode="numeric"
                  className="w-24"
                  defaultValue={filters.entity_id ?? ''}
                  onBlur={(e) =>
                    update({ entity_id: e.target.value.replace(/\D/g, '') || undefined })
                  }
                  onKeyDown={(e) => e.key === 'Enter' && e.currentTarget.blur()}
                />
              </div>
            )}
            <div className="flex flex-col gap-1.5">
              <Label htmlFor="from">{t('audit.from')}</Label>
              <Input
                id="from"
                type="date"
                className="w-40"
                value={filters.from ?? ''}
                max={filters.to}
                onChange={(e) => update({ from: e.target.value || undefined })}
              />
            </div>
            <div className="flex flex-col gap-1.5">
              <Label htmlFor="to">{t('audit.to')}</Label>
              <Input
                id="to"
                type="date"
                className="w-40"
                value={filters.to ?? ''}
                min={filters.from}
                onChange={(e) => update({ to: e.target.value || undefined })}
              />
            </div>
            {hasFilters && (
              <Button
                variant="ghost"
                onClick={() => setParams(new URLSearchParams(), { replace: true })}
              >
                <XIcon aria-hidden="true" />
                {t('payments.filters.clear')}
              </Button>
            )}
          </div>

          {logs.isError ? (
            <ErrorState error={logs.error} onRetry={() => void logs.refetch()} />
          ) : !logs.data ? (
            <div className="flex flex-col gap-2">
              {[0, 1, 2, 3, 4].map((i) => (
                <Skeleton key={i} className="h-10" />
              ))}
            </div>
          ) : logs.data.data.length === 0 ? (
            <EmptyState message={t('audit.empty')} />
          ) : (
            <div
              aria-busy={logs.isFetching}
              // Previous results stay visible while a new filter loads: dim them.
              className={cn('transition-opacity', logs.isPlaceholderData && 'opacity-50')}
            >
              <Table>
                <TableHeader>
                  <TableRow>
                    <TableHead>{t('audit.when')}</TableHead>
                    <TableHead>{t('audit.action')}</TableHead>
                    <TableHead className="hidden sm:table-cell">{t('audit.actor')}</TableHead>
                    <TableHead className="hidden md:table-cell">{t('audit.entity')}</TableHead>
                    <TableHead className="hidden lg:table-cell">{t('audit.ip')}</TableHead>
                    <TableHead>
                      <span className="sr-only">{t('audit.changes')}</span>
                    </TableHead>
                  </TableRow>
                </TableHeader>
                <TableBody>
                  {logs.data.data.map((log) => (
                    <TableRow key={log.id}>
                      <TableCell className="whitespace-nowrap text-muted-foreground">
                        {formatDateTime(log.created_at, locale)}
                      </TableCell>
                      <TableCell className="font-mono text-xs">{log.action}</TableCell>
                      <TableCell className="hidden sm:table-cell">
                        {log.actor ? (
                          <>
                            <span>{log.actor.name}</span>
                            <span className="block text-xs text-muted-foreground">
                              {t(`roles.${log.actor.role}`)}
                            </span>
                          </>
                        ) : (
                          <span className="text-muted-foreground">{t('audit.system')}</span>
                        )}
                      </TableCell>
                      <TableCell className="hidden md:table-cell">
                        {log.entity_type && (
                          <button
                            type="button"
                            className="text-primary underline-offset-4 hover:underline"
                            onClick={() =>
                              update({
                                entity_type: log.entity_type ?? undefined,
                                entity_id: String(log.entity_id ?? ''),
                              })
                            }
                          >
                            {entityLabel(log.entity_type)} #{log.entity_id}
                          </button>
                        )}
                      </TableCell>
                      <TableCell className="hidden font-mono text-xs text-muted-foreground lg:table-cell">
                        {log.ip ?? ''}
                      </TableCell>
                      <TableCell className="text-right">
                        <Button variant="ghost" size="sm" onClick={() => setOpen(log)}>
                          {t('audit.viewChanges')}
                        </Button>
                      </TableCell>
                    </TableRow>
                  ))}
                </TableBody>
              </Table>
              <Pager meta={logs.data.meta} onPage={(page) => update({ page: String(page) })} />
            </div>
          )}
        </CardContent>
      </Card>

      <Dialog open={open !== null} onOpenChange={(o) => !o && setOpen(null)}>
        <DialogContent className="sm:max-w-2xl">
          <DialogHeader>
            <DialogTitle className="font-mono">{open?.action}</DialogTitle>
            <DialogDescription>
              {open &&
                `${formatDateTime(open.created_at, locale)} · ${open.actor?.name ?? t('audit.system')}`}
              {open?.entity_type && ` · ${entityLabel(open.entity_type)} #${open.entity_id}`}
            </DialogDescription>
          </DialogHeader>
          <div className="grid gap-3 sm:grid-cols-2">
            <div>
              <p className="mb-1 text-sm font-medium">{t('audit.before')}</p>
              <Json value={open?.before} />
            </div>
            <div>
              <p className="mb-1 text-sm font-medium">{t('audit.after')}</p>
              <Json value={open?.after} />
            </div>
          </div>
          {open?.user_agent && (
            <p className="text-xs break-all text-muted-foreground">{open.user_agent}</p>
          )}
        </DialogContent>
      </Dialog>
    </>
  );
}
