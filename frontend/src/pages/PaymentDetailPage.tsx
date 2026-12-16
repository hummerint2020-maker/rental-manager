import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Link, useParams } from 'react-router-dom';
import { ArrowLeft, Undo2 } from 'lucide-react';
import { api, apiOnce, ApiError, newKey } from '../api';
import { Button } from '../components/ui/button';
import { Card } from '../components/ui/card';
import { FormDialog } from '../components/ui/form-dialog';
import { Input } from '../components/ui/input';
import { Label } from '../components/ui/label';
import { chargeTypeLabels, formatDate, formatMoney } from '../contracts';
import { useI18n } from '../i18n';
import { messageOf } from '../lib/errors';
import { FieldError, fieldErrors } from '../lib/fields';
import { useMe } from '../me';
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
  const me = useMe();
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
  const canReverse = data.status === 'posted' && (me.data?.current?.permissions.includes('payments.reverse') ?? false);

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
        {canReverse ? <ReverseDialog payment={data} /> : null}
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

/** Owner only (DOMAIN §11): a reason and the owner's password; the payment's receipt is voided with that reason. */
function ReverseDialog({ payment }: { payment: Payment }) {
  const { t } = useI18n();
  const client = useQueryClient();
  const [open, setOpen] = useState(false);
  const [reason, setReason] = useState('');
  const [password, setPassword] = useState('');
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [problem, setProblem] = useState<string | null>(null);
  const reset = (next: boolean) => {
    setOpen(next);
    setReason('');
    setPassword('');
    setErrors({});
    setProblem(null);
  };
  const reverse = useMutation({
    // A fresh key per attempt: a refused attempt is not stored, and a corrected password is a new request.
    mutationFn: () => apiOnce<Payment>('POST', `payments/${payment.id}/reverse`, { reason, password }, newKey()),
    onSuccess: (updated) => {
      client.setQueryData(['payment', payment.id], updated);
      void client.invalidateQueries({ queryKey: ['receipts'] });
      void client.invalidateQueries({ queryKey: ['charges'] });
      if (payment.receipt) void client.invalidateQueries({ queryKey: ['receipt', payment.receipt.id] });
      reset(false);
    },
    onError: (error) => {
      setPassword('');
      const fields = fieldErrors(error, t);
      if (fields) {
        setErrors(fields);
        setProblem(null);
      } else if (error instanceof ApiError && error.code === 'password_incorrect') {
        setErrors({ password: messageOf(error, t('somethingWrong')) });
        setProblem(null);
      } else {
        setErrors({});
        setProblem(messageOf(error, t('somethingWrong')));
      }
    },
    meta: { silent: true },
  });
  return (
    <FormDialog
      trigger={
        <Button variant="outline" className="ms-auto">
          <Undo2 className="size-4" aria-hidden />
          {t('reversePayment')}
        </Button>
      }
      title={t('reversePayment')}
      description={t('reversePaymentHint')}
      submit={t('reversePayment')}
      cancel={t('cancel')}
      open={open}
      onOpenChange={reset}
      onSubmit={() => reverse.mutate()}
      pending={reverse.isPending}
    >
      <div>
        <Label htmlFor="reverse-reason">{t('voidReason')}</Label>
        <textarea
          id="reverse-reason"
          className="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm"
          rows={3}
          maxLength={500}
          value={reason}
          onChange={(event) => setReason(event.target.value)}
          aria-invalid={errors.reason ? true : undefined}
          aria-describedby="reverse-reason-error"
        />
        <FieldError id="reverse-reason-error" message={errors.reason} />
      </div>
      <div>
        <Label htmlFor="reverse-password">{t('confirmPassword')}</Label>
        <Input
          id="reverse-password"
          type="password"
          autoComplete="current-password"
          dir="ltr"
          value={password}
          onChange={(event) => setPassword(event.target.value)}
          aria-invalid={errors.password ? true : undefined}
          aria-describedby="reverse-password-error"
        />
        <FieldError id="reverse-password-error" message={errors.password} />
      </div>
      {problem ? (
        <p role="alert" className="rounded-md bg-red-50 px-3 py-2 text-sm text-red-800">
          {problem}
        </p>
      ) : null}
    </FormDialog>
  );
}
