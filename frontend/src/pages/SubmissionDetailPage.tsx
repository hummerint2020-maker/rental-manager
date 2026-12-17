import { useMemo, useState, type FormEvent, type ReactNode } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Link, useParams } from 'react-router-dom';
import { ArrowLeft, Check, MessageCircleQuestion, TriangleAlert, X } from 'lucide-react';
import { api, apiOnce, ApiError, apiPage, newKey } from '../api';
import { ProofViewer } from '../components/ProofViewer';
import { Button } from '../components/ui/button';
import { Card } from '../components/ui/card';
import { FormDialog } from '../components/ui/form-dialog';
import { Input } from '../components/ui/input';
import { Label } from '../components/ui/label';
import { Select } from '../components/ui/select';
import { chargeTypeLabels, formatDate, formatMoney, toMajorText, toMinor } from '../contracts';
import { useI18n } from '../i18n';
import { messageOf } from '../lib/errors';
import { FieldError, fieldErrors } from '../lib/fields';
import { useMe } from '../me';
import { methodLabels, today, type ChargeItem } from '../payments';
import {
  eventLabels,
  REJECT_REASONS,
  rejectReasonLabels,
  type RejectReason,
  type SubmissionDetail,
} from '../submissions';
import { SubmissionBadge } from './ApprovalsPage';
import { NotFound } from './Screens';

function Field({ label, children }: { label: string; children: ReactNode }) {
  return (
    <div>
      <dt className="text-slate-500">{label}</dt>
      <dd className="font-medium">{children}</dd>
    </div>
  );
}

