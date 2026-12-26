import type { ReactNode } from 'react';
import { keepPreviousData, useMutation, useQuery } from '@tanstack/react-query';
import { Link, useSearchParams } from 'react-router-dom';
import { FileDown, FileSpreadsheet } from 'lucide-react';
import { api, apiDownload, apiPage } from '../api';
import { Button } from '../components/ui/button';
import { Card } from '../components/ui/card';
import { Problem } from '../components/ui/page';
import { Input } from '../components/ui/input';
import { Label } from '../components/ui/label';
import { Select } from '../components/ui/select';
import { chargeTypeLabels, formatDate, formatMoney, type Money } from '../contracts';
import { settlementStatusLabels } from '../deposits';
import { useI18n, type MessageKey } from '../i18n';
import { cn } from '../lib/utils';
import { messageOf } from '../lib/errors';
import { FieldError, fieldErrors } from '../lib/fields';
import { RECEIPT_STATUSES, receiptStatusLabels } from '../payments';
import {
  OVERDUE_BUCKETS,
  REPORTS,
  formatMonth,
  type DepositsReport,
  type IncomeReport,
  type OverdueBucket,
  type OverdueReport,
  type ReceiptsReport,
  type ReportName,
} from '../reports';
import type { Renter } from '../renters';
import type { Unit } from '../units';
import { ReceiptBadge } from './ReceiptsPage';
import { StatementCard } from './StatementCard';

const reportLabels: Record<ReportName, MessageKey> = {
  overdue: 'reportOverdue',
  income: 'reportIncome',
  statement: 'reportStatement',
  receipts: 'reportReceipts',
  deposits: 'reportDeposits',
};

export const bucketLabels: Record<OverdueBucket, MessageKey> = {
  '1_30': 'bucket1to30',
  '31_60': 'bucket31to60',
  '61_90': 'bucket61to90',
  '91_plus': 'bucket91plus',
};

/** The MVP reports (PLAN T10.2), one tab each, with filters kept in the address and CSV and PDF copies. */
export function ReportsPage({ canSeeStatements }: { canSeeStatements: boolean }) {
  const { t } = useI18n();
  const [params, setParams] = useSearchParams();
  const shown = REPORTS.filter((name) => name !== 'statement' || canSeeStatements);
  const asked = params.get('report') as ReportName | null;
  const report = asked && shown.includes(asked) ? asked : 'overdue';
  const open = (name: ReportName) => setParams(new URLSearchParams({ report: name }));

  return (
    <section className="flex flex-col gap-4">
      <h1 className="text-xl font-bold sm:text-2xl">{t('reports')}</h1>
      <div role="tablist" aria-label={t('reports')} className="-mx-4 flex gap-1 overflow-x-auto border-b border-slate-200 px-4 sm:mx-0 sm:px-0">
        {shown.map((name) => (
          <button
            key={name}
            type="button"
            role="tab"
            aria-selected={name === report}
            onClick={() => open(name)}
            className={cn(
              'min-h-11 shrink-0 border-b-2 px-3 text-sm whitespace-nowrap',
              name === report
                ? 'border-brand-700 font-bold text-brand-800'
                : 'border-transparent text-slate-600 hover:text-slate-900',
            )}
          >
            {t(reportLabels[name])}
          </button>
        ))}
      </div>
      <div role="tabpanel">
        {report === 'overdue' ? <Overdue /> : null}
        {report === 'income' ? <Income /> : null}
        {report === 'statement' ? <RenterStatement /> : null}
        {report === 'receipts' ? <Receipts /> : null}
        {report === 'deposits' ? <Deposits /> : null}
      </div>
    </section>
  );
}

/** The filters of the open report, read from and written to the address. */
function useFilters(names: readonly string[]) {
  const [params, setParams] = useSearchParams();
  const query = new URLSearchParams();
  for (const name of names) {
    const value = params.get(name);
    if (value) query.set(name, value);
  }
  const set = (name: string, value: string) => {
    const next = new URLSearchParams(params);
    if (value) next.set(name, value);
    else next.delete(name);
    setParams(next);
  };
  return { query: query.toString(), get: (name: string) => params.get(name) ?? '', set };
}

