import { useMemo, useState, type FormEvent } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useNavigate, useParams, useSearchParams } from 'react-router-dom';
import { Wallet } from 'lucide-react';
import { api, apiOnce, ApiError, apiPage, newKey } from '../api';
import { Button } from '../components/ui/button';
import { Card } from '../components/ui/card';
import { Badge, PageHeader } from '../components/ui/page';
import { Input } from '../components/ui/input';
import { Label } from '../components/ui/label';
import { Select } from '../components/ui/select';
import { chargeTypeLabels, formatDate, formatMoney, toMajorText, toMinor, type Money } from '../contracts';
import { useI18n } from '../i18n';
import { messageOf } from '../lib/errors';
import { FieldError, fieldErrors } from '../lib/fields';
import { cn } from '../lib/utils';
import { useMe } from '../me';
import { methodLabels, PAYMENT_METHODS, today, type ChargeItem, type Payment, type PaymentMethod } from '../payments';
import type { Renter } from '../renters';
import { NotFound } from './Screens';

type Mode = 'auto' | 'manual';

/** How the server will spread the amount: whole charges by due date until it runs out (DOMAIN §9). */
function cover(open: ChargeItem[], amount: number): Map<string, number> {
  let left = amount;
  const covered = new Map<string, number>();
  for (const charge of open) {
    const part = Math.min(left, charge.remaining.amount);
    if (part <= 0) break;
    covered.set(charge.id, part);
    left -= part;
  }
  return covered;
}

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
      void client.invalidateQueries({ queryKey: ['report'] });
      void client.invalidateQueries({ queryKey: ['credit', id] });
      void client.invalidateQueries({ queryKey: ['contract'] });
      navigate(`/payments/${payment.id}`);
    },
    onError: (error) => {
      const fields = fieldErrors(error, t);
      if (fields) {
        const raw = error instanceof ApiError ? (error.details.fields as Record<string, string>) : {};
        if (fields.amount && amount.trim() === '') fields.amount = t('fieldRequired');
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
  // What people pay most: the oldest charge, everything whose day has come, or the lot.
  const due = open.filter((charge) => charge.due_date <= today()).reduce((sum, charge) => sum + charge.remaining.amount, 0);
  const all = open.reduce((sum, charge) => sum + charge.remaining.amount, 0);
  const suggestions = ([
    { label: 'payAllDue', amount: due },
    { label: 'payOldest', amount: open[0]?.remaining.amount ?? 0 },
    { label: 'payEverything', amount: all },
  ] as const).filter((item, index, items) => item.amount > 0 && items.findIndex((other) => other.amount === item.amount) === index);
  const covered = mode === 'auto' ? cover(open, minor ?? 0) : null;
  const describe = (field: string) => (errors[field] ? `payment-${field}-error` : undefined);
  const money = (value: number) => formatMoney({ amount: value, currency }, locale);

  return (
    <section className="flex flex-col gap-4">
      <PageHeader title={t('recordPayment')} back={{ to: `/renters/${id}`, label: t('backToRenter') }} hint={<bdi>{renter.data.full_name}</bdi>} />

      <form onSubmit={submit} className="flex flex-col gap-4" noValidate>
        <Card className="flex flex-col gap-4">
          {replaces ? (
            <p role="status" className="rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900">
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
              {suggestions.length > 0 ? (
                <div className="mt-2 flex flex-wrap gap-2" role="group" aria-label={t('suggestedAmounts')}>
                  {suggestions.map((item) => (
                    <button
                      key={item.label}
                      type="button"
                      aria-pressed={minor === item.amount}
                      onClick={() => edit(setAmount)(toMajorText(item.amount))}
                      className={cn(
                        'min-h-11 rounded-full border px-4 text-sm',
                        minor === item.amount ? 'border-brand-700 bg-brand-50 font-bold text-brand-900' : 'border-slate-300 bg-white text-slate-700',
                      )}
                    >
                      {t(item.label)}: {money(item.amount)}
                    </button>
                  ))}
                </div>
              ) : null}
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
                  className="size-5 shrink-0 accent-brand-700"
                />
                {t(value === 'auto' ? 'allocationAuto' : 'allocationManual')}
              </label>
            ))}
          </fieldset>
          {open.length === 0 && charges.isSuccess ? <p className="text-sm text-slate-600">{t('noOpenCharges')}</p> : null}
          {open.length > 0 ? (
            <div className="overflow-x-auto">
              <table className="rm-table">
                <thead>
                  <tr>
                    <th>{t('chargeType')}</th>
                    <th>{t('dueDate')}</th>
                    <th data-end>{t('remaining')}</th>
                    <th data-end>{t(mode === 'manual' ? 'amountToApply' : 'afterPayment')}</th>
                  </tr>
                </thead>
                <tbody>
                  {open.map((charge, index) => (
                    <tr key={charge.id}>
                      <td data-slot="title">{charge.description ?? t(chargeTypeLabels[charge.type] ?? 'chargeOther')}</td>
                      <td>{formatDate(charge.due_date, locale)}</td>
                      <td data-end data-slot="value">{formatMoney(charge.remaining, locale)}</td>
                      {mode === 'manual' ? (
                        <td data-slot="wide">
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
                      ) : (
                        <td data-end data-slot="sub">
                          {(covered?.get(charge.id) ?? 0) >= charge.remaining.amount ? (
                            <Badge tone="good">{t('willBePaid')}</Badge>
                          ) : (covered?.get(charge.id) ?? 0) > 0 ? (
                            <Badge tone="warn">{t('willBePartly').replace('{amount}', money(covered?.get(charge.id) ?? 0))}</Badge>
                          ) : null}
                        </td>
                      )}
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          ) : null}
          {covered && open.length > 0 && (minor ?? 0) > all ? (
            <p className="text-sm text-slate-700">
              {t('leftAsCredit')}: <span className="font-bold">{money((minor ?? 0) - all)}</span>
            </p>
          ) : null}
          {mode === 'manual' && minor !== null ? (
            <dl className="grid grid-cols-2 gap-x-4 gap-y-1 text-sm sm:grid-cols-2">
              <div>
                <dt className="text-xs text-slate-600">{t('splitTotal')}</dt>
                <dd className={tooMuch ? 'font-medium text-red-700' : 'font-medium'}>{money(splitTotal)}</dd>
              </div>
              <div>
                <dt className="text-xs text-slate-600">{t('leftAsCredit')}</dt>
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