/** One payment report (PLAN T6.3): its proof, what the renter said, the decision and its history. */
export function SubmissionDetailPage() {
  const { id = '' } = useParams();
  const { t, locale } = useI18n();
  const me = useMe();
  const submission = useQuery({
    queryKey: ['submission', id],
    queryFn: () => api<SubmissionDetail>('GET', `submissions/${id}`),
    retry: false,
    meta: { silent: true },
  });

  if (submission.error instanceof ApiError && submission.error.status === 404) return <NotFound />;
  if (!submission.data) return <p className="text-sm text-slate-600">{t('loading')}</p>;
  const data = submission.data;
  const canDecide = data.status === 'pending' && (me.data?.current?.permissions.includes('payments.approve') ?? false);
  const canSeeRenter = me.data?.current?.permissions.includes('renters.view') ?? false;
  const canSeeFiles = me.data?.current?.permissions.includes('documents.view') ?? false;

  return (
    <section className="flex flex-col gap-4">
      <Link to="/approvals" className="flex items-center gap-1 text-sm text-teal-800 hover:underline">
        <ArrowLeft className="size-4 rtl:-scale-x-100" aria-hidden />
        {t('backToApprovals')}
      </Link>
      <div className="flex flex-wrap items-center gap-3">
        <h1 className="text-2xl font-bold">
          {t('paymentReport')} {formatMoney(data.amount, locale)}
        </h1>
        <SubmissionBadge status={data.status} />
      </div>

      {data.duplicate ? (
        <p role="status" className="flex items-start gap-2 rounded-md bg-amber-50 p-3 text-sm text-amber-900">
          <TriangleAlert className="mt-0.5 size-4 shrink-0" aria-hidden />
          {t('duplicateWarning')}
        </p>
      ) : null}

      <div className="grid gap-4 lg:grid-cols-2">
        <div className="flex flex-col gap-4">
          <Card>
            <dl className="grid gap-4 text-sm sm:grid-cols-2">
              <Field label={t('contractRenter')}>
                {data.renter && canSeeRenter ? (
                  <Link to={`/renters/${data.renter.id}`} className="text-teal-800 hover:underline">
                    {data.renter.name}
                  </Link>
                ) : (
                  (data.renter?.name ?? '—')
                )}
              </Field>
              <Field label={t('claimedAmount')}>{formatMoney(data.amount, locale)}</Field>
              <Field label={t('paidOn')}>{formatDate(data.paid_on, locale)}</Field>
              <Field label={t('paymentMethod')}>{t(methodLabels[data.method])}</Field>
              {data.reference ? (
                <Field label={t('paymentReference')}>
                  <span dir="auto">{data.reference}</span>
                </Field>
              ) : null}
              {data.payment ? (
                <Field label={t('payment')}>
                  <Link to={`/payments/${data.payment.id}`} className="text-teal-800 hover:underline">
                    {formatMoney(data.payment.amount, locale)} · {formatDate(data.payment.received_on, locale)}
                  </Link>
                </Field>
              ) : null}
              {data.payment?.receipt ? (
                <Field label={t('receipt')}>
                  <Link to={`/receipts/${data.payment.receipt.id}`} className="text-teal-800 hover:underline" dir="ltr">
                    {data.payment.receipt.number}
                  </Link>
                </Field>
              ) : null}
            </dl>
            {data.note ? (
              <div className="mt-4 text-sm">
                <p className="text-slate-500">{t('renterNote')}</p>
                <p className="whitespace-pre-line" dir="auto">
                  {data.note}
                </p>
              </div>
            ) : null}
          </Card>

          <Card className="flex flex-col gap-2">
            <h2 className="text-lg font-bold">{t('chargesNamed')}</h2>
            {data.charges.length === 0 ? (
              <p className="text-sm text-slate-600">{t('noChargesNamed')}</p>
            ) : (
              <ul className="divide-y divide-slate-100 text-sm">
                {data.charges.map((charge) => (
                  <li key={charge.id} className="flex flex-wrap justify-between gap-2 py-2">
                    <span>
                      {charge.description ?? t(chargeTypeLabels[charge.type] ?? 'chargeOther')} ·{' '}
                      {formatDate(charge.due_date, locale)}
                    </span>
                    <span className="text-slate-600">
                      {t('remaining')}: {formatMoney(charge.remaining, locale)}
                    </span>
                  </li>
                ))}
              </ul>
            )}
          </Card>

          {canDecide ? <Decision submission={data} /> : null}
        </div>

        <div className="flex flex-col gap-4">
          <Card className="flex flex-col gap-4">
            <h2 className="text-lg font-bold">{t('proof')}</h2>
            {data.documents.length === 0 ? <p className="text-sm text-slate-600">{t('noProof')}</p> : null}
            {data.documents.length > 0 && !canSeeFiles ? (
              <p className="text-sm text-slate-600">{t('filesNotForRole')}</p>
            ) : null}
            {canSeeFiles
              ? data.documents.map((document, index) => (
                  <ProofViewer key={document.id} documentId={document.id} index={index} />
                ))
              : null}
          </Card>

          <Card className="flex flex-col gap-2">
            <h2 className="text-lg font-bold">{t('history')}</h2>
            <ol className="flex flex-col gap-3 text-sm">
              {data.events.map((event, index) => (
                <li key={index} className="border-s-2 border-slate-200 ps-3">
                  <p className="font-medium">
                    {t(eventLabels[event.action] ?? 'eventOther')}
                    {event.actor.name ? <span className="font-normal text-slate-600"> · {event.actor.name}</span> : null}
                  </p>
                  <p className="text-xs text-slate-500" dir="ltr">
                    {new Date(event.at).toLocaleString(locale === 'ar' ? 'ar-EG' : 'en-GB')}
                  </p>
                  {event.reason_code && event.reason_code in rejectReasonLabels ? (
                    <p>{t(rejectReasonLabels[event.reason_code as RejectReason])}</p>
                  ) : null}
                  {event.note ? (
                    <p className="whitespace-pre-line" dir="auto">
                      {event.note}
                    </p>
                  ) : null}
                </li>
              ))}
            </ol>
          </Card>
        </div>
      </div>
    </section>
  );
}

type Mode = 'auto' | 'manual';

