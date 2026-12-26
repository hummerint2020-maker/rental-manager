import { useMemo, useRef, useState, type ChangeEvent, type FormEvent } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useNavigate, useParams } from 'react-router-dom';
import { Camera, FileUp, Send, Trash2 } from 'lucide-react';
import { api, apiOnce, ApiError, apiPage, apiUpload, newKey } from '../../api';
import { Button } from '../../components/ui/button';
import { Card } from '../../components/ui/card';
import { BackLink } from '../../components/ui/page';
import { Input, Textarea } from '../../components/ui/input';
import { Label } from '../../components/ui/label';
import { chargeTypeLabels, formatDate, formatMoney, toMajorText, toMinor } from '../../contracts';
import { useI18n } from '../../i18n';
import { messageOf } from '../../lib/errors';
import { FieldError, fieldErrors } from '../../lib/fields';
import { useMe } from '../../me';
import { methodLabels, PAYMENT_METHODS, today, type ChargeItem, type PaymentMethod } from '../../payments';
import type { SubmissionDetail } from '../../submissions';
import { NotFound } from '../Screens';

const MAX_PROOFS = 5;
const FIELDS = ['amount', 'paid_on', 'method', 'reference', 'note', 'charge_ids', 'document_ids'];

/** Edit a report staff asked about (PLAN T6.4): only while a clarification is open. */
export function RenterEditSubmissionPage() {
  const { id = '' } = useParams();
  const { t } = useI18n();
  const submission = useQuery({
    queryKey: ['submission', id],
    queryFn: () => api<SubmissionDetail>('GET', `submissions/${id}`),
    retry: false,
    meta: { silent: true },
  });
  if (submission.error instanceof ApiError && submission.error.status === 404) return <NotFound />;
  if (!submission.data) return <p className="text-sm text-slate-600">{t('loading')}</p>;
  if (submission.data.status !== 'clarification_requested') return <NotFound />;
  return <RenterSubmitPage existing={submission.data} />;
}

