import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Link, useParams } from 'react-router-dom';
import { ArrowLeft, MessageCircleQuestion, Pencil, Undo2 } from 'lucide-react';
import { api, apiOnce, ApiError, newKey } from '../../api';
import { Button } from '../../components/ui/button';
import { ConfirmDialog } from '../../components/ui/alert-dialog';
import { Card } from '../../components/ui/card';
import { chargeTypeLabels, formatDate, formatMoney } from '../../contracts';
import { useI18n } from '../../i18n';
import { messageOf } from '../../lib/errors';
import { methodLabels } from '../../payments';
import { rejectReasonLabels, type RejectReason, type SubmissionDetail } from '../../submissions';
import { SubmissionBadge } from '../ApprovalsPage';
import { NotFound } from '../Screens';
import { ReceiptPdfButton } from './RenterPaymentsPage';

/** One of the renter's payment reports: where it stands, what staff asked or why they said no, and the receipt. */
export function RenterSubmissionPage() {
  const { id = '' } = useParams();
  const { t, locale } = useI18n();
  const client = useQueryClient();
  const [key] = useState(newKey);
  const [problem, setProblem] = useState<string | null>(null);
  const submission = useQuery({
    queryKey: ['submission', id],
    queryFn: () => api<SubmissionDetail>('GET', `submissions/${id}`),
    retry: false,
    meta: { silent: true },
  });
  const withdraw = useMutation({
    mutationFn: () => apiOnce<SubmissionDetail>('POST', `submissions/${id}/withdraw`, {}, key),
    onSuccess: (updated) => {
      client.setQueryData(['submission', id], updated);
      void client.invalidateQueries({ queryKey: ['submissions'] });
      void client.invalidateQueries({ queryKey: ['statement'] });
    },
    onError: (error) => {
      setProblem(messageOf(error, t('somethingWrong')));
      void client.invalidateQueries({ queryKey: ['submission', id] });
    },
    meta: { silent: true },
  });

  if (submission.error instanceof ApiError && submission.error.status === 404) return <NotFound />;
  if (!submission.data) return <p className="text-sm text-slate-600">{t('loading')}</p>;
  const data = submission.data;
  const decision = [...data.events].reverse().find((event) => event.action === 'clarification_requested' || event.action === 'rejected');
  const openNow = data.status === 'pending' || data.status === 'clarification_requested';

  return (
    <section className="mx-auto flex w-full max-w-md flex-col gap-4">
      <Link to="/payments" className="flex items-center gap-1 text-sm text-teal-800 hover:underline">
        <ArrowLeft className="size-4 rtl:-scale-x-100" aria-hidden />
        {t('paymentsAndReceipts')}
      </Link>
      <div className="flex flex-wrap items-center gap-3">
        <h1 className="text-2xl font-bold">{formatMoney(data.amount, locale)}</h1>
        <SubmissionBadge status={data.status} />
      </div>

      {decision && (data.status === 'clarification_requested' || data.status === 'rejected') ? (
        <Card className={data.status === 'rejected' ? 'border-red-200 bg-red-50' : 'border-sky-200 bg-sky-50'}>
          <p className="flex items-center gap-2 font-medium">
            <MessageCircleQuestion className="size-4" aria-hidden />
            {data.status === 'rejected' ? t('whyRejected') : t('staffAsked')}
          </p>
          {decision.reason_code && decision.reason_code in rejectReasonLabels ? (
            <p className="text-sm">{t(rejectReasonLabels[decision.reason_code as RejectReason])}</p>
          ) : null}
          {decision.note ? (
            <p className="whitespace-pre-line text-sm" dir="auto">
              {decision.note}
            </p>
          ) : null}
        </Card>
      ) : null}

      <Card>
        <dl className="grid grid-cols-2 gap-3 text-sm">
          <div>
            <dt className="text-slate-500">{t('paidOn')}</dt>
            <dd className="font-medium">{formatDate(data.paid_on, locale)}</dd>
          </div>
          <div>
            <dt className="text-slate-500">{t('paymentMethod')}</dt>
            <dd className="font-medium">{t(methodLabels[data.method])}</dd>
          </div>
          {data.reference ? (
            <div className="col-span-2">
              <dt className="text-slate-500">{t('paymentReference')}</dt>
              <dd className="font-medium" dir="auto">
                {data.reference}
              </dd>
            </div>
          ) : null}
        </dl>
        {data.charges.length > 0 ? (
          <ul className="mt-3 flex flex-col gap-1 border-t border-slate-100 pt-3 text-sm">
            {data.charges.map((charge) => (
              <li key={charge.id}>
                {charge.description ?? t(chargeTypeLabels[charge.type] ?? 'chargeOther')} · {formatDate(charge.due_date, locale)}
              </li>
            ))}
          </ul>
        ) : null}
      </Card>

      {data.payment?.receipt ? (
        <Card className="flex items-center justify-between gap-2 text-sm">
          <span>
            {t('receipt')} <span dir="ltr">{data.payment.receipt.number}</span>
          </span>
          <ReceiptPdfButton receipt={data.payment.receipt} />
        </Card>
      ) : null}

      {problem ? (
        <p role="alert" className="text-sm text-red-700">
          {problem}
        </p>
      ) : null}
      {openNow ? (
        <div className="flex flex-col gap-2">
          {data.status === 'clarification_requested' ? (
            <Button asChild className="min-h-11">
              <Link to={`/payments/${data.id}/edit`}>
                <Pencil className="size-4" aria-hidden />
                {t('editAndResend')}
              </Link>
            </Button>
          ) : null}
          <ConfirmDialog
            trigger={
              <Button type="button" variant="outline" className="min-h-11" disabled={withdraw.isPending}>
                <Undo2 className="size-4" aria-hidden />
                {t('withdrawReport')}
              </Button>
            }
            title={t('withdrawReport')}
            description={t('withdrawHint')}
            confirm={t('withdrawReport')}
            cancel={t('cancel')}
            onConfirm={() => withdraw.mutate()}
          />
        </div>
      ) : null}
    </section>
  );
}
