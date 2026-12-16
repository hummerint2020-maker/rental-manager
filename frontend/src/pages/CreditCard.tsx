import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { BanknoteArrowDown, HandCoins } from 'lucide-react';
import { api, apiOnce, apiPage, newKey } from '../api';
import { Button } from '../components/ui/button';
import { Card } from '../components/ui/card';
import { FormDialog } from '../components/ui/form-dialog';
import { Input } from '../components/ui/input';
import { Label } from '../components/ui/label';
import { Select } from '../components/ui/select';
import { chargeTypeLabels, formatDate, formatMoney, toMajorText, toMinor, type Money } from '../contracts';
import { useI18n } from '../i18n';
import { messageOf } from '../lib/errors';
import { FieldError, fieldErrors } from '../lib/fields';
import { methodLabels, PAYMENT_METHODS, today, type ChargeItem, type PaymentMethod } from '../payments';

type Credit = { credit: Money };

/** A dialog's own request state: field errors, a message for anything else, and one key per submission. */
function useCreditAction<T>(renterId: string, send: (key: string) => Promise<T>, onDone: () => void) {
  const { t } = useI18n();
  const client = useQueryClient();
  const [open, setOpen] = useState(false);
  const [key, setKey] = useState(newKey);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [problem, setProblem] = useState<string | null>(null);
  const mutation = useMutation({
    mutationFn: () => send(key),
    onSuccess: () => {
      void client.invalidateQueries({ queryKey: ['credit', renterId] });
      void client.invalidateQueries({ queryKey: ['charges'] });
      void client.invalidateQueries({ queryKey: ['contract'] });
      void client.invalidateQueries({ queryKey: ['statement', renterId] });
      setOpen(false);
      onDone();
    },
    onError: (error) => {
      const fields = fieldErrors(error, t);
      setErrors(fields ?? {});
      setProblem(fields ? null : messageOf(error, t('somethingWrong')));
    },
    meta: { silent: true },
  });
  return {
    open,
    setOpen: (next: boolean) => {
      setOpen(next);
      setErrors({});
      setProblem(null);
      setKey(newKey());
    },
    // Any change makes a new request; a repeated click on the same values is sent once.
    changed: () => setKey(newKey()),
    errors,
    problem,
    submit: () => {
      setErrors({});
      setProblem(null);
      mutation.mutate();
    },
    pending: mutation.isPending,
  };
}

/** The renter's credit, with putting it towards a charge or paying it back (PLAN T5.6). Staff only. */
export function CreditCard({ renterId }: { renterId: string }) {
  const { t, locale } = useI18n();
  const credit = useQuery({
    queryKey: ['credit', renterId],
    queryFn: () => api<Credit>('GET', `renters/${renterId}/credit`),
    meta: { silent: true },
  });
  const amount = credit.data?.credit;
  return (
    <Card className="flex flex-wrap items-center gap-3">
      <div>
        <h2 className="text-lg font-bold">{t('renterCredit')}</h2>
        <p className="text-2xl font-bold">{amount ? formatMoney(amount, locale) : '—'}</p>
      </div>
      {amount && amount.amount > 0 ? (
        <div className="ms-auto flex flex-wrap gap-2">
          <UseCreditDialog renterId={renterId} credit={amount} />
          <RefundCreditDialog renterId={renterId} credit={amount} />
        </div>
      ) : (
        <p className="ms-auto text-sm text-slate-600">{t('noCredit')}</p>
      )}
    </Card>
  );
}

function AmountField({
  id,
  value,
  onChange,
  error,
  hint,
}: {
  id: string;
  value: string;
  onChange: (value: string) => void;
  error?: string;
  hint: string;
}) {
  const { t } = useI18n();
  return (
    <div>
      <Label htmlFor={id}>{t('amount')}</Label>
      <Input
        id={id}
        inputMode="decimal"
        dir="ltr"
        value={value}
        aria-invalid={error ? true : undefined}
        aria-describedby={`${id}-hint ${id}-error`}
        onChange={(event) => onChange(event.target.value)}
      />
      <p id={`${id}-hint`} className="mt-1 text-xs text-slate-500">
        {hint}
      </p>
      <FieldError id={`${id}-error`} message={error} />
    </div>
  );
}

function Problem({ message }: { message: string | null }) {
  return message ? (
    <p role="alert" className="rounded-md bg-red-50 px-3 py-2 text-sm text-red-800">
      {message}
    </p>
  ) : null;
}