/** "I paid" (PLAN T6.4): the charges it covers, how and when, and the proof, sent for staff to approve. */
export function RenterSubmitPage({ existing }: { existing?: SubmissionDetail }) {
  const { t, locale } = useI18n();
  const navigate = useNavigate();
  const client = useQueryClient();
  const currency = useMe().data?.current?.currency ?? 'EGP';
  const charges = useQuery({
    queryKey: ['charges', 'own', 'open'],
    queryFn: () => apiPage<ChargeItem>('charges?status=open&per_page=100'),
  });
  const [picked, setPicked] = useState<string[]>(() => existing?.charges.map((charge) => charge.id) ?? []);
  const [amount, setAmount] = useState(existing ? toMajorText(existing.amount.amount) : '');
  const [amountTouched, setAmountTouched] = useState(existing !== undefined);
  const [paidOn, setPaidOn] = useState(existing?.paid_on ?? today());
  const [method, setMethod] = useState<PaymentMethod>(existing?.method ?? 'instapay');
  const [reference, setReference] = useState(existing?.reference ?? '');
  const [note, setNote] = useState(existing?.note ?? '');
  const [proofs, setProofs] = useState<{ id: string; name: string }[]>([]);
  const [uploading, setUploading] = useState(false);
  const [key, setKey] = useState(newKey);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [problem, setProblem] = useState<string | null>(null);
  const files = useRef<HTMLInputElement>(null);
  const camera = useRef<HTMLInputElement>(null);

  const open = useMemo(
    () => [...(charges.data?.data ?? [])].sort((a, b) => a.due_date.localeCompare(b.due_date)),
    [charges.data],
  );
  const kept = existing?.documents.length ?? 0;
  const pickedTotal = open.filter((charge) => picked.includes(charge.id)).reduce((sum, charge) => sum + charge.remaining.amount, 0);
  const shownAmount = amountTouched ? amount : pickedTotal > 0 ? toMajorText(pickedTotal) : amount;

  const changed = () => setKey(newKey());
  const toggle = (id: string) => {
    changed();
    setPicked((current) => (current.includes(id) ? current.filter((value) => value !== id) : [...current, id]));
  };
  const upload = async (event: ChangeEvent<HTMLInputElement>) => {
    const chosen = Array.from(event.target.files ?? []);
    event.target.value = '';
    if (chosen.length === 0) return;
    setProblem(null);
    if (kept + proofs.length + chosen.length > MAX_PROOFS) {
      setErrors((current) => ({ ...current, document_ids: t('tooManyProofs') }));
      return;
    }
    setUploading(true);
    try {
      for (const file of chosen) {
        const document = await apiUpload<{ id: string; name: string }>('documents/payment-proofs', file);
        changed();
        setProofs((current) => [...current, { id: document.id, name: file.name }]);
      }
      setErrors(({ document_ids: _dropped, ...rest }) => rest);
    } catch (error) {
      const fields = fieldErrors(error, t);
      setProblem(fields?.file ?? messageOf(error, t('uploadFailed')));
    } finally {
      setUploading(false);
    }
  };

  const save = useMutation({
    mutationFn: () => {
      const body = {
        amount: { amount: toMinor(shownAmount) ?? -1, currency },
        paid_on: paidOn || null,
        method,
        reference: reference.trim() === '' ? null : reference.trim(),
        note: note.trim() === '' ? null : note.trim(),
        charge_ids: picked,
        document_ids: proofs.map((proof) => proof.id),
      };
      return existing
        ? apiOnce<SubmissionDetail>('PUT', `submissions/${existing.id}`, body, key)
        : apiOnce<SubmissionDetail>('POST', 'submissions', body, key);
    },
    onSuccess: (submission) => {
      client.setQueryData(['submission', submission.id], submission);
      void client.invalidateQueries({ queryKey: ['submissions'] });
      void client.invalidateQueries({ queryKey: ['statement'] });
      navigate(`/payments/${submission.id}`);
    },
    onError: (error) => {
      const fields = fieldErrors(error, t);
      if (fields) {
        const raw = error instanceof ApiError ? (error.details.fields as Record<string, string>) : {};
        if (fields.amount && amount.trim() === '') fields.amount = t('fieldRequired');
        if (raw.paid_on === 'too_large') fields.paid_on = t('paidOnFuture');
        if (raw.document_ids === 'required') fields.document_ids = t('proofRequired');
        const other = Object.keys(fields).find((field) => !FIELDS.includes(field));
        if (other) setProblem(fields[other]);
        setErrors(fields);
        return;
      }
      setProblem(messageOf(error, t('somethingWrong')));
    },
    meta: { silent: true },
  });

  const submit = (event: FormEvent) => {
    event.preventDefault();
    setErrors({});
    setProblem(null);
    if (method !== 'cash' && kept + proofs.length === 0) {
      setErrors({ document_ids: t('proofRequired') });
      return;
    }
    save.mutate();
  };
  const describe = (field: string) => (errors[field] ? `submit-${field}-error` : undefined);

  return (
    <section className="mx-auto flex w-full max-w-md flex-col gap-4">
      <BackLink to={existing ? `/payments/${existing.id}` : '/'} label={t('back')} />
      <h1 className="text-xl font-bold sm:text-2xl">{existing ? t('editReport') : t('iPaid')}</h1>
      <form onSubmit={submit} className="flex flex-col gap-4" noValidate>
        <Card className="flex flex-col gap-3">
          <fieldset aria-describedby={describe('charge_ids')}>
            <legend className="mb-2 font-bold">{t('whatDidYouPay')}</legend>
            {open.length === 0 && charges.isSuccess ? <p className="text-sm text-slate-600">{t('noOpenCharges')}</p> : null}
            <ul className="flex flex-col gap-2">
              {open.map((charge) => (
                <li key={charge.id}>
                  <label className="flex min-h-11 items-center gap-3 rounded-md border border-slate-200 px-3 py-2 text-sm has-[:checked]:border-brand-700 has-[:checked]:bg-brand-50">
                    <input
                      type="checkbox"
                      checked={picked.includes(charge.id)}
                      onChange={() => toggle(charge.id)}
                      className="size-5 accent-brand-700"
                    />
                    <span className="flex grow flex-col">
                      <span className="font-medium">
                        {charge.description ?? t(chargeTypeLabels[charge.type] ?? 'chargeOther')}
                      </span>
                      <span className="text-xs text-slate-500">{formatDate(charge.due_date, locale)}</span>
                    </span>
                    <span className="font-medium">{formatMoney(charge.remaining, locale)}</span>
                  </label>
                </li>
              ))}
            </ul>
            <FieldError id="submit-charge_ids-error" message={errors.charge_ids} />
          </fieldset>
        </Card>

        <Card className="flex flex-col gap-4">
          <div>
            <Label htmlFor="submit-amount">{t('amountPaid')}</Label>
            <Input
              id="submit-amount"
              inputMode="decimal"
              dir="ltr"
              value={shownAmount}
              aria-invalid={errors.amount ? true : undefined}
              aria-describedby={describe('amount')}
              onChange={(event) => {
                changed();
                setAmountTouched(true);
                setAmount(event.target.value);
              }}
            />
            <FieldError id="submit-amount-error" message={errors.amount} />
          </div>
          <div>
            <Label htmlFor="submit-paid_on">{t('paidOn')}</Label>
            <Input
              id="submit-paid_on"
              type="date"
              value={paidOn}
              max={today()}
              aria-invalid={errors.paid_on ? true : undefined}
              aria-describedby={describe('paid_on')}
              onChange={(event) => {
                changed();
                setPaidOn(event.target.value);
              }}
            />
            <FieldError id="submit-paid_on-error" message={errors.paid_on} />
          </div>
          <fieldset>
            <legend className="mb-2 text-sm font-medium">{t('paymentMethod')}</legend>
            <div className="flex flex-wrap gap-2">
              {PAYMENT_METHODS.map((value) => (
                <label
                  key={value}
                  className="flex min-h-10 cursor-pointer items-center rounded-full border border-slate-300 px-4 text-sm has-[:checked]:border-brand-700 has-[:checked]:bg-brand-700 has-[:checked]:text-white has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-brand-700"
                >
                  <input
                    type="radio"
                    name="submit-method"
                    value={value}
                    checked={method === value}
                    onChange={() => {
                      changed();
                      setMethod(value);
                    }}
                    className="sr-only"
                  />
                  {t(methodLabels[value])}
                </label>
              ))}
            </div>
            <FieldError id="submit-method-error" message={errors.method} />
          </fieldset>
          <div>
            <Label htmlFor="submit-reference">{t('paymentReference')}</Label>
            <Input
              id="submit-reference"
              dir="auto"
              maxLength={190}
              value={reference}
              aria-invalid={errors.reference ? true : undefined}
              aria-describedby={describe('reference')}
              onChange={(event) => {
                changed();
                setReference(event.target.value);
              }}
            />
            <FieldError id="submit-reference-error" message={errors.reference} />
          </div>
          <div>
            <Label htmlFor="submit-note">{t('noteOptional')}</Label>
            <Textarea
              id="submit-note"
              dir="auto"
              rows={2}
              maxLength={1000}
              value={note}
              onChange={(event) => {
                changed();
                setNote(event.target.value);
              }}
              className="w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus-visible:outline-2 focus-visible:outline-brand-700"
            />
            <FieldError id="submit-note-error" message={errors.note} />
          </div>
        </Card>

        <Card className="flex flex-col gap-3">
          <h2 className="text-base font-bold">{t('proof')}</h2>
          <p className="text-sm text-slate-600">{method === 'cash' ? t('proofOptionalCash') : t('proofHint')}</p>
          {kept > 0 ? <p className="text-sm">{t('proofsKept').replace('{count}', String(kept))}</p> : null}
          {proofs.length > 0 ? (
            <ul className="flex flex-col gap-1 text-sm">
              {proofs.map((proof) => (
                <li key={proof.id} className="flex items-center justify-between gap-2 rounded-md bg-slate-50 px-3 py-2">
                  <span className="truncate" dir="auto">
                    {proof.name}
                  </span>
                  <Button
                    type="button"
                    variant="ghost"
                    aria-label={`${t('removeFile')} ${proof.name}`}
                    onClick={() => {
                      changed();
                      setProofs((current) => current.filter((item) => item.id !== proof.id));
                    }}
                  >
                    <Trash2 className="size-4" aria-hidden />
                  </Button>
                </li>
              ))}
            </ul>
          ) : null}
          <div className="grid grid-cols-2 gap-2">
            <Button type="button" variant="outline" disabled={uploading} onClick={() => camera.current?.click()}>
              <Camera className="size-4" aria-hidden />
              {t('takePhoto')}
            </Button>
            <Button type="button" variant="outline" disabled={uploading} onClick={() => files.current?.click()}>
              <FileUp className="size-4" aria-hidden />
              {t('chooseFile')}
            </Button>
          </div>
          <input
            ref={camera}
            type="file"
            accept="image/*"
            capture="environment"
            className="sr-only"
            tabIndex={-1}
            aria-label={t('takePhoto')}
            onChange={(event) => void upload(event)}
          />
          <input
            ref={files}
            type="file"
            accept="image/jpeg,image/png,image/webp,application/pdf"
            multiple
            className="sr-only"
            tabIndex={-1}
            aria-label={t('chooseFile')}
            onChange={(event) => void upload(event)}
          />
          {uploading ? <p className="text-sm text-slate-600">{t('uploading')}</p> : null}
          <FieldError id="submit-document_ids-error" message={errors.document_ids} />
        </Card>

        {problem ? (
          <p role="alert" className="text-sm text-red-700">
            {problem}
          </p>
        ) : null}
        <Button type="submit" className="min-h-11" disabled={save.isPending || uploading}>
          <Send className="size-4" aria-hidden />
          {existing ? t('sendAgain') : t('sendForApproval')}
        </Button>
      </form>
    </section>
  );
}
