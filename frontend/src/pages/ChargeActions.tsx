import { useState } from 'react';
import { useMutation } from '@tanstack/react-query';
import { BadgeMinus, Plus } from 'lucide-react';
import { apiOnce, newKey } from '../api';
import { Button } from '../components/ui/button';
import { FormDialog } from '../components/ui/form-dialog';
import { Input } from '../components/ui/input';
import { Label } from '../components/ui/label';
import { Select } from '../components/ui/select';
import { formatMoney, toMinor, type Charge, type Money } from '../contracts';
import { useI18n, type MessageKey } from '../i18n';
import { messageOf } from '../lib/errors';
import { FieldError, fieldErrors } from '../lib/fields';

/** What staff may add by hand (PLAN T5.7); rent and deposits come from the contract's schedule. */
export const ADDABLE_TYPES = ['utility', 'maintenance', 'other'] as const;
type AddableType = (typeof ADDABLE_TYPES)[number];
const addableLabels: Record<AddableType, MessageKey> = {
  utility: 'chargeUtility',
  maintenance: 'chargeMaintenance',
  other: 'chargeOther',
};

/** Dialog request state: field errors, a message for anything else, and one key per submission. */
function useDialog(send: (key: string) => Promise<unknown>, onDone: () => void) {
  const { t } = useI18n();
  const [open, setOpen] = useState(false);
  const [key, setKey] = useState(newKey);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [problem, setProblem] = useState<string | null>(null);
  const mutation = useMutation({
    mutationFn: () => send(key),
    onSuccess: () => {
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

function Problem({ message }: { message: string | null }) {
  return message ? (
    <p role="alert" className="rounded-md bg-red-50 px-3 py-2 text-sm text-red-800">
      {message}
    </p>
  ) : null;
}

/** Adds a utility bill, a repair or another charge to a contract. */
export function AddChargeDialog({ contractId, currency, onDone }: { contractId: string; currency: string; onDone: () => void }) {
  const { t } = useI18n();
  const [type, setType] = useState<AddableType>('utility');
  const [amount, setAmount] = useState('');
  const [due, setDue] = useState('');
  const [description, setDescription] = useState('');
  const dialog = useDialog(
    (key) =>
      apiOnce<Charge>(
        'POST',
        'charges',
        {
          contract_id: contractId,
          type,
          amount: { amount: toMinor(amount) ?? -1, currency },
          due_date: due || null,
          description: description.trim() === '' ? null : description.trim(),
        },
        key,
      ),
    () => {
      setAmount('');
      setDue('');
      setDescription('');
      onDone();
    },
  );
  const edit =
    <T,>(setter: (value: T) => void) =>
    (value: T) => {
      dialog.changed();
      setter(value);
    };
  return (
    <FormDialog
      trigger={
        <Button variant="outline">
          <Plus className="size-4" aria-hidden />
          {t('addCharge')}
        </Button>
      }
      title={t('addCharge')}
      description={t('addChargeHint')}
      submit={t('addCharge')}
      cancel={t('cancel')}
      open={dialog.open}
      onOpenChange={dialog.setOpen}
      onSubmit={dialog.submit}
      pending={dialog.pending}
    >
      <div>
        <Label htmlFor="charge-type">{t('chargeType')}</Label>
        <Select id="charge-type" value={type} onChange={(event) => edit(setType)(event.target.value as AddableType)}>
          {ADDABLE_TYPES.map((value) => (
            <option key={value} value={value}>
              {t(addableLabels[value])}
            </option>
          ))}
        </Select>
        <FieldError id="charge-type-error" message={dialog.errors.type} />
      </div>
      <div>
        <Label htmlFor="charge-amount">{t('amount')}</Label>
        <Input
          id="charge-amount"
          inputMode="decimal"
          dir="ltr"
          value={amount}
          aria-invalid={dialog.errors.amount ? true : undefined}
          aria-describedby="charge-amount-error"
          onChange={(event) => edit(setAmount)(event.target.value)}
        />
        <FieldError id="charge-amount-error" message={dialog.errors.amount} />
      </div>
      <div>
        <Label htmlFor="charge-due_date">{t('dueDate')}</Label>
        <Input
          id="charge-due_date"
          type="date"
          dir="ltr"
          value={due}
          aria-invalid={dialog.errors.due_date ? true : undefined}
          aria-describedby="charge-due_date-error"
          onChange={(event) => edit(setDue)(event.target.value)}
        />
        <FieldError id="charge-due_date-error" message={dialog.errors.due_date} />
      </div>
      <div>
        <Label htmlFor="charge-description">{t('chargeDescription')}</Label>
        <Input
          id="charge-description"
          dir="auto"
          maxLength={190}
          value={description}
          aria-invalid={dialog.errors.description ? true : undefined}
          aria-describedby="charge-description-error"
          onChange={(event) => edit(setDescription)(event.target.value)}
        />
        <FieldError id="charge-description-error" message={dialog.errors.description} />
      </div>
      <FieldError id="charge-contract-error" message={dialog.errors.contract_id} />
      <Problem message={dialog.problem} />
    </FormDialog>
  );
}

/** Forgives what is left on a charge, with a reason. Deposits are never waived, so they get no button. */
export function WaiveDialog({ charge, remaining, onDone }: { charge: Charge; remaining: Money; onDone: () => void }) {
  const { t, locale } = useI18n();
  const [reason, setReason] = useState('');
  const dialog = useDialog(
    (key) => apiOnce<Charge>('POST', `charges/${charge.id}/waive`, { reason }, key),
    () => {
      setReason('');
      onDone();
    },
  );
  return (
    <FormDialog
      trigger={
        <Button variant="ghost" className="h-8 px-2">
          <BadgeMinus className="size-4" aria-hidden />
          {t('waiveCharge')}
        </Button>
      }
      title={t('waiveCharge')}
      description={`${t('waiveChargeHint')} ${formatMoney(remaining, locale)}`}
      submit={t('waiveCharge')}
      cancel={t('cancel')}
      open={dialog.open}
      onOpenChange={dialog.setOpen}
      onSubmit={dialog.submit}
      pending={dialog.pending}
    >
      <div>
        <Label htmlFor={`waive-reason-${charge.id}`}>{t('voidReason')}</Label>
        <textarea
          id={`waive-reason-${charge.id}`}
          className="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm"
          rows={3}
          maxLength={500}
          value={reason}
          onChange={(event) => {
            dialog.changed();
            setReason(event.target.value);
          }}
          aria-invalid={dialog.errors.reason ? true : undefined}
          aria-describedby={`waive-reason-${charge.id}-error`}
        />
        <FieldError id={`waive-reason-${charge.id}-error`} message={dialog.errors.reason} />
      </div>
      <Problem message={dialog.problem} />
    </FormDialog>
  );
}