function UseCreditDialog({ renterId, credit }: { renterId: string; credit: Money }) {
  const { t, locale } = useI18n();
  const [chargeId, setChargeId] = useState('');
  const [amount, setAmount] = useState('');
  const charges = useQuery({
    queryKey: ['charges', renterId, 'open'],
    queryFn: () => apiPage<ChargeItem>(`charges?renter_id=${renterId}&status=open&per_page=100`),
  });
  const open = charges.data?.data ?? [];
  const action = useCreditAction(
    renterId,
    (key) =>
      apiOnce<Credit>(
        'POST',
        `renters/${renterId}/credit/allocations`,
        { charge_id: chargeId, amount: { amount: toMinor(amount) ?? -1, currency: credit.currency } },
        key,
      ),
    () => {
      setChargeId('');
      setAmount('');
    },
  );
  const pick = (id: string) => {
    action.changed();
    setChargeId(id);
    const charge = open.find((item) => item.id === id);
    // Suggest what can be paid now: the smaller of what is owed and the credit.
    if (charge) setAmount(toMajorText(Math.min(charge.remaining.amount, credit.amount)));
  };
  return (
    <FormDialog
      trigger={
        <Button variant="outline">
          <HandCoins className="size-4" aria-hidden />
          {t('useCredit')}
        </Button>
      }
      title={t('useCredit')}
      description={t('useCreditHint')}
      submit={t('useCredit')}
      cancel={t('cancel')}
      open={action.open}
      onOpenChange={action.setOpen}
      onSubmit={action.submit}
      pending={action.pending}
    >
      <div>
        <Label htmlFor="credit-charge">{t('creditCharge')}</Label>
        <Select
          id="credit-charge"
          value={chargeId}
          aria-invalid={action.errors.charge_id ? true : undefined}
          aria-describedby="credit-charge-error"
          onChange={(event) => pick(event.target.value)}
        >
          <option value="">{t('chooseCharge')}</option>
          {open.map((charge) => (
            <option key={charge.id} value={charge.id}>
              {`${charge.description ?? t(chargeTypeLabels[charge.type] ?? 'chargeOther')} · ${formatDate(charge.due_date, locale)} · ${formatMoney(charge.remaining, locale)}`}
            </option>
          ))}
        </Select>
        <FieldError id="credit-charge-error" message={action.errors.charge_id} />
      </div>
      <AmountField
        id="credit-amount"
        value={amount}
        onChange={(value) => {
          action.changed();
          setAmount(value);
        }}
        error={action.errors.amount}
        hint={`${t('creditAvailable')}: ${formatMoney(credit, locale)}`}
      />
      <Problem message={action.problem} />
    </FormDialog>
  );
}

function RefundCreditDialog({ renterId, credit }: { renterId: string; credit: Money }) {
  const { t, locale } = useI18n();
  const [amount, setAmount] = useState(() => toMajorText(credit.amount));
  const [paidOn, setPaidOn] = useState(today());
  const [method, setMethod] = useState<PaymentMethod>('cash');
  const [reference, setReference] = useState('');
  const action = useCreditAction(
    renterId,
    (key) =>
      apiOnce<Credit>(
        'POST',
        `renters/${renterId}/credit/refunds`,
        {
          amount: { amount: toMinor(amount) ?? -1, currency: credit.currency },
          paid_on: paidOn || null,
          method,
          reference: reference.trim() === '' ? null : reference.trim(),
        },
        key,
      ),
    () => setReference(''),
  );
  const edit =
    <T,>(setter: (value: T) => void) =>
    (value: T) => {
      action.changed();
      setter(value);
    };
  const paidOnError = action.errors.paid_on;
  return (
    <FormDialog
      trigger={
        <Button variant="outline">
          <BanknoteArrowDown className="size-4" aria-hidden />
          {t('refundCredit')}
        </Button>
      }
      title={t('refundCredit')}
      description={t('refundCreditHint')}
      submit={t('refundCredit')}
      cancel={t('cancel')}
      open={action.open}
      onOpenChange={(next) => {
        if (next) setAmount(toMajorText(credit.amount));
        action.setOpen(next);
      }}
      onSubmit={action.submit}
      pending={action.pending}
    >
      <AmountField
        id="refund-amount"
        value={amount}
        onChange={edit(setAmount)}
        error={action.errors.amount}
        hint={`${t('creditAvailable')}: ${formatMoney(credit, locale)}`}
      />
      <div>
        <Label htmlFor="refund-paid_on">{t('refundPaidOn')}</Label>
        <Input
          id="refund-paid_on"
          type="date"
          value={paidOn}
          max={today()}
          aria-invalid={paidOnError ? true : undefined}
          aria-describedby="refund-paid_on-error"
          onChange={(event) => edit(setPaidOn)(event.target.value)}
        />
        <FieldError id="refund-paid_on-error" message={paidOnError} />
      </div>
      <div>
        <Label htmlFor="refund-method">{t('paymentMethod')}</Label>
        <Select id="refund-method" value={method} onChange={(event) => edit(setMethod)(event.target.value as PaymentMethod)}>
          {PAYMENT_METHODS.map((value) => (
            <option key={value} value={value}>
              {t(methodLabels[value])}
            </option>
          ))}
        </Select>
      </div>
      <div>
        <Label htmlFor="refund-reference">{t('paymentReference')}</Label>
        <Input
          id="refund-reference"
          dir="auto"
          maxLength={190}
          value={reference}
          aria-invalid={action.errors.reference ? true : undefined}
          aria-describedby="refund-reference-error"
          onChange={(event) => edit(setReference)(event.target.value)}
        />
        <FieldError id="refund-reference-error" message={action.errors.reference} />
      </div>
      <Problem message={action.problem} />
    </FormDialog>
  );
}
