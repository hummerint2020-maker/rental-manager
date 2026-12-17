import { useState } from 'react';
import { useMutation, useQuery } from '@tanstack/react-query';
import { Link, useParams } from 'react-router-dom';
import { ArrowLeft, Copy, FileDown, RotateCcw } from 'lucide-react';
import { api, apiDownload, ApiError } from '../api';
import { Button } from '../components/ui/button';
import { Card } from '../components/ui/card';
import { Input } from '../components/ui/input';
import { Label } from '../components/ui/label';
import { chargeTypeLabels, formatDate, formatMoney } from '../contracts';
import { useI18n } from '../i18n';
import { useMe } from '../me';
import { methodLabels, type Receipt } from '../payments';
import { ReceiptBadge } from './ReceiptsPage';
import { NotFound } from './Screens';

function Field({ label, children }: { label: string; children: React.ReactNode }) {
  return (
    <div>
      <dt className="text-slate-500">{label}</dt>
      <dd className="font-medium">{children}</dd>
    </div>
  );
}

/** One receipt, drawn only from its snapshot so it always shows what was issued (DOMAIN §11). */
export function ReceiptDetailPage() {
  const { id = '' } = useParams();
  const { t, locale } = useI18n();
  const canRecord = useMe().data?.current?.permissions.includes('payments.approve') ?? false;
  const receipt = useQuery({
    queryKey: ['receipt', id],
    queryFn: () => api<Receipt>('GET', `receipts/${id}`),
    retry: false,
    meta: { silent: true },
  });
  const pdf = useMutation({
    mutationFn: (number: string) => apiDownload(`receipts/${id}/pdf`, `${number}.pdf`),
  });

  if (receipt.error instanceof ApiError && receipt.error.status === 404) return <NotFound />;
  if (!receipt.data) return <p className="text-sm text-slate-600">{t('loading')}</p>;
  const data = receipt.data;
  const snapshot = data.snapshot;
  const money = (amount: number) => formatMoney({ amount, currency: snapshot.currency }, locale);

  return (
    <section className="flex flex-col gap-4">
      <Link to="/receipts" className="flex items-center gap-1 text-sm text-teal-800 hover:underline">
        <ArrowLeft className="size-4 rtl:-scale-x-100" aria-hidden />
        {t('receipts')}
      </Link>
      <div className="flex flex-wrap items-center gap-3">
        <h1 className="text-2xl font-bold">
          {t('receipt')} <span dir="ltr">{snapshot.number}</span>
        </h1>
        <ReceiptBadge status={data.status} />
        <Button variant="outline" className="ms-auto" onClick={() => pdf.mutate(snapshot.number)} disabled={pdf.isPending}>
          <FileDown className="size-4" aria-hidden />
          {pdf.isPending ? t('preparingPdf') : t('downloadPdf')}
        </Button>
      </div>
      {data.status === 'voided' ? (
        <p role="status" className="rounded-md bg-red-50 p-3 text-sm text-red-800">
          {t('receiptVoidedNote')}
          {data.void_reason ? ` ${t('voidReason')}: ${data.void_reason}` : null}
          {data.replaced_by ? (
            <>
              {' '}
              {t('replacedBy')}{' '}
              <Link className="font-medium underline" to={`/receipts/${data.replaced_by.id}`}>
                <span dir="ltr">{data.replaced_by.number}</span>
              </Link>
            </>
          ) : null}
        </p>
      ) : null}
      {data.status === 'voided' && !data.replaced_by && canRecord && data.renter.id ? (
        <div>
          <Button asChild variant="outline">
            <Link to={`/renters/${data.renter.id}/payment?replaces=${encodeURIComponent(data.id)}`}>
              <RotateCcw className="size-4" aria-hidden />
              {t('recordAgain')}
            </Link>
          </Button>
        </div>
      ) : null}

      <Card className="flex flex-col gap-6">
        <div className="flex flex-wrap items-start justify-between gap-3">
          <p className="text-lg font-bold">{snapshot.issuer.name ?? ''}</p>
          <p className="text-3xl font-bold">{money(snapshot.amount)}</p>
        </div>
        <dl className="grid gap-4 text-sm sm:grid-cols-2">
          <Field label={t('receivedFrom')}>{snapshot.renter.name}</Field>
          <Field label={t('receivedOn')}>{formatDate(snapshot.payment.received_on, locale)}</Field>
          <Field label={t('paymentMethod')}>{snapshot.payment.method ? t(methodLabels[snapshot.payment.method]) : '—'}</Field>
          {snapshot.payment.reference ? (
            <Field label={t('paymentReference')}>
              <span dir="auto">{snapshot.payment.reference}</span>
            </Field>
          ) : null}
          <Field label={t('issuedOn')}>{formatDate(snapshot.issued_on, locale)}</Field>
          {snapshot.approved_by ? <Field label={t('approvedBy')}>{snapshot.approved_by}</Field> : null}
          {snapshot.replaces ? (
            <Field label={t('replacesReceipt')}>
              <span dir="ltr">{snapshot.replaces}</span>
            </Field>
          ) : null}
        </dl>

        <div className="overflow-x-auto">
          <table className="w-full text-sm">
            <thead className="text-slate-500">
              <tr>
                <th className="py-1 text-start font-medium">{t('receiptFor')}</th>
                <th className="py-1 text-start font-medium">{t('contractUnit')}</th>
                <th className="py-1 text-end font-medium">{t('amount')}</th>
              </tr>
            </thead>
            <tbody>
              {snapshot.lines.map((line) => (
                <tr key={line.charge_id} className="border-t border-slate-100">
                  <td className="py-1">
                    {line.description ?? t(chargeTypeLabels[line.type] ?? 'chargeOther')}
                    {line.period_start ? (
                      <span className="block text-xs text-slate-500">
                        {formatDate(line.period_start, locale)}
                        {line.period_end ? ` – ${formatDate(line.period_end, locale)}` : ''}
                      </span>
                    ) : null}
                  </td>
                  <td className="py-1">{line.unit ?? '—'}</td>
                  <td className="py-1 text-end">{money(line.amount)}</td>
                </tr>
              ))}
              {snapshot.unallocated > 0 ? (
                <tr className="border-t border-slate-100">
                  <td className="py-1" colSpan={2}>
                    {t('keptAsCredit')}
                  </td>
                  <td className="py-1 text-end">{money(snapshot.unallocated)}</td>
                </tr>
              ) : null}
              <tr className="border-t border-slate-300 font-bold">
                <td className="py-1" colSpan={2}>
                  {t('total')}
                </td>
                <td className="py-1 text-end">{money(snapshot.amount)}</td>
              </tr>
            </tbody>
          </table>
        </div>
        <p className="text-xs text-slate-500">
          {/* DOMAIN §11: the notice is printed in both languages whatever the reader's language. */}
          هذا الإيصال ليس فاتورة ضريبية. · <span lang="en">This receipt is not a tax invoice.</span>
        </p>
      </Card>
      {data.verify_url ? <VerifyLink url={data.verify_url} /> : null}
    </section>
  );
}

/** The public check link printed as a QR code on the PDF (PLAN T12.5), to copy and send with the receipt. */
function VerifyLink({ url }: { url: string }) {
  const { t } = useI18n();
  const [copied, setCopied] = useState(false);
  const copy = async () => {
    try {
      await navigator.clipboard.writeText(url);
      setCopied(true);
    } catch {
      // Without clipboard access the link is selected, ready to copy by hand.
      const input = document.getElementById('verify-link');
      if (input instanceof HTMLInputElement) input.select();
    }
  };
  return (
    <Card className="flex flex-col gap-2">
      <Label htmlFor="verify-link">{t('verifyLink')}</Label>
      <p className="text-sm text-slate-600">{t('verifyLinkHint')}</p>
      <div className="flex flex-wrap gap-2">
        <Input id="verify-link" readOnly dir="ltr" value={url} className="min-w-0 grow" onFocus={(event) => event.target.select()} />
        <Button variant="outline" onClick={() => void copy()}>
          <Copy className="size-4" aria-hidden />
          {copied ? t('copied') : t('copy')}
        </Button>
      </div>
    </Card>
  );
}
