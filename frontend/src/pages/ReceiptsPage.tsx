import { keepPreviousData, useQuery } from '@tanstack/react-query';
import { ReceiptText } from 'lucide-react';
import { apiPage } from '../api';
import { ListBody } from '../components/ListBody';
import { Filters } from '../components/ui/filters';
import { Input } from '../components/ui/input';
import { Label } from '../components/ui/label';
import { Badge, ListRow, PageHeader } from '../components/ui/page';
import { Select } from '../components/ui/select';
import { formatDate, formatMoney } from '../contracts';
import { useI18n } from '../i18n';
import { useListParams } from '../lib/list';
import { RECEIPT_STATUSES, receiptStatusLabels, type ReceiptStatus, type ReceiptSummary } from '../payments';

export function ReceiptBadge({ status }: { status: ReceiptStatus }) {
  const { t } = useI18n();
  return <Badge tone={status === 'issued' ? 'good' : 'bad'}>{t(receiptStatusLabels[status])}</Badge>;
}

/** The receipt register (PLAN T5.3), newest first, filtered by status, received date and number. */
export function ReceiptsPage() {
  const { t, locale } = useI18n();
  const list = useListParams(['status', 'from', 'to', 'number']);
  const receipts = useQuery({
    queryKey: ['receipts', list.query],
    queryFn: () => apiPage<ReceiptSummary>(`receipts?${list.query}`),
    placeholderData: keepPreviousData,
  });

  return (
    <section className="flex flex-col gap-4">
      <PageHeader title={t('receipts')} />
      <Filters
        active={list.active}
        search={{
          id: 'receipts-number',
          label: t('searchNumber'),
          value: list.get('number'),
          onSearch: (value) => list.set('number', value),
          ltr: true,
        }}
      >
        <div>
          <Label htmlFor="receipts-status">{t('receiptStatus')}</Label>
          <Select id="receipts-status" value={list.get('status')} onChange={(event) => list.set('status', event.target.value)}>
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
          <Input id="receipts-from" type="date" value={list.get('from')} onChange={(event) => list.set('from', event.target.value)} />
        </div>
        <div>
          <Label htmlFor="receipts-to">{t('toDate')}</Label>
          <Input id="receipts-to" type="date" value={list.get('to')} onChange={(event) => list.set('to', event.target.value)} />
        </div>
      </Filters>

      <ListBody result={receipts.data} failed={receipts.isError} list={list} empty={{ icon: ReceiptText, title: t('noReceipts'), hint: t('noReceiptsHint') }}>
        {(receipt) => (
          <ListRow
            key={receipt.id}
            to={`/receipts/${receipt.id}`}
            title={receipt.renter.name ?? '—'}
            meta={
              <>
                <span className="block">{formatDate(receipt.received_on, locale)}</span>
                <span dir="ltr">{receipt.number}</span>
              </>
            }
            value={
              <span className={receipt.status === 'voided' ? 'text-slate-500 line-through' : undefined}>{formatMoney(receipt.amount, locale)}</span>
            }
            // An issued receipt is the ordinary case; only a voided one needs saying.
            badge={receipt.status === 'voided' ? <ReceiptBadge status={receipt.status} /> : undefined}
          />
        )}
      </ListBody>
    </section>
  );
}