function useReport<T>(name: string, query: string) {
  return useQuery({
    queryKey: ['report', name, query],
    queryFn: () => api<T>('GET', `reports/${name}${query ? `?${query}` : ''}`),
    placeholderData: keepPreviousData,
    retry: false,
    meta: { silent: true },
  });
}

type ToolbarProps = { name: string; query: string; ready: boolean; children?: ReactNode };

function Toolbar({ name, query, ready, children }: ToolbarProps) {
  const { t } = useI18n();
  const download = useMutation({
    mutationFn: (format: 'csv' | 'pdf') =>
      apiDownload(`reports/${name}/${format}${query ? `?${query}` : ''}`, `${name}.${format}`),
  });
  return (
    <Card className="flex flex-col gap-3 p-4">
      <div className="flex flex-wrap items-end gap-3">
        {children}
        <div className="flex w-full gap-2 *:grow sm:ms-auto sm:w-auto sm:*:grow-0">
          <Button variant="outline" onClick={() => download.mutate('csv')} disabled={!ready || download.isPending}>
            <FileSpreadsheet className="size-4" aria-hidden />
            {t('downloadCsv')}
          </Button>
          <Button variant="outline" onClick={() => download.mutate('pdf')} disabled={!ready || download.isPending}>
            <FileDown className="size-4" aria-hidden />
            {download.isPending ? t('preparingPdf') : t('downloadPdf')}
          </Button>
        </div>
      </div>
      {download.error ? (
        <Problem>{messageOf(download.error, t('somethingWrong'))}</Problem>
      ) : null}
    </Card>
  );
}

function Field({ id, label, error, children }: { id: string; label: string; error?: string; children: ReactNode }) {
  return (
    <div className="w-full sm:w-auto sm:min-w-44">
      <Label htmlFor={id}>{label}</Label>
      {children}
      <FieldError id={`${id}-error`} message={error} />
    </div>
  );
}

type RenterSelectProps = { id: string; value: string; onChange: (value: string) => void; empty: MessageKey };

function RenterSelect({ id, value, onChange, empty }: RenterSelectProps) {
  const { t } = useI18n();
  const renters = useQuery({ queryKey: ['renters', 'picker'], queryFn: () => apiPage<Renter>('renters?per_page=100') });
  return (
    <Select id={id} value={value} onChange={(event) => onChange(event.target.value)}>
      <option value="">{t(empty)}</option>
      {(renters.data?.data ?? []).map((renter) => (
        <option key={renter.id} value={renter.id}>
          {renter.full_name}
        </option>
      ))}
    </Select>
  );
}

/** Loading, a problem that is not about a field, or the report itself. */
function Body<T>({ report, children }: { report: ReturnType<typeof useReport<T>>; children: (data: T) => ReactNode }) {
  const { t } = useI18n();
  if (report.data) return <>{children(report.data)}</>;
  if (report.isError && !fieldErrors(report.error, t)) {
    return (
      <Problem>{messageOf(report.error, t('somethingWrong'))}</Problem>
    );
  }
  return report.isPending ? <p className="text-sm text-slate-600">{t('loading')}</p> : null;
}

type TableProps = { head: { label: string; end?: boolean }[]; children: ReactNode; testId: string };

function Table({ head, children, testId }: TableProps) {
  return (
    <Card className="overflow-x-auto">
      <table className="rm-table" data-testid={testId}>
        <thead>
          <tr>
            {head.map((column) => (
              <th key={column.label} data-end={column.end || undefined}>
                {column.label}
              </th>
            ))}
          </tr>
        </thead>
        <tbody>{children}</tbody>
      </table>
    </Card>
  );
}

function Empty({ columns }: { columns: number }) {
  const { t } = useI18n();
  return (
    <tr>
      <td colSpan={columns} data-slot="wide">
        {t('noReportRows')}
      </td>
    </tr>
  );
}

