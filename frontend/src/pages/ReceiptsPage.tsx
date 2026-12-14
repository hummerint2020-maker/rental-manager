import { keepPreviousData, useQuery } from '@tanstack/react-query';
import { Link, useSearchParams } from 'react-router-dom';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import { apiPage } from '../api';
import { Button } from '../components/ui/button';
import { Card } from '../components/ui/card';
import { Input } from '../components/ui/input';
import { Label } from '../components/ui/label';
import { Select } from '../components/ui/select';
import { formatDate, formatMoney } from '../contracts';
import { useI18n } from '../i18n';
import { RECEIPT_STATUSES, receiptStatusLabels, type ReceiptStatus, type ReceiptSummary } from '../payments';

const PER_PAGE = 25;
const FILTERS = ['status', 'from', 'to', 'number'] as const;

export function ReceiptBadge({ status }: { status: ReceiptStatus }) {
  const { t } = useI18n();
  return (
    <span
      className={
        status === 'issued'
          ? 'rounded bg-teal-50 px-2 py-0.5 text-xs font-medium text-teal-800'
          : 'rounded bg-red-50 px-2 py-0.5 text-xs font-medium text-red-800'
      }
    >
      {t(receiptStatusLabels[status])}
    </span>
  );
}

/** The receipt register (PLAN T5.3), newest first, filtered by status, received date and number. */
export function ReceiptsPage() {
  const { t, locale } = useI18n();
  const [params, setParams] = useSearchParams();
  const page = Math.max(1, Number(params.get('page') ?? '1') || 1);
  const query = new URLSearchParams();
  for (const name of FILTERS) {
    const value = params.get(name);
    if (value) query.set(name, value);
  }
  query.set('page', String(page));
  query.set('per_page', String(PER_PAGE));
  const receipts = useQuery({
    queryKey: ['receipts', query.toString()],
    queryFn: () => apiPage<ReceiptSummary>(`receipts?${query.toString()}`),
    placeholderData: keepPreviousData,
  });
  const total = receipts.data?.meta.total ?? 0;
  const pages = Math.max(1, Math.ceil(total / PER_PAGE));
  const filter = (name: (typeof FILTERS)[number], value: string) => {
    const next = new URLSearchParams(params);
    next.delete('page');
    if (value) next.set(name, value);
    else next.delete(name);
    setParams(next);
  };
  const goTo = (target: number) => {
    const next = new URLSearchParams(params);
    next.set('page', String(target));
    setParams(next);
  };

  return (
    <section className="flex flex-col gap-4">
      <h1 className="text-2xl font-bold">{t('receipts')}</h1>

      <Card className="grid gap-4 p-4 sm:grid-cols-4">
        <div>
          <Label htmlFor="receipts-status">{t('receiptStatus')}</Label>
          <Select id="receipts-status" value={params.get('status') ?? ''} onChange={(event) => filter('status', event.target.value)}>
            <option value="">{t('allReceipts')}</option>
            {RECEIPT_STATUSES.map((value) => (
              <option key={value} value={value}>
                {t(receiptStatusLabels[value])}
              </option>
            ))}
          </Select>
        </div>
        <div>
          <Label htmlFor="receipts-from">{t('fromDate')}</Label>
          <Input id="receipts-from" type="date" value={params.get('from') ?? ''} onChange={(event) => filter('from', event.target.value)} />
        </div>
        <div>
          <Label htmlFor="receipts-to">{t('toDate')}</Label>
          <Input id="receipts-to" type="date" value={params.get('to') ?? ''} onChange={(event) => filter('to', event.target.value)} />
        </div>
        <div>
          <Label htmlFor="receipts-number">{t('searchNumber')}</Label>
          <Input
            id="receipts-number"
            dir="ltr"
            maxLength={40}
            defaultValue={params.get('number') ?? ''}
            onKeyDown={(event) => {
              if (event.key === 'Enter') filter('number', event.currentTarget.value.trim());
            }}
            onBlur={(event) => filter('number', event.target.value.trim())}
          />
        </div>
      </Card>

      <Card className="p-0">
        {receipts.data && receipts.data.data.length === 0 ? (
          <p className="p-6 text-sm text-slate-600">{t('noReceipts')}</p>
        ) : (
          <ul className="divide-y divide-slate-100">
            {(receipts.data?.data ?? []).map((receipt) => (
              <li key={receipt.id}>
                <Link to={`/receipts/${receipt.id}`} className="flex flex-wrap items-center justify-between gap-2 px-4 py-3 hover:bg-slate-50">
                  <span className="flex flex-col">
                    <span className="font-medium">
                      <span dir="ltr">{receipt.number}</span> · {receipt.renter.name ?? '—'}
                    </span>
                    <span className="text-xs text-slate-500">
                      {formatDate(receipt.received_on, locale)} · {formatMoney(receipt.amount, locale)}
                    </span>
                  </span>
                  <ReceiptBadge status={receipt.status} />
                </Link>
              </li>
            ))}
          </ul>
        )}
      </Card>

      {pages > 1 ? (
        <nav aria-label={t('pagination')} className="flex items-center justify-between text-sm">
          <Button variant="outline" disabled={page <= 1} onClick={() => goTo(page - 1)}>
            <ChevronLeft className="size-4 rtl:-scale-x-100" aria-hidden />
            {t('previous')}
          </Button>
          <span>
            {page} / {pages}
          </span>
          <Button variant="outline" disabled={page >= pages} onClick={() => goTo(page + 1)}>
            {t('next')}
            <ChevronRight className="size-4 rtl:-scale-x-100" aria-hidden />
          </Button>
        </nav>
      ) : null}
    </section>
  );
}
