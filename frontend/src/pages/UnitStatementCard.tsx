import { useState } from 'react';
import { keepPreviousData, useMutation, useQuery } from '@tanstack/react-query';
import { FileDown, FileSpreadsheet } from 'lucide-react';
import { api, apiDownload } from '../api';
import { Button } from '../components/ui/button';
import { Card } from '../components/ui/card';
import { Problem } from '../components/ui/page';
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
          <h2 className="text-base font-bold">{t('unitStatement')}</h2>
          <p className="max-w-md text-xs text-slate-600">{t('unitStatementHint')}</p>
        </div>
        <div className="grid w-full grid-cols-2 items-end gap-2 sm:ms-auto sm:flex sm:w-auto sm:flex-wrap">
          <div className="col-span-2">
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
        <Problem>{messageOf(statement.error ?? download.error, t('somethingWrong'))}</Problem>
      ) : null}
      {data ? (
        <>
          <dl className="grid grid-cols-2 gap-3 text-sm sm:grid-cols-4">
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
<table className="rm-table">
              <thead>
                <tr>
                  <th>{t('reportMonth')}</th>
                  <th data-end>{t('expected')}</th>
                  <th data-end>{t('collected')}</th>
                  <th data-end>{t('unitExpenses')}</th>
                  <th data-end>{t('unitNet')}</th>
                  <th data-end>{t('daysLet')}</th>
                </tr>
              </thead>
              <tbody>
                {data.rows.map((row) => (
                  <tr key={row.month}>
                    <td data-slot="title">{formatMonth(row.month, locale)}</td>
                    <td data-end data-label={t('expected')}>{money(row.expected)}</td>
                    <td data-end data-label={t('collected')}>{money(row.collected)}</td>
                    <td data-end data-slot="sub" data-label={t('unitExpenses')}>{money(row.expenses)}</td>
                    <td data-end data-slot="value" className={cn(tone(row.net))}>{money(row.net)}</td>
                    <td data-end data-slot="sub" data-label={t('daysLet')}>{row.days === 0 ? '—' : `${row.occupied_days} / ${row.days}`}</td>
                  </tr>
                ))}
                <tr data-total>
                  <td data-slot="title">{t('total')}</td>
                  <td data-end data-label={t('expected')}>{money(data.total.expected)}</td>
                  <td data-end data-label={t('collected')}>{money(data.total.collected)}</td>
                  <td data-end data-slot="sub" data-label={t('unitExpenses')}>{money(data.total.expenses)}</td>
                  <td data-end data-slot="value" className={cn(tone(data.total.net))}>{money(data.total.net)}</td>
                  <td data-end data-slot="sub" data-label={t('daysLet')}>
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
