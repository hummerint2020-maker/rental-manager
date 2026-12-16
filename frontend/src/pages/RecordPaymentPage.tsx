import { useMemo, useState, type FormEvent } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Link, useNavigate, useParams, useSearchParams } from 'react-router-dom';
import { ArrowLeft, Wallet } from 'lucide-react';
import { api, apiOnce, ApiError, apiPage, newKey } from '../api';
import { Button } from '../components/ui/button';
import { Card } from '../components/ui/card';
import { Input } from '../components/ui/input';
import { Label } from '../components/ui/label';
import { Select } from '../components/ui/select';
import { chargeTypeLabels, formatDate, formatMoney, toMajorText, toMinor, type Money } from '../contracts';
import { useI18n } from '../i18n';
import { messageOf } from '../lib/errors';
import { FieldError, fieldErrors } from '../lib/fields';
import { useMe } from '../me';
import { methodLabels, PAYMENT_METHODS, today, type ChargeItem, type Payment, type PaymentMethod } from '../payments';
import type { Renter } from '../renters';
import { NotFound } from './Screens';

type Mode = 'auto' | 'manual';

/** Staff record money a renter paid (PLAN T5.2): oldest charges first, or a split they choose. */
export function RecordPaymentPage() {
  const { id = '' } = useParams();
  // Set when staff record again a payment whose receipt was voided (DOMAIN §11); the new receipt says what it replaces.
  const replaces = useSearchParams()[0].get('replaces');
  const { t, locale } = useI18n();
  const navigate = useNavigate();
  const client = useQueryClient();
  const currency = useMe().data?.current?.currency ?? 'EGP';
  const renter = useQuery({
    queryKey: ['renter', id],
    queryFn: () => api<Renter>('GET', `renters/${id}`),
    retry: false,
    meta: { silent: true },
  });
  const charges = useQuery({
    queryKey: ['charges', id, 'open'],
    queryFn: () => apiPage<ChargeItem>(`charges?renter_id=${id}&status=open&per_page=100`),
  });
  const credit = useQuery({
    queryKey: ['credit', id],
    queryFn: () => api<{ credit: Money }>('GET', `renters/${id}/credit`),
  });

  const [amount, setAmount] = useState('');
  const [receivedOn, setReceivedOn] = useState(today());
  const [method, setMethod] = useState<PaymentMethod>('instapay');
  const [reference, setReference] = useState('');
  const [mode, setMode] = useState<Mode>('auto');
  const [split, setSplit] = useState<Record<string, string>>({});
  // One key per submission: a repeated click or a retry after a lost answer posts the payment once.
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
  const save = useMutation({
    mutationFn: () =>
      apiOnce<Payment>(
        'POST',
        'payments',
        {
          renter_id: id,
          amount: { amount: minor ?? -1, currency },
          received_on: receivedOn || null,
          method,
          reference: reference.trim() === '' ? null : reference.trim(),
          ...(replaces ? { replaces_receipt_id: replaces } : {}),
          ...(mode === 'manual'
            ? { allocations: lines.map((line) => ({ charge_id: line.charge.id, amount: { amount: line.minor ?? -1, currency } })) }
            : {}),
        },
        key,
      ),
    onSuccess: (payment) => {
      client.setQueryData(['payment', payment.id], payment);
      void client.invalidateQueries({ queryKey: ['charges'] });
      void client.invalidateQueries({ queryKey: ['credit', id] });
      void client.invalidateQueries({ queryKey: ['contract'] });
      navigate(`/payments/${payment.id}`);
    },
    onError: (error) => {
      const fields = fieldErrors(error, t);
      if (fields) {
        const raw = error instanceof ApiError ? (error.details.fields as Record<string, string>) : {};
        if (raw.received_on === 'too_large') fields.received_on = t('receivedOnFuture');
        if (fields.replaces_receipt_id) setProblem(t('replacesNotAllowed'));
        setErrors(fields);
        return;
      }
      setProblem(messageOf(error, t('somethingWrong')));
    },
    meta: { silent: true },
  });

  if (renter.error instanceof ApiError && renter.error.status === 404) return <NotFound />;
  if (!renter.data) return <p className="text-sm text-slate-600">{t('loading')}</p>;

  const submit = (event: FormEvent) => {
    event.preventDefault();
    setErrors({});
    setProblem(null);
    if (tooMuch) {
      setProblem(t('splitTooMuch'));
      return;
    }
    save.mutate();
  };
  const describe = (field: string) => (errors[field] ? `payment-${field}-error` : undefined);
  const money = (value: number) => formatMoney({ amount: value, currency }, locale);

  return (
    <section className="flex flex-col gap-4">
      <Link to={`/renters/${id}`} className="flex items-center gap-1 text-sm text-teal-800 hover:underline">
        <ArrowLeft className="size-4 rtl:-scale-x-100" aria-hidden />
        {t('backToRenter')}
      </Link>
      <div>
        <h1 className="text-2xl font-bold">{t('recordPayment')}</h1>
        <p className="text-sm text-slate-600">{renter.data.full_name}</p>
      </div>

      <form onSubmit={submit} className="flex flex-col gap-4" noValidate>
        <Card className="flex flex-col gap-4">
          <p className="text-sm text-slate-600">{t('recordPaymentHint')}</p>
          {replaces ? (
            <p role="status" className="rounded-md bg-amber-50 p-3 text-sm text-amber-900">
              {t('recordAgainNote')}
            </p>
          ) : null}
          {credit.data && credit.data.credit.amount > 0 ? (
            <p className="text-sm">
              {t('renterCredit')}: <span className="font-medium">{formatMoney(credit.data.credit, locale)}</span>
            </p>
          ) : null}
          <div className="grid gap-4 sm:grid-cols-2">
            <div>
              <Label htmlFor="payment-amount">{t('amount')}</Label>
              <Input
                id="payment-amount"
                inputMode="decimal"
                dir="ltr"
                value={amount}
                aria-invalid={errors.amount ? true : undefined}
                aria-describedby={describe('amount')}
                onChange={(event) => edit(setAmount)(event.target.value)}
              />
              <FieldError id="payment-amount-error" message={errors.amount} />
            </div>
            <div>
              <Label htmlFor="payment-received_on">{t('receivedOn')}</Label>
              <Input
                id="payment-received_on"
                type="date"
                value={receivedOn}
                max={today()}
                aria-invalid={errors.received_on ? true : undefined}
                aria-describedby={describe('received_on')}
                onChange={(event) => edit(setReceivedOn)(event.target.value)}
              />
              <FieldError id="payment-received_on-error" message={errors.received_on} />
            </div>
            <div>
              <Label htmlFor="payment-method">{t('paymentMethod')}</Label>
              <Select
                id="payment-method"
                value={method}
                onChange={(event) => edit(setMethod)(event.target.value as PaymentMethod)}
              >
                {PAYMENT_METHODS.map((value) => (
                  <option key={value} value={value}>
                    {t(methodLabels[value])}
                  </option>
                ))}
              </Select>
              <FieldError id="payment-method-error" message={errors.method} />
            </div>
            <div>
              <Label htmlFor="payment-reference">{t('paymentReference')}</Label>
              <Input
                id="payment-reference"
                dir="auto"
                maxLength={190}
                value={reference}
                aria-invalid={errors.reference ? true : undefined}
                aria-describedby={describe('reference')}
                onChange={(event) => edit(setReference)(event.target.value)}
              />
              <FieldError id="payment-reference-error" message={errors.reference} />
            </div>
          </div>
        </Card>

        <Card className="flex flex-col gap-4">
          <fieldset className="flex flex-col gap-2">
            <legend className="mb-2 text-lg font-bold">{t('allocationMode')}</legend>
            {(['auto', 'manual'] as const).map((value) => (
              <label key={value} className="flex items-center gap-2 text-sm">
                <input
                  type="radio"
                  name="payment-mode"
                  value={value}
                  checked={mode === value}
                  onChange={() => edit(setMode)(value)}
                  className="size-4 accent-teal-700"
                />
                {t(value === 'auto' ? 'allocationAuto' : 'allocationManual')}
              </label>
            ))}
          </fieldset>
          {open.length === 0 && charges.isSuccess ? <p className="text-sm text-slate-600">{t('noOpenCharges')}</p> : null}
          {open.length > 0 ? (
            <div className="overflow-x-auto">
              <table className="w-full text-sm">
                <thead className="text-slate-500">
                  <tr>
                    <th className="py-1 text-start font-medium">{t('chargeType')}</th>
                    <th className="py-1 text-start font-medium">{t('dueDate')}</th>
                    <th className="py-1 text-end font-medium">{t('remaining')}</th>
                    {mode === 'manual' ? <th className="py-1 text-end font-medium">{t('amountToApply')}</th> : null}
                  </tr>
                </thead>
                <tbody>
                  {open.map((charge, index) => (
                    <tr key={charge.id} className="border-t border-slate-100">
                      <td className="py-2">{charge.description ?? t(chargeTypeLabels[charge.type] ?? 'chargeOther')}</td>
                      <td className="py-2">{formatDate(charge.due_date, locale)}</td>
                      <td className="py-2 text-end">{formatMoney(charge.remaining, locale)}</td>
                      {mode === 'manual' ? (
                        <td className="py-2">
                          <div className="flex items-center justify-end gap-2">
                            <Input
                              aria-label={`${t('amountToApply')} ${formatDate(charge.due_date, locale)}`}
                              inputMode="decimal"
                              dir="ltr"
                              className="w-32"
                              value={split[charge.id] ?? ''}
                              aria-invalid={errors[`allocations.${index}.amount`] ? true : undefined}
                              onChange={(event) =>
                                edit(setSplit)({ ...split, [charge.id]: event.target.value })
                              }
                            />
                            <Button
                              type="button"
                              variant="ghost"
                              onClick={() => edit(setSplit)({ ...split, [charge.id]: toMajorText(charge.remaining.amount) })}
                            >
                              {t('payInFull')}
                            </Button>
                          </div>
                        </td>
                      ) : null}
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
        </Card>

        {problem ? (
          <p role="alert" className="text-sm text-red-700">
            {problem}
          </p>
        ) : null}
        <div>
          <Button type="submit" disabled={save.isPending}>
            <Wallet className="size-4" aria-hidden />
            {t('savePayment')}
          </Button>
        </div>
      </form>
    </section>
  );
}
