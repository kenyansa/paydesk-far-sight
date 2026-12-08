import { ChartLineIcon, TableIcon } from 'lucide-react';
import { useState } from 'react';
import { CartesianGrid, Line, LineChart, XAxis, YAxis } from 'recharts';
import { useTranslation } from 'react-i18next';
import type { DashboardSummary } from '@paydesk/shared';
import { Button } from '@/components/ui/button';
import {
  Card,
  CardAction,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
} from '@/components/ui/card';
import {
  ChartContainer,
  ChartTooltip,
  ChartTooltipContent,
  type ChartConfig,
} from '@/components/ui/chart';
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from '@/components/ui/table';
import { formatAmount, formatCompact, formatDay } from '@/lib/format';

/**
 * 14-day collections line (spec 6.2 dashboard). One series, so no legend:
 * the title names it. 2px brand line, recessive grid, compact y-axis,
 * crosshair tooltip, and a table view of the same numbers.
 */
export function CollectionsChart({ daily }: { daily: DashboardSummary['daily'] }) {
  const { t, i18n } = useTranslation();
  const [asTable, setAsTable] = useState(false);
  const locale = i18n.resolvedLanguage === 'sw' ? 'sw-KE' : 'en-KE';

  const config = {
    amount: { label: t('dashboard.chartAmount'), color: 'var(--chart-1)' },
  } satisfies ChartConfig;

  return (
    <Card>
      <CardHeader>
        <CardTitle>{t('dashboard.chartTitle')}</CardTitle>
        <CardDescription>{t('dashboard.chartDescription')}</CardDescription>
        <CardAction>
          <Button
            variant="ghost"
            size="sm"
            onClick={() => setAsTable((v) => !v)}
            aria-pressed={asTable}
          >
            {asTable ? <ChartLineIcon aria-hidden="true" /> : <TableIcon aria-hidden="true" />}
            {asTable ? t('common.showChart') : t('common.showTable')}
          </Button>
        </CardAction>
      </CardHeader>
      <CardContent>
        {asTable ? (
          <div className="max-h-72 overflow-y-auto">
            <Table>
              <TableHeader>
                <TableRow>
                  <TableHead>{t('dashboard.chartDate')}</TableHead>
                  <TableHead className="text-right">{t('dashboard.chartAmount')}</TableHead>
                  <TableHead className="text-right">{t('dashboard.chartCount')}</TableHead>
                </TableRow>
              </TableHeader>
              <TableBody>
                {daily.map((d) => (
                  <TableRow key={d.date}>
                    <TableCell>{formatDay(d.date, locale)}</TableCell>
                    <TableCell className="text-right tabular-nums">
                      {formatAmount(d.amount)}
                    </TableCell>
                    <TableCell className="text-right tabular-nums">{d.count}</TableCell>
                  </TableRow>
                ))}
              </TableBody>
            </Table>
          </div>
        ) : (
          <ChartContainer config={config} className="aspect-auto h-64 w-full">
            <LineChart
              data={daily}
              margin={{ top: 8, right: 12, left: 0, bottom: 0 }}
              accessibilityLayer
            >
              <CartesianGrid vertical={false} strokeOpacity={0.5} />
              <XAxis
                dataKey="date"
                tickLine={false}
                axisLine={false}
                tickMargin={8}
                minTickGap={24}
                tickFormatter={(d: string) => formatDay(d, locale)}
              />
              <YAxis
                width={44}
                tickLine={false}
                axisLine={false}
                tickFormatter={(v: number) => formatCompact(v)}
                allowDecimals={false}
              />
              <ChartTooltip
                cursor={{ strokeDasharray: '3 3' }}
                content={
                  <ChartTooltipContent
                    labelFormatter={(_, payload) => {
                      const date = payload?.[0]?.payload?.date as string | undefined;
                      return date ? formatDay(date, locale) : '';
                    }}
                    formatter={(value, _name, item) => (
                      <div className="flex w-full justify-between gap-4">
                        <span className="text-muted-foreground">{t('dashboard.chartAmount')}</span>
                        <span className="font-medium tabular-nums">
                          {formatAmount(Number(value))}{' '}
                          <span className="text-muted-foreground">
                            ({(item.payload as { count: number }).count})
                          </span>
                        </span>
                      </div>
                    )}
                  />
                }
              />
              <Line
                dataKey="amount"
                type="monotone"
                stroke="var(--color-amount)"
                strokeWidth={2}
                dot={false}
                isAnimationActive={false}
                activeDot={{ r: 4, strokeWidth: 2, stroke: 'var(--card)' }}
              />
            </LineChart>
          </ChartContainer>
        )}
      </CardContent>
    </Card>
  );
}