/** Approve (with the amount, date and split staff confirm), reject with a reason, or ask the renter to clarify. */
function Decision({ submission }: { submission: SubmissionDetail }) {
  const { t, locale } = useI18n();
  const client = useQueryClient();
  const currency = submission.amount.currency;
  const renterId = submission.renter?.id ?? '';
  const charges = useQuery({
    queryKey: ['charges', renterId, 'open'],
    queryFn: () => apiPage<ChargeItem>(`charges?renter_id=${renterId}&status=open&per_page=100`),
    enabled: renterId !== '',
  });
  const named = useMemo(() => new Set(submission.charges.map((charge) => charge.id)), [submission.charges]);
  const [amount, setAmount] = useState(toMajorText(submission.amount.amount));
  const [receivedOn, setReceivedOn] = useState(submission.paid_on);
  const [mode, setMode] = useState<Mode>('auto');
  const [split, setSplit] = useState<Record<string, string>>({});
  const [key, setKey] = useState(newKey);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [problem, setProblem] = useState<string | null>(null);

  const open = useMemo(() => charges.data?.data ?? [], [charges.data]);
  const minor = toMinor(amount);
  const lines = open
    .map((charge) => ({ charge, minor: split[charge.id]?.trim() ? toMinor(split[charge.id]) : 0 }))
    .filter((line) => line.minor !== 0);
  const splitTotal = lines.reduce((sum, line) => sum + (line.minor ?? 0), 0);
  const tooMuch = mode === 'manual' && minor !== null && splitTotal > minor;

  const edit = <T,>(setter: (value: T) => void) => (value: T) => {
    setKey(newKey());
    setter(value);
  };
  const chooseMode = (value: Mode) => {
    edit(setMode)(value);
    if (value !== 'manual' || Object.keys(split).length > 0 || minor === null) return;
    // Start from the charges the renter named, oldest first, as far as the amount goes.
    let left = minor;
    const start: Record<string, string> = {};
    for (const charge of open) {
      if (!named.has(charge.id) || left <= 0) continue;
      const part = Math.min(left, charge.remaining.amount);
      start[charge.id] = toMajorText(part);
      left -= part;
    }
    setSplit(start);
  };
  const settled = (updated: SubmissionDetail) => {
    client.setQueryData(['submission', updated.id], updated);
    void client.invalidateQueries({ queryKey: ['submissions'] });
  };
  const failed = (error: unknown) => {
    if (error instanceof ApiError && error.code === 'submission_not_pending') {
      void client.invalidateQueries({ queryKey: ['submission', submission.id] });
    }
    setProblem(messageOf(error, t('somethingWrong')));
  };
  const approve = useMutation({
    mutationFn: () =>
      apiOnce<SubmissionDetail>(
        'POST',
        `submissions/${submission.id}/approve`,
        {
          amount: { amount: minor ?? -1, currency },
          received_on: receivedOn || null,
          ...(mode === 'manual'
            ? { allocations: lines.map((line) => ({ charge_id: line.charge.id, amount: { amount: line.minor ?? -1, currency } })) }
            : {}),
        },
        key,
      ),
    onSuccess: (updated) => {
      settled(updated);
      void client.invalidateQueries({ queryKey: ['charges'] });
      void client.invalidateQueries({ queryKey: ['credit', renterId] });
      void client.invalidateQueries({ queryKey: ['receipts'] });
    },
    onError: (error) => {
      const fields = fieldErrors(error, t);
      if (fields) {
        const raw = error instanceof ApiError ? (error.details.fields as Record<string, string>) : {};
        if (raw.received_on === 'too_large') fields.received_on = t('receivedOnFuture');
        setErrors(fields);
        return;
      }
      failed(error);
    },
    meta: { silent: true },
  });

  const submit = (event: FormEvent) => {
    event.preventDefault();
    setErrors({});
    setProblem(null);
    if (tooMuch) {
      setProblem(t('splitTooMuch'));
      return;
    }
    approve.mutate();
  };
  const describe = (field: string) => (errors[field] ? `approve-${field}-error` : undefined);
  const money = (value: number) => formatMoney({ amount: value, currency }, locale);

  return (
    <Card className="flex flex-col gap-4">
      <h2 className="text-lg font-bold">{t('decision')}</h2>
      <form id="approve-form" onSubmit={submit} className="flex flex-col gap-4" noValidate aria-label={t('approvePayment')}>
        <p className="text-sm text-slate-600">{t('approveHint')}</p>
        <div className="grid gap-4 sm:grid-cols-2">
          <div>
            <Label htmlFor="approve-amount">{t('confirmedAmount')}</Label>
            <Input
              id="approve-amount"
              inputMode="decimal"
              dir="ltr"
              value={amount}
              aria-invalid={errors.amount ? true : undefined}
              aria-describedby={describe('amount')}
              onChange={(event) => edit(setAmount)(event.target.value)}
            />
            <FieldError id="approve-amount-error" message={errors.amount} />
          </div>
          <div>
            <Label htmlFor="approve-received_on">{t('receivedOn')}</Label>
            <Input
              id="approve-received_on"
              type="date"
              value={receivedOn}
              max={today()}
              aria-invalid={errors.received_on ? true : undefined}
              aria-describedby={describe('received_on')}
              onChange={(event) => edit(setReceivedOn)(event.target.value)}
            />
            <FieldError id="approve-received_on-error" message={errors.received_on} />
          </div>
        </div>
        <fieldset className="flex flex-col gap-2">
          <legend className="mb-2 font-medium">{t('allocationMode')}</legend>
          {(['auto', 'manual'] as const).map((value) => (
            <label key={value} className="flex items-center gap-2 text-sm">
              <input
                type="radio"
                name="approve-mode"
                value={value}
                checked={mode === value}
                onChange={() => chooseMode(value)}
                className="size-4 accent-teal-700"
              />
              {t(value === 'auto' ? 'allocationAuto' : 'allocationManual')}
            </label>
          ))}
        </fieldset>
        {mode === 'manual' && open.length === 0 && charges.isSuccess ? (
          <p className="text-sm text-slate-600">{t('noOpenCharges')}</p>
        ) : null}
        {mode === 'manual' && open.length > 0 ? (
          <div className="overflow-x-auto">
            <table className="w-full text-sm">
              <thead className="text-slate-500">
                <tr>
                  <th className="py-1 text-start font-medium">{t('chargeType')}</th>
                  <th className="py-1 text-start font-medium">{t('dueDate')}</th>
                  <th className="py-1 text-end font-medium">{t('remaining')}</th>
                  <th className="py-1 text-end font-medium">{t('amountToApply')}</th>
                </tr>
              </thead>
              <tbody>
                {open.map((charge, index) => (
                  <tr key={charge.id} className="border-t border-slate-100">
                    <td className="py-2">
                      {charge.description ?? t(chargeTypeLabels[charge.type] ?? 'chargeOther')}
                      {named.has(charge.id) ? <span className="ms-1 text-xs text-teal-800">({t('namedByRenter')})</span> : null}
                    </td>
                    <td className="py-2">{formatDate(charge.due_date, locale)}</td>
                    <td className="py-2 text-end">{formatMoney(charge.remaining, locale)}</td>
                    <td className="py-2">
                      <div className="flex justify-end">
                        <Input
                          aria-label={`${t('amountToApply')} ${formatDate(charge.due_date, locale)}`}
                          inputMode="decimal"
                          dir="ltr"
                          className="w-32"
                          value={split[charge.id] ?? ''}
                          aria-invalid={errors[`allocations.${index}.amount`] ? true : undefined}
                          onChange={(event) => edit(setSplit)({ ...split, [charge.id]: event.target.value })}
                        />
                      </div>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        ) : null}
        {mode === 'manual' && minor !== null ? (
          <dl className="grid gap-1 text-sm sm:grid-cols-2">
            <div>
              <dt className="text-slate-500">{t('splitTotal')}</dt>
              <dd className={tooMuch ? 'font-medium text-red-700' : 'font-medium'}>{money(splitTotal)}</dd>
            </div>
            <div>
              <dt className="text-slate-500">{t('leftAsCredit')}</dt>
              <dd className="font-medium">{money(Math.max(minor - splitTotal, 0))}</dd>
            </div>
          </dl>
        ) : null}
        {problem ? (
          <p role="alert" className="text-sm text-red-700">
            {problem}
          </p>
        ) : null}
      </form>
      {/* Outside the approve form: a dialog's submit would otherwise reach it through the React tree. */}
      <div className="flex flex-wrap gap-2">
        <Button type="submit" form="approve-form" disabled={approve.isPending}>
          <Check className="size-4" aria-hidden />
          {t('approvePayment')}
        </Button>
        <RejectDialog submission={submission} onDone={settled} onFailed={failed} />
        <ClarifyDialog submission={submission} onDone={settled} onFailed={failed} />
      </div>
    </Card>
  );
}

type ActionProps = {
  submission: SubmissionDetail;
  onDone: (updated: SubmissionDetail) => void;
  onFailed: (error: unknown) => void;
};

function RejectDialog({ submission, onDone, onFailed }: ActionProps) {
  const { t } = useI18n();
  const [open, setOpen] = useState(false);
  const [reason, setReason] = useState<RejectReason | ''>('');
  const [note, setNote] = useState('');
  const [key, setKey] = useState(newKey);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const reject = useMutation({
    mutationFn: () =>
      apiOnce<SubmissionDetail>(
        'POST',
        `submissions/${submission.id}/reject`,
        { reason_code: reason || null, ...(note.trim() ? { note: note.trim() } : {}) },
        key,
      ),
    onSuccess: (updated) => {
      setOpen(false);
      onDone(updated);
    },
    onError: (error) => {
      const fields = fieldErrors(error, t);
      if (fields) {
        setErrors(fields);
        return;
      }
      setOpen(false);
      onFailed(error);
    },
    meta: { silent: true },
  });
  return (
    <FormDialog
      trigger={
        <Button type="button" variant="outline" className="text-red-800">
          <X className="size-4" aria-hidden />
          {t('rejectPayment')}
        </Button>
      }
      title={t('rejectPayment')}
      description={t('rejectHint')}
      submit={t('rejectPayment')}
      cancel={t('cancel')}
      open={open}
      onOpenChange={(next) => {
        setOpen(next);
        setErrors({});
      }}
      onSubmit={() => {
        setErrors({});
        if (reason === '') {
          setErrors({ reason_code: t('fieldRequired') });
          return;
        }
        if (reason === 'other' && note.trim() === '') {
          setErrors({ note: t('fieldRequired') });
          return;
        }
        reject.mutate();
      }}
      pending={reject.isPending}
    >
      <div>
        <Label htmlFor="reject-reason">{t('rejectReason')}</Label>
        <Select
          id="reject-reason"
          value={reason}
          aria-invalid={errors.reason_code ? true : undefined}
          aria-describedby={errors.reason_code ? 'reject-reason-error' : undefined}
          onChange={(event) => {
            setKey(newKey());
            setReason(event.target.value as RejectReason);
          }}
        >
          <option value="">{t('chooseReason')}</option>
          {REJECT_REASONS.map((value) => (
            <option key={value} value={value}>
              {t(rejectReasonLabels[value])}
            </option>
          ))}
        </Select>
        <FieldError id="reject-reason-error" message={errors.reason_code} />
      </div>
      <NoteField id="reject-note" label={reason === 'other' ? t('noteRequired') : t('noteOptional')} value={note} error={errors.note} onChange={(value) => {
        setKey(newKey());
        setNote(value);
      }} />
    </FormDialog>
  );
}

function ClarifyDialog({ submission, onDone, onFailed }: ActionProps) {
  const { t } = useI18n();
  const [open, setOpen] = useState(false);
  const [note, setNote] = useState('');
  const [key, setKey] = useState(newKey);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const clarify = useMutation({
    mutationFn: () => apiOnce<SubmissionDetail>('POST', `submissions/${submission.id}/clarify`, { note: note.trim() }, key),
    onSuccess: (updated) => {
      setOpen(false);
      onDone(updated);
    },
    onError: (error) => {
      const fields = fieldErrors(error, t);
      if (fields) {
        setErrors(fields);
        return;
      }
      setOpen(false);
      onFailed(error);
    },
    meta: { silent: true },
  });
  return (
    <FormDialog
      trigger={
        <Button type="button" variant="outline">
          <MessageCircleQuestion className="size-4" aria-hidden />
          {t('askClarification')}
        </Button>
      }
      title={t('askClarification')}
      description={t('clarifyHint')}
      submit={t('sendQuestion')}
      cancel={t('cancel')}
      open={open}
      onOpenChange={(next) => {
        setOpen(next);
        setErrors({});
      }}
      onSubmit={() => {
        setErrors({});
        if (note.trim() === '') {
          setErrors({ note: t('fieldRequired') });
          return;
        }
        clarify.mutate();
      }}
      pending={clarify.isPending}
    >
      <NoteField id="clarify-note" label={t('questionForRenter')} value={note} error={errors.note} onChange={(value) => {
        setKey(newKey());
        setNote(value);
      }} />
    </FormDialog>
  );
}

function NoteField(props: { id: string; label: string; value: string; error?: string; onChange: (value: string) => void }) {
  return (
    <div>
      <Label htmlFor={props.id}>{props.label}</Label>
      <textarea
        id={props.id}
        dir="auto"
        rows={3}
        maxLength={1000}
        value={props.value}
        aria-invalid={props.error ? true : undefined}
        aria-describedby={props.error ? `${props.id}-error` : undefined}
        onChange={(event) => props.onChange(event.target.value)}
        className="w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus-visible:outline-2 focus-visible:outline-teal-700"
      />
      <FieldError id={`${props.id}-error`} message={props.error} />
    </div>
  );
}