function Overdue() {
  const { t, locale } = useI18n();
  const filters = useFilters(['renter_id', 'unit_id']);
  const report = useReport<OverdueReport>('overdue', filters.query);
  const units = useQuery({ queryKey: ['units', 'picker'], queryFn: () => apiPage<Unit>('units?per_page=100') });
  const money = (value: Money) => formatMoney(value, locale);
  return (
    <div className="flex flex-col gap-4">
      <Toolbar name="overdue" query={filters.query} ready={!!report.data}>
        <Field id="overdue-renter" label={t('reportRenter')}>
          <RenterSelect
            id="overdue-renter"
            value={filters.get('renter_id')}
            onChange={(value) => filters.set('renter_id', value)}
            empty="allRenters"
          />
        </Field>
        <Field id="overdue-unit" label={t('unitLabel')}>
          <Select
            id="overdue-unit"
            value={filters.get('unit_id')}
            onChange={(event) => filters.set('unit_id', event.target.value)}
          >
            <option value="">{t('allUnits')}</option>
            {(units.data?.data ?? []).map((unit) => (
              <option key={unit.id} value={unit.id}>
                {unit.name}
              </option>
            ))}
          </Select>
        </Field>
      </Toolbar>
      <Body report={report}>
        {(data) => (
          <>
            <div className="grid grid-cols-2 gap-3 xl:grid-cols-5" data-testid="overdue-buckets">
              {OVERDUE_BUCKETS.map((bucket) => (
                <Card key={bucket} className="p-4 sm:p-4">
                  <p className="text-xs text-slate-500">{t(bucketLabels[bucket])}</p>
                  <p className="text-lg font-bold">{money(data.buckets[bucket])}</p>
                </Card>
              ))}
              <Card className="order-first col-span-2 border-red-200 bg-red-50 p-4 sm:p-4 xl:order-none xl:col-span-1">
                <p className="text-xs text-red-800">{t('total')}</p>
                <p className="text-lg font-bold text-red-900" data-testid="overdue-total">
                  {money(data.total)}
                </p>
              </Card>
            </div>
            <Table
              testId="overdue-report"
              head={[
                { label: t('reportRenter') },
                { label: t('unitLabel') },
                { label: t('reportCharge') },
                { label: t('dueDate') },
                { label: t('daysOverdue'), end: true },
                { label: t('remaining'), end: true },
              ]}
            >
              {data.rows.length === 0 ? (
                <Empty columns={6} />
              ) : (
                data.rows.map((row) => (
                  <tr key={row.charge.id}>
                    <td data-slot="title">
                      <Link to={`/renters/${row.renter.id}`} className="text-brand-800 hover:underline">
                        {row.renter.name}
                      </Link>
                    </td>
                    <td>{row.unit?.name ?? '—'}</td>
                    <td>
                      {row.charge.description ?? t(chargeTypeLabels[row.charge.type] ?? 'chargeOther')}
                    </td>
                    <td className="whitespace-nowrap">{formatDate(row.charge.due_date, locale)}</td>
                    <td data-end data-slot="sub" data-label={t('daysOverdue')}>{row.days_overdue}</td>
                    <td data-end data-slot="value" className="font-bold">{money(row.remaining)}</td>
                  </tr>
                ))
              )}
            </Table>
          </>
        )}
      </Body>
    </div>
  );
}

