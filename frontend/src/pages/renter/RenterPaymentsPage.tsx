import { useMutation, useQuery } from '@tanstack/react-query';
import { Link } from 'react-router-dom';
import { ChevronRight, FileDown } from 'lucide-react';
import { apiDownload, apiPage } from '../../api';
import { Button } from '../../components/ui/button';
import { Card } from '../../components/ui/card';
import { formatDate, formatMoney } from '../../contracts';
import { useI18n } from '../../i18n';
import { messageOf } from '../../lib/errors';
import { methodLabels, type ReceiptSummary } from '../../payments';
import type { Submission } from '../../submissions';
import { SubmissionBadge } from '../ApprovalsPage';
import { ReceiptBadge } from '../ReceiptsPage';

export function ReceiptPdfButton({ receipt }: { receipt: Pick<ReceiptSummary, 'id' | 'number'> }) {
  const { t } = useI18n();
  const download = useMutation({
    mutationFn: () => apiDownload(`receipts/${receipt.id}/pdf`, `${receipt.number}.pdf`),
  });
  return (
    <span className="flex flex-col items-end">
      <Button
        type="button"
        variant="outline"
        aria-label={`${t('downloadReceipt')} ${receipt.number}`}
        disabled={download.isPending}
        onClick={() => download.mutate()}
      >
        <FileDown className="size-4" aria-hidden />
        PDF
      </Button>
      {download.isError ? <span className="text-xs text-red-700">{messageOf(download.error, t('somethingWrong'))}</span> : null}
    </span>
  );
}

/** The renter's payment reports with their status, and their receipts (PLAN T6.4). */
export function RenterPaymentsPage() {
  const { t, locale } = useI18n();
  const submissions = useQuery({
    queryKey: ['submissions', 'own', 'all'],
    queryFn: () => apiPage<Submission>('submissions?per_page=100'),
  });
  const receipts = useQuery({
    queryKey: ['receipts', 'own', 'all'],
    queryFn: () => apiPage<ReceiptSummary>('receipts?per_page=100'),
  });

  return (
    <section className="mx-auto flex w-full max-w-md flex-col gap-4">
      <h1 className="text-xl font-bold sm:text-2xl">{t('paymentsAndReceipts')}</h1>

      <Card className="flex flex-col gap-2 overflow-hidden p-0 sm:p-0">
        <h2 className="px-4 pt-4 text-lg font-bold">{t('yourReports')}</h2>
        {submissions.data && submissions.data.data.length === 0 ? (
          <p className="px-4 pb-4 text-sm text-slate-600">{t('noReportsYet')}</p>
        ) : (
          <ul className="divide-y divide-slate-100">
            {(submissions.data?.data ?? []).map((submission) => (
              <li key={submission.id}>
                <Link
                  to={`/payments/${submission.id}`}
                  className="flex items-center justify-between gap-2 px-4 py-3 hover:bg-slate-50"
                >
                  <span className="flex flex-col text-sm">
                    <span className="font-medium">{formatMoney(submission.amount, locale)}</span>
                    <span className="text-xs text-slate-500">
                      {formatDate(submission.paid_on, locale)} · {t(methodLabels[submission.method])}
                    </span>
                  </span>
                  <span className="flex items-center gap-1">
                    <SubmissionBadge status={submission.status} />
                    <ChevronRight className="size-4 text-slate-400 rtl:-scale-x-100" aria-hidden />
                  </span>
                </Link>
              </li>
            ))}
          </ul>
        )}
      </Card>

      <Card className="flex flex-col gap-2 overflow-hidden p-0 sm:p-0">
        <h2 className="px-4 pt-4 text-lg font-bold">{t('receipts')}</h2>
        {receipts.data && receipts.data.data.length === 0 ? (
          <p className="px-4 pb-4 text-sm text-slate-600">{t('noReceiptsYet')}</p>
        ) : (
          <ul className="divide-y divide-slate-100">
            {(receipts.data?.data ?? []).map((receipt) => (
              <li key={receipt.id} className="flex items-center justify-between gap-2 px-4 py-3">
                <span className="flex flex-col text-sm">
                  <span className="font-medium">
                    <bdi dir="ltr">{receipt.number}</bdi>
                  </span>
                  <span className="text-xs text-slate-500">
                    {formatDate(receipt.received_on, locale)} · {formatMoney(receipt.amount, locale)}
                  </span>
                </span>
                <span className="flex items-center gap-2">
                  {receipt.status === 'voided' ? <ReceiptBadge status={receipt.status} /> : null}
                  <ReceiptPdfButton receipt={receipt} />
                </span>
              </li>
            ))}
          </ul>
        )}
      </Card>
    </section>
  );
}
