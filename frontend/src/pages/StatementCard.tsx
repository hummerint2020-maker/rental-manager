import { useState } from 'react';
import { useMutation, useQuery } from '@tanstack/react-query';
import { FileDown, FileSpreadsheet } from 'lucide-react';
import { api, apiDownload } from '../api';
import { Button } from '../components/ui/button';
import { Card } from '../components/ui/card';
import { Input } from '../components/ui/input';
import { Label } from '../components/ui/label';
import { chargeTypeLabels, formatDate, formatMoney, type Money } from '../contracts';
import { useI18n, type MessageKey } from '../i18n';
import { messageOf } from '../lib/errors';
import { FieldError, fieldErrors } from '../lib/fields';
import { methodLabels, today, type Statement, type StatementCharge, type StatementLine } from '../payments';

const kindLabels: Record<string, MessageKey> = {
  payment: 'payment',
  credit: 'lineCreditUsed',
  reversal: 'lineReversal',
  waiver: 'waiveCharge',
  opening_credit: 'openingCredit',
  opening_deposit: 'openingDepositHeld',
  deposit_application: 'lineFromDeposit',
};

/** The renter statement for a range, with CSV and PDF copies (PLAN T5.8). */
export function StatementCard({ renterId }: { renterId: string }) {
  const { t, locale } = useI18n();
  const [from, setFrom] = useState(() => `${today().slice(0, 4)}-01-01`);
  const [to, setTo] = useState(today);
  const range = new URLSearchParams({ ...(from ? { from } : {}), ...(to ? { to } : {}) }).toString();
  const statement = useQuery({
    queryKey: ['statement', renterId, from, to],
    queryFn: () => api<Statement>('GET', `renters/${renterId}/statement?${range}`),
    retry: false,
    meta: { silent: true },
  });
  const download = useMutation({
    mutationFn: (format: 'csv' | 'pdf') =>
      apiDownload(`renters/${renterId}/statement/${format}?${range}`, `statement.${format}`),
  });
  const errors = (statement.error && fieldErrors(statement.error, t)) || {};
  const problem =
    statement.error && !fieldErrors(statement.error, t) ? messageOf(statement.error, t('somethingWrong')) : null;
  const money = (value: Money | null) => (value ? formatMoney(value, locale) : '');
  const data = statement.data;

  const chargeLabel = (charge: StatementCharge) => {
    const label = charge.description ?? t(chargeTypeLabels[charge.type] ?? 'chargeOther');
    return charge.period_start ? `${label} ${formatDate(charge.period_start, locale)}` : label;
  };
  const describe = (line: StatementLine) => {
    if (line.kind === 'charge' && line.charge) return chargeLabel(line.charge);
    if (line.kind === 'waiver' && line.charge) {
      return `${t('waiveCharge')}: ${chargeLabel(line.charge)}${line.reason ? ` (${line.reason})` : ''}`;
    }
    let label = t(kindLabels[line.kind] ?? 'payment');
    const method = line.transaction?.method;
    if (line.kind !== 'credit' && method) label += ` (${t(methodLabels[method])})`;
    const paid = [...new Set(line.charges.map(chargeLabel))];
    return paid.length > 0 ? `${label}: ${paid.join('، ')}` : label;
  };

  return (
    <Card className="flex flex-col gap-3">
      <div className="flex flex-wrap items-end gap-3">
        <div>
          <h2 className="text-lg font-bold">{t('statement')}</h2>
          <p className="text-xs text-slate-500">{t('statementHint')}</p>
        </div>
        <div className="ms-auto flex flex-wrap items-end gap-2">
          <DateField id="statement-from" label={t('statementFrom')} value={from} onChange={setFrom} error={errors.from} />
          <DateField id="statement-to" label={t('statementTo')} value={to} onChange={setTo} error={errors.to} />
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
      {problem || download.error ? (
        <p role="alert" className="rounded-md bg-red-50 px-3 py-2 text-sm text-red-800">
          {problem ?? messageOf(download.error, t('somethingWrong'))}
        </p>
      ) : null}
      {data ? (
        <div className="overflow-x-auto">
          <table className="w-full text-sm">
            <thead className="text-slate-500">
              <tr>
                <th className="py-1 text-start font-medium">{t('statementDate')}</th>
                <th className="py-1 text-start font-medium">{t('statementDetails')}</th>
                <th className="py-1 text-end font-medium">{t('debit')}</th>
                <th className="py-1 text-end font-medium">{t('creditSide')}</th>
                <th className="py-1 text-end font-medium">{t('runningBalance')}</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              <tr>
                <td className="py-1" />
                <td className="py-1 font-medium">{t('statementOpening')}</td>
                <td />
                <td />
                <td className="py-1 text-end">{money(data.opening_balance)}</td>
              </tr>
              {data.lines.length === 0 ? (
                <tr>
                  <td colSpan={5} className="py-2 text-slate-600">
                    {t('noStatementLines')}
                  </td>
                </tr>
              ) : (
                data.lines.map((line, index) => (
                  <tr key={`${line.kind}-${line.date}-${index}`}>
                    <td className="py-1 whitespace-nowrap">{formatDate(line.date, locale)}</td>
                    <td className="py-1">{describe(line)}</td>
                    <td className="py-1 text-end">{money(line.debit)}</td>
                    <td className="py-1 text-end">{money(line.credit)}</td>
                    <td className="py-1 text-end">{money(line.balance)}</td>
                  </tr>
                ))
              )}
              <tr className="font-bold">
                <td className="py-1" />
                <td className="py-1">{t('statementClosing')}</td>
                <td className="py-1 text-end">{money(data.total_debit)}</td>
                <td className="py-1 text-end">{money(data.total_credit)}</td>
                <td className="py-1 text-end" data-testid="statement-closing">
                  {money(data.closing_balance)}
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      ) : statement.isPending ? (
        <p className="text-sm text-slate-600">{t('loading')}</p>
      ) : null}
    </Card>
  );
}

function DateField({
  id,
  label,
  value,
  onChange,
  error,
}: {
  id: string;
  label: string;
  value: string;
  onChange: (value: string) => void;
  error?: string;
}) {
  return (
    <div>
      <Label htmlFor={id}>{label}</Label>
      <Input
        id={id}
        type="date"
        dir="ltr"
        value={value}
        aria-invalid={error ? true : undefined}
        aria-describedby={`${id}-error`}
        onChange={(event) => onChange(event.target.value)}
      />
      <FieldError id={`${id}-error`} message={error} />
    </div>
  );
}