function Income() {
  const { t, locale } = useI18n();
  const filters = useFilters(['from', 'to']);
  const report = useReport<IncomeReport>('income', filters.query);
  const errors = (report.error && fieldErrors(report.error, t)) || {};
  const money = (value: Money) => formatMoney(value, locale);
  const tone = (value: Money) => (value.amount < 0 ? 'text-red-700' : value.amount > 0 ? 'text-brand-800' : '');
  return (
    <div className="flex flex-col gap-4">
      <Toolbar name="income" query={filters.query} ready={!!report.data && !report.isError}>
        {(['from', 'to'] as const).map((name) => (
          <Field
            key={name}
            id={`income-${name}`}
            label={t(name === 'from' ? 'statementFrom' : 'statementTo')}
            error={errors[name]}
          >
            <Input
              id={`income-${name}`}
              type="month"
              dir="ltr"
              value={filters.get(name) || report.data?.filters[name] || ''}
              aria-invalid={errors[name] ? true : undefined}
              aria-describedby={`income-${name}-error`}
              onChange={(event) => filters.set(name, event.target.value)}
            />
          </Field>
        ))}
        <p className="pb-2 text-xs text-slate-500">{t('incomeRangeHint')}</p>
      </Toolbar>
      <Body report={report}>
        {(data) => (
          <>
            <Table
              testId="income-report"
              head={[
                { label: t('reportMonth') },
                { label: t('expected'), end: true },
                { label: t('collected'), end: true },
                { label: t('difference'), end: true },
              ]}
            >
              {data.rows.map((row) => (
                <tr key={row.month}>
                  <td data-slot="title">{formatMonth(row.month, locale)}</td>
                  <td data-end data-label={t('expected')}>{money(row.expected)}</td>
                  <td data-end data-slot="value">{money(row.collected)}</td>
                  <td data-end data-slot="sub" data-label={t('difference')} className={cn(tone(row.difference))}>{money(row.difference)}</td>
                </tr>
              ))}
              <tr data-total>
                <td data-slot="title">{t('total')}</td>
                <td data-end data-label={t('expected')}>{money(data.total.expected)}</td>
                <td data-end data-slot="value" data-testid="income-collected">
                  {money(data.total.collected)}
                </td>
                <td data-end data-slot="sub" data-label={t('difference')} className={cn(tone(data.total.difference))}>{money(data.total.difference)}</td>
              </tr>
            </Table>
            <p className="text-xs text-slate-500">{t('incomeNote')}</p>
          </>
        )}
      </Body>
    </div>
  );
}

function RenterStatement() {
  const { t } = useI18n();
  const filters = useFilters(['renter_id']);
  const renter = filters.get('renter_id');
  return (
    <div className="flex flex-col gap-4">
      <Card className="p-4">
        <Field id="statement-renter" label={t('reportRenter')}>
          <RenterSelect
            id="statement-renter"
            value={renter}
            onChange={(value) => filters.set('renter_id', value)}
            empty="chooseRenter"
          />
        </Field>
      </Card>
      {renter ? <StatementCard renterId={renter} /> : <p className="text-sm text-slate-600">{t('chooseRenterHint')}</p>}
    </div>
  );
}

