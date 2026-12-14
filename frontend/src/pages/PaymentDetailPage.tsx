import { useQuery } from '@tanstack/react-query';
import { Link, useParams } from 'react-router-dom';
import { ArrowLeft } from 'lucide-react';
import { api, ApiError } from '../api';
import { Card } from '../components/ui/card';
import { chargeTypeLabels, formatDate, formatMoney } from '../contracts';
import { useI18n } from '../i18n';
import { methodLabels, type Payment } from '../payments';
import { NotFound } from './Screens';

function Field({ label, children }: { label: string; children: React.ReactNode }) {
  return (
    <div>
      <dt className="text-slate-500">{label}</dt>
      <dd className="font-medium">{children}</dd>
    </div>
  );
}

export function PaymentDetailPage() {
  const { id = '' } = useParams();
  const { t, locale } = useI18n();
  const payment = useQuery({
    queryKey: ['payment', id],
    queryFn: () => api<Payment>('GET', `payments/${id}`),
    retry: false,
    meta: { silent: true },
  });

  if (payment.error instanceof ApiError && payment.error.status === 404) return <NotFound />;
  if (!payment.data) return <p className="text-sm text-slate-600">{t('loading')}</p>;
  const data = payment.data;
  const live = data.allocations.filter((line) => !line.reversed);

  return (
    <section className="flex flex-col gap-4">
      {data.renter ? (
        <Link to={`/renters/${data.renter.id}`} className="flex items-center gap-1 text-sm text-teal-800 hover:underline">
          <ArrowLeft className="size-4 rtl:-scale-x-100" aria-hidden />
          {t('backToRenter')}
        </Link>
      ) : null}
      <div className="flex flex-wrap items-center gap-3">
        <h1 className="text-2xl font-bold">
          {t('payment')} {formatMoney(data.amount, locale)}
        </h1>
        <span
          className={
            data.status === 'posted'
              ? 'rounded bg-teal-50 px-2 py-0.5 text-xs text-teal-800'
              : 'rounded bg-slate-100 px-2 py-0.5 text-xs text-slate-600'
          }
        >
          {t(data.status === 'posted' ? 'paymentPosted' : 'paymentReversed')}
        </span>
      </div>

      <Card>
        <dl className="grid gap-4 text-sm sm:grid-cols-2">
          {data.renter ? <Field label={t('contractRenter')}>{data.renter.name}</Field> : null}
          <Field label={t('receivedOn')}>{formatDate(data.received_on, locale)}</Field>
          <Field label={t('paymentMethod')}>{data.method ? t(methodLabels[data.method]) : '—'}</Field>
          {data.reference ? (
            <Field label={t('paymentReference')}>
              <span dir="auto">{data.reference}</span>
            </Field>
          ) : null}
          <Field label={t('keptAsCredit')}>{formatMoney(data.unallocated, locale)}</Field>
          {data.receipt ? (
            <Field label={t('receipt')}>
              <Link to={`/receipts/${data.receipt.id}`} className="text-teal-800 hover:underline">
                <span dir="ltr">{data.receipt.number}</span>
              </Link>
            </Field>
          ) : null}
        </dl>
      </Card>

      <Card>
        <h2 className="mb-4 text-lg font-bold">{t('appliedTo')}</h2>
        {live.length === 0 ? (
          <p className="text-sm text-slate-600">{t('noAllocations')}</p>
        ) : (
          <div className="overflow-x-auto">
            <table className="w-full text-sm">
              <thead className="text-slate-500">
                <tr>
                  <th className="py-1 text-start font-medium">{t('chargeType')}</th>
                  <th className="py-1 text-start font-medium">{t('dueDate')}</th>
                  <th className="py-1 text-end font-medium">{t('amount')}</th>
                </tr>
              </thead>
              <tbody>
                {live.map((line, index) => (
                  <tr key={line.charge?.id ?? index} className="border-t border-slate-100">
                    <td className="py-1">
                      {line.charge?.description ?? t(chargeTypeLabels[line.charge?.type ?? 'other'] ?? 'chargeOther')}
                    </td>
                    <td className="py-1">{line.charge ? formatDate(line.charge.due_date, locale) : '—'}</td>
                    <td className="py-1 text-end">{formatMoney(line.amount, locale)}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </Card>
    </section>
  );
}
