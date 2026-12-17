import { useState } from 'react';
import { keepPreviousData, useMutation, useQuery } from '@tanstack/react-query';
import { FileDown, FileSpreadsheet } from 'lucide-react';
import { api, apiDownload } from '../api';
import { Button } from '../components/ui/button';
import { Card } from '../components/ui/card';
import { Label } from '../components/ui/label';
import { Select } from '../components/ui/select';
import { formatMoney, type Money } from '../contracts';
import { useI18n } from '../i18n';
import { cn } from '../lib/utils';
import { messageOf } from '../lib/errors';
import { today } from '../payments';
import { formatMonth, type UnitStatementData } from '../reports';

const YEARS_BACK = 5;

/** A unit's year by month: due, collected, expenses, net and days let (PLAN T10.3), with CSV and PDF copies. */
export function UnitStatementCard({ unitId }: { unitId: string }) {
  const { t, locale } = useI18n();
  const thisYear = Number(today().slice(0, 4));
  const [year, setYear] = useState(thisYear);
  const statement = useQuery({
    queryKey: ['unit-statement', unitId, year],
    queryFn: () => api<UnitStatementData>('GET', `units/${unitId}/statement?year=${year}`),
    placeholderData: keepPreviousData,
  });
  const download = useMutation({
    mutationFn: (format: 'csv' | 'pdf') =>
      apiDownload(`units/${unitId}/statement/${format}?year=${year}`, `unit-statement.${format}`),
  });
  const money = (value: Money) => formatMoney(value, locale);
  const data = statement.data;
  const tone = (value: Money) => (value.amount < 0 ? 'text-red-700' : '');

  return (
    <Card className="flex flex-col gap-3" data-testid="unit-statement">
      <div className="flex flex-wrap items-end gap-3">
        <div>
          <h2 className="text-lg font-bold">{t('unitStatement')}</h2>
          <p className="text-xs text-slate-500">{t('unitStatementHint')}</p>
        </div>
        <div className="ms-auto flex flex-wrap items-end gap-2">
          <div>
            <Label htmlFor="unit-statement-year">{t('statementYear')}</Label>
            <Select id="unit-statement-year" value={year} onChange={(event) => setYear(Number(event.target.value))}>
              {Array.from({ length: YEARS_BACK + 1 }, (_, index) => thisYear - index).map((value) => (
                <option key={value} value={value}>
                  {value}
                </option>
              ))}
            </Select>
          </div>
          <Button variant="outline" onClick={() => download.mutate('csv')} disabled={!data || download.isPending}>
            <FileSpreadsheet className="size-4" aria-hidden />
            {t('downloadCsv')}
          </Button>
          <Button variant="outline" onClick={() => download.mutate('pdf')} disabled={!data || download.isPending}>
            <FileDown className="size-4" aria-hidden />
            {download.isPending ? t('preparingPdf') : t('downloadPdf')}
          </Button>
        </div>
      </div>
      {statement.isError || download.error ? (
        <p role="alert" className="rounded-md bg-red-50 px-3 py-2 text-sm text-red-800">
          {messageOf(statement.error ?? download.error, t('somethingWrong'))}
        </p>
      ) : null}
      {data ? (
        <>
          <dl className="grid gap-3 text-sm sm:grid-cols-4">
            <Figure label={t('collected')} value={money(data.total.collected)} />
            <Figure label={t('unitExpenses')} value={money(data.total.expenses)} />
            <Figure label={t('unitNet')} value={money(data.total.net)} testId="unit-net" />
            <Figure
              label={t('occupancy')}
              value={data.total.occupancy_percent === null ? '—' : `${data.total.occupancy_percent}%`}
              hint={t('daysLetOf')
                .replace('{count}', String(data.total.occupied_days))
                .replace('{days}', String(data.total.days))}
              testId="unit-occupancy"
            />
          </dl>
          <div className="overflow-x-auto">
            <table className="w-full text-sm">
              <thead className="text-slate-500">
                <tr>
                  <th className="py-1 text-start font-medium">{t('reportMonth')}</th>
                  <th className="py-1 text-end font-medium">{t('expected')}</th>
                  <th className="py-1 text-end font-medium">{t('collected')}</th>
                  <th className="py-1 text-end font-medium">{t('unitExpenses')}</th>
                  <th className="py-1 text-end font-medium">{t('unitNet')}</th>
                  <th className="py-1 text-end font-medium">{t('daysLet')}</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {data.rows.map((row) => (
                  <tr key={row.month}>
                    <td className="py-1">{formatMonth(row.month, locale)}</td>
                    <td className="py-1 text-end">{money(row.expected)}</td>
                    <td className="py-1 text-end">{money(row.collected)}</td>
                    <td className="py-1 text-end">{money(row.expenses)}</td>
                    <td className={cn('py-1 text-end', tone(row.net))}>{money(row.net)}</td>
                    <td className="py-1 text-end">{row.days === 0 ? '—' : `${row.occupied_days} / ${row.days}`}</td>
                  </tr>
                ))}
                <tr className="font-bold">
                  <td className="py-1">{t('total')}</td>
                  <td className="py-1 text-end">{money(data.total.expected)}</td>
                  <td className="py-1 text-end">{money(data.total.collected)}</td>
                  <td className="py-1 text-end">{money(data.total.expenses)}</td>
                  <td className={cn('py-1 text-end', tone(data.total.net))}>{money(data.total.net)}</td>
                  <td className="py-1 text-end">
                    {data.total.occupied_days} / {data.total.days}
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </>
      ) : statement.isPending ? (
        <p className="text-sm text-slate-600">{t('loading')}</p>
      ) : null}
    </Card>
  );
}

function Figure({ label, value, hint, testId }: { label: string; value: string; hint?: string; testId?: string }) {
  return (
    <div className="rounded-lg bg-slate-50 p-3" data-testid={testId}>
      <dt className="text-xs text-slate-500">{label}</dt>
      <dd className="text-lg font-bold">{value}</dd>
      {hint ? <dd className="text-xs text-slate-500">{hint}</dd> : null}
    </div>
  );
}