function Receipts() {
  const { t, locale } = useI18n();
  const filters = useFilters(['from', 'to', 'status', 'renter_id']);
  const report = useReport<ReceiptsReport>('receipts', filters.query);
  const errors = (report.error && fieldErrors(report.error, t)) || {};
  const money = (value: Money) => formatMoney(value, locale);
  const summary = (key: MessageKey, part: { count: number; amount: Money }) =>
    t(key).replace('{count}', String(part.count)).replace('{amount}', money(part.amount));
  return (
    <div className="flex flex-col gap-4">
      <Toolbar name="receipts" query={filters.query} ready={!!report.data && !report.isError}>
        {(['from', 'to'] as const).map((name) => (
          <Field
            key={name}
            id={`receipts-${name}`}
            label={t(name === 'from' ? 'statementFrom' : 'statementTo')}
            error={errors[name]}
          >
            <Input
              id={`receipts-${name}`}
              type="date"
              dir="ltr"
              value={filters.get(name) || report.data?.filters[name] || ''}
              aria-invalid={errors[name] ? true : undefined}
              aria-describedby={`receipts-${name}-error`}
              onChange={(event) => filters.set(name, event.target.value)}
            />
          </Field>
        ))}
        <Field id="receipts-status" label={t('receiptStatus')}>
          <Select
            id="receipts-status"
            value={filters.get('status')}
            onChange={(event) => filters.set('status', event.target.value)}
          >
            <option value="">{t('allReceipts')}</option>
            {RECEIPT_STATUSES.map((value) => (
              <option key={value} value={value}>
                {t(receiptStatusLabels[value])}
              </option>
            ))}
          </Select>
        </Field>
        <Field id="receipts-renter" label={t('reportRenter')}>
          <RenterSelect
            id="receipts-renter"
            value={filters.get('renter_id')}
            onChange={(value) => filters.set('renter_id', value)}
            empty="allRenters"
          />
        </Field>
      </Toolbar>
      <Body report={report}>
        {(data) => (
          <>
            <p className="text-sm text-slate-700" data-testid="receipts-summary">
              {summary('issuedSummary', data.issued)}
              {' · '}
              {summary('voidedSummary', data.voided)}
            </p>
            <Table
              testId="receipts-report"
              head={[
                { label: t('receiptNumber') },
                { label: t('receivedOn') },
                { label: t('reportRenter') },
                { label: t('receiptStatus') },
                { label: t('amount'), end: true },
              ]}
            >
              {data.rows.length === 0 ? (
                <Empty columns={5} />
              ) : (
                data.rows.map((row) => (
                  <tr key={row.id}>
                    <td dir="ltr">
                      <Link to={`/receipts/${row.id}`} className="text-brand-800 hover:underline">
                        {row.number}
                      </Link>
                    </td>
                    <td className="whitespace-nowrap">{formatDate(row.received_on, locale)}</td>
                    <td data-slot="title">{row.renter.name}</td>
                    <td data-slot="sub">
                      <ReceiptBadge status={row.status} />
                      {row.void_reason ? <span className="ms-2 text-xs text-slate-500">{row.void_reason}</span> : null}
                    </td>
                    <td data-end data-slot="value" className={cn(row.status === 'voided' && 'text-slate-400 line-through')}>
                      {money(row.amount)}
                    </td>
                  </tr>
                ))
              )}
            </Table>
          </>
        )}
      </Body>
    </div>
  );
}

function Deposits() {
  const { t, locale } = useI18n();
  const report = useReport<DepositsReport>('deposits', '');
  const money = (value: Money) => formatMoney(value, locale);
  return (
    <div className="flex flex-col gap-4">
      <Toolbar name="deposits" query="" ready={!!report.data}>
        <p className="text-sm text-slate-600">{t('depositsNote')}</p>
      </Toolbar>
      <Body report={report}>
        {(data) => (
          <Table
            testId="deposits-report"
            head={[
              { label: t('unitLabel') },
              { label: t('reportRenter') },
              { label: t('contractEnd') },
              { label: t('depositSettlement') },
              { label: t('depositHeld'), end: true },
            ]}
          >
            {data.rows.length === 0 ? (
              <Empty columns={5} />
            ) : (
              data.rows.map((row) => (
                <tr key={row.contract.id}>
                  <td data-slot="title">
                    <Link to={`/contracts/${row.contract.id}`} className="text-brand-800 hover:underline">
                      {row.unit.name}
                    </Link>
                  </td>
                  <td>{row.renter.name}</td>
                  <td className="whitespace-nowrap">{formatDate(row.contract.end_date, locale)}</td>
                  <td data-slot={row.settlement ? 'sub' : 'skip'}>
                    {row.settlement ? (
                      <Link to={`/deposit-settlements/${row.settlement.id}`} className="text-brand-800 hover:underline">
                        {t(settlementStatusLabels[row.settlement.status])}
                      </Link>
                    ) : (
                      '—'
                    )}
                  </td>
                  <td data-end data-slot="value" className="font-bold">{money(row.held)}</td>
                </tr>
              ))
            )}
            <tr data-total>
              <td colSpan={4} data-slot="title">
                {t('total')}
              </td>
              <td data-end data-slot="value" data-testid="deposits-total">
                {money(data.total)}
              </td>
            </tr>
          </Table>
        )}
      </Body>
    </div>
  );
}
