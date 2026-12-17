import { useEffect, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Link, useParams } from 'react-router-dom';
import { ArrowLeft, CheckCheck, Plus, Save, Trash2, Undo2 } from 'lucide-react';
import { api, apiOnce, ApiError, newKey } from '../api';
import { ConfirmDialog } from '../components/ui/alert-dialog';
import { Button } from '../components/ui/button';
import { Card } from '../components/ui/card';
import { FormDialog } from '../components/ui/form-dialog';
import { Input } from '../components/ui/input';
import { Label } from '../components/ui/label';
import { Select } from '../components/ui/select';
import { chargeTypeLabels, formatDate, formatMoney, toMajorText, toMinor, type Money } from '../contracts';
import { lineTypeLabels, SETTLEMENT_LINE_TYPES, type Settlement, type SettlementLineType } from '../deposits';
import { useI18n, type Locale, type MessageKey } from '../i18n';
import { messageOf } from '../lib/errors';
import { FieldError, fieldErrors } from '../lib/fields';
import { useMe } from '../me';
import { methodLabels, PAYMENT_METHODS, today, type ChargeItem, type PaymentMethod } from '../payments';
import { SettlementBadge } from './DepositsPage';
import { NotFound } from './Screens';

type DraftLine = { type: SettlementLineType; description: string; amount: string; chargeId: string };
type Draft = { settledOn: string; method: string; reference: string; note: string; lines: DraftLine[] };

function draftOf(settlement: Settlement): Draft {
  return {
    settledOn: settlement.settled_on ?? '',
    method: settlement.refund_method ?? '',
    reference: settlement.refund_reference ?? '',
    note: settlement.note ?? '',
    lines: settlement.lines.map((line) => ({
      type: line.type,
      description: line.description ?? '',
      amount: line.type === 'unpaid_charge' ? '' : toMajorText(line.amount.amount),
      chargeId: line.charge?.id ?? '',
    })),
  };
}

function bodyOf(draft: Draft, currency: string) {
  const text = (value: string) => (value.trim() === '' ? null : value.trim());
  return {
    settled_on: draft.settledOn || null,
    refund_method: draft.method || null,
    refund_reference: text(draft.reference),
    note: text(draft.note),
    lines: draft.lines.map((line) =>
      line.type === 'unpaid_charge'
        ? { type: line.type, description: text(line.description), charge_id: line.chargeId || null }
        : {
            type: line.type,
            description: text(line.description),
            amount: line.amount.trim() === '' ? null : { amount: toMinor(line.amount) ?? -1, currency },
          },
    ),
  };
}

function chargeLabel(charge: ChargeItem, t: (key: MessageKey) => string, locale: Locale): string {
  const name = charge.description ?? t(chargeTypeLabels[charge.type] ?? 'chargeOther');
  return `${name} · ${formatDate(charge.due_date, locale)} · ${formatMoney(charge.remaining, locale)}`;
}

function Fact({ label, children }: { label: string; children: React.ReactNode }) {
  return (
    <div>
      <dt className="text-slate-500">{label}</dt>
      <dd className="font-medium">{children}</dd>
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

/** One contract's deposit settlement (DOMAIN §12): edited as a draft, then finalized once and never changed. */
export function DepositSettlementPage() {
  const { id = '' } = useParams();
  const { t } = useI18n();
  // Accountants read a draft as it stands; only deposits.manage edits and finalizes it.
  const canManage = useMe().data?.current?.permissions.includes('deposits.manage') ?? false;
  const settlement = useQuery({
    queryKey: ['settlement', id],
    queryFn: () => api<Settlement>('GET', `deposit-settlements/${id}`),
    retry: false,
    meta: { silent: true },
  });
  if (settlement.error instanceof ApiError && settlement.error.status === 404) return <NotFound />;
  if (!settlement.data) return <p className="text-sm text-slate-600">{t('loading')}</p>;
  return settlement.data.status === 'draft' && canManage ? (
    <DraftSettlement settlement={settlement.data} />
  ) : (
    <ClosedSettlement settlement={settlement.data} />
  );
}

function Heading({ settlement }: { settlement: Settlement }) {
  const { t } = useI18n();
  return (
    <div className="flex flex-wrap items-center gap-3">
      {settlement.contract ? (
        <Link to={`/contracts/${settlement.contract.id}`} className="text-teal-800" aria-label={t('back')}>
          <ArrowLeft className="size-5 rtl:-scale-x-100" aria-hidden />
        </Link>
      ) : null}
      <h1 className="text-2xl font-bold">{t('depositSettlement')}</h1>
      <SettlementBadge status={settlement.status} />
      <span className="text-sm text-slate-600">
        {settlement.contract?.unit_name ?? '—'} · {settlement.renter?.name ?? '—'}
      </span>
    </div>
  );
}

function Totals({ settlement }: { settlement: Settlement }) {
  const { t, locale } = useI18n();
  return (
    <Card>
      <dl className="grid gap-4 text-sm sm:grid-cols-4">
        <Fact label={t('depositHeld')}>{formatMoney(settlement.held, locale)}</Fact>
        <Fact label={t('deductions')}>{formatMoney(settlement.deductions, locale)}</Fact>
        <Fact label={t('depositRefund')}>{formatMoney(settlement.refund, locale)}</Fact>
        <Fact label={t('shortfall')}>
          <span className={settlement.shortfall.amount > 0 ? 'text-red-700' : undefined}>
            {formatMoney(settlement.shortfall, locale)}
          </span>
        </Fact>
      </dl>
      {settlement.shortfall.amount > 0 ? <p className="mt-3 text-sm text-red-700">{t('shortfallHint')}</p> : null}
    </Card>
  );
}

function DraftSettlement({ settlement }: { settlement: Settlement }) {
  const { t, locale } = useI18n();
  const client = useQueryClient();
  const [draft, setDraft] = useState<Draft>(() => draftOf(settlement));
  const [dirty, setDirty] = useState(false);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [problem, setProblem] = useState<string | null>(null);
  useEffect(() => {
    if (!dirty) setDraft(draftOf(settlement));
  }, [settlement, dirty]);

  const edit = (patch: Partial<Draft>) => {
    setDirty(true);
    setDraft((current) => ({ ...current, ...patch }));
  };
  const editLine = (index: number, patch: Partial<DraftLine>) =>
    edit({ lines: draft.lines.map((line, at) => (at === index ? { ...line, ...patch } : line)) });
  const failed = (error: unknown) => {
    const fields = fieldErrors(error, t);
    setErrors(fields ?? {});
    setProblem(fields ? t('fixFields') : messageOf(error, t('somethingWrong')));
  };
  const saved = (next: Settlement) => {
    client.setQueryData(['settlement', settlement.id], next);
    void client.invalidateQueries({ queryKey: ['deposits'] });
    if (next.contract) void client.invalidateQueries({ queryKey: ['deposit', next.contract.id] });
    setDirty(false);
    setDraft(draftOf(next));
    setErrors({});
    setProblem(null);
  };
  const put = () =>
    apiOnce<Settlement>('PUT', `deposit-settlements/${settlement.id}`, bodyOf(draft, settlement.held.currency), newKey());
  const save = useMutation({ mutationFn: put, onSuccess: saved, onError: failed, meta: { silent: true } });
  const finalize = useMutation({
    // The form is saved first, so what is finalized is what the page shows.
    mutationFn: async () => {
      if (dirty) saved(await put());
      return apiOnce<Settlement>('POST', `deposit-settlements/${settlement.id}/finalize`, {}, newKey());
    },
    onSuccess: (next) => {
      saved(next);
      void client.invalidateQueries({ queryKey: ['charges'] });
      void client.invalidateQueries({ queryKey: ['contract'] });
      void client.invalidateQueries({ queryKey: ['statement'] });
    },
    onError: failed,
    meta: { silent: true },
  });
  const owed = (chargeId: string, fallback: ChargeItem | null) => {
    const charge = settlement.open_charges.find((item) => item.id === chargeId) ?? fallback;
    return charge && charge.id === chargeId ? formatMoney(charge.remaining, locale) : '—';
  };
  const used = new Set(draft.lines.map((line) => line.chargeId).filter(Boolean));
  const pending = save.isPending || finalize.isPending;

  return (
    <section className="flex flex-col gap-4">
      <Heading settlement={settlement} />
      {settlement.warnings.includes('contract_current') ? (
        <p className="rounded-md bg-amber-50 px-3 py-2 text-sm text-amber-800">{t('settlementContractCurrent')}</p>
      ) : null}
      <Totals settlement={settlement} />
      {dirty ? <p className="text-sm text-slate-600">{t('settlementUnsaved')}</p> : null}

      <Card className="flex flex-col gap-4">
        <h2 className="text-lg font-bold">{t('settlementLines')}</h2>
        {draft.lines.length === 0 ? <p className="text-sm text-slate-600">{t('noSettlementLines')}</p> : null}
        <ol className="flex flex-col gap-4">
          {draft.lines.map((line, index) => {
            const prefix = `lines.${index}`;
            const shown = settlement.lines[index];
            return (
              <li key={index} className="grid gap-3 rounded-md border border-slate-200 p-3 sm:grid-cols-[10rem_1fr_10rem_auto]">
                <div>
                  <Label htmlFor={`line-${index}-type`}>{t('lineType')}</Label>
                  <Select
                    id={`line-${index}-type`}
                    value={line.type}
                    onChange={(event) =>
                      editLine(index, { type: event.target.value as SettlementLineType, chargeId: '', amount: '' })
                    }
                  >
                    {SETTLEMENT_LINE_TYPES.map((type) => (
                      <option key={type} value={type}>
                        {t(lineTypeLabels[type])}
                      </option>
                    ))}
                  </Select>
                  <FieldError id={`line-${index}-type-error`} message={errors[`${prefix}.type`] ?? errors[prefix]} />
                </div>
                {line.type === 'unpaid_charge' ? (
                  <div>
                    <Label htmlFor={`line-${index}-charge`}>{t('creditCharge')}</Label>
                    <Select
                      id={`line-${index}-charge`}
                      value={line.chargeId}
                      aria-invalid={errors[`${prefix}.charge_id`] ? true : undefined}
                      aria-describedby={`line-${index}-charge-error`}
                      onChange={(event) => editLine(index, { chargeId: event.target.value })}
                    >
                      <option value="">{t('chooseCharge')}</option>
                      {line.chargeId && shown?.charge && !settlement.open_charges.some((c) => c.id === line.chargeId) ? (
                        <option value={shown.charge.id}>{chargeLabel(shown.charge, t, locale)}</option>
                      ) : null}
                      {settlement.open_charges
                        .filter((charge) => charge.id === line.chargeId || !used.has(charge.id))
                        .map((charge) => (
                          <option key={charge.id} value={charge.id}>
                            {chargeLabel(charge, t, locale)}
                          </option>
                        ))}
                    </Select>
                    <FieldError id={`line-${index}-charge-error`} message={errors[`${prefix}.charge_id`]} />
                  </div>
                ) : (
                  <div>
                    <Label htmlFor={`line-${index}-description`}>{t('lineDescription')}</Label>
                    <Input
                      id={`line-${index}-description`}
                      dir="auto"
                      maxLength={255}
                      value={line.description}
                      aria-invalid={errors[`${prefix}.description`] ? true : undefined}
                      aria-describedby={`line-${index}-description-error`}
                      onChange={(event) => editLine(index, { description: event.target.value })}
                    />
                    <FieldError id={`line-${index}-description-error`} message={errors[`${prefix}.description`]} />
                  </div>
                )}
                <div>
                  {line.type === 'unpaid_charge' ? (
                    <>
                      <p className="text-sm font-medium">{t('amount')}</p>
                      <p className="py-2 text-sm">{owed(line.chargeId, shown?.charge ?? null)}</p>
                    </>
                  ) : (
                    <>
                    <Label htmlFor={`line-${index}-amount`}>{t('amount')}</Label>
                    <Input
                      id={`line-${index}-amount`}
                      inputMode="decimal"
                      dir="ltr"
                      value={line.amount}
                      aria-invalid={errors[`${prefix}.amount`] ? true : undefined}
                      aria-describedby={`line-${index}-amount-error`}
                      onChange={(event) => editLine(index, { amount: event.target.value })}
                    />
                    </>
                  )}
                  <FieldError id={`line-${index}-amount-error`} message={errors[`${prefix}.amount`]} />
                </div>
                <div className="flex items-end">
                  <Button
                    variant="outline"
                    aria-label={t('removeLine')}
                    onClick={() => edit({ lines: draft.lines.filter((_, at) => at !== index) })}
                  >
                    <Trash2 className="size-4" aria-hidden />
                  </Button>
                </div>
              </li>
            );
          })}
        </ol>
        <div className="flex flex-wrap gap-2">
          <Button
            variant="outline"
            disabled={draft.lines.length >= 50}
            onClick={() =>
              edit({ lines: [...draft.lines, { type: 'unpaid_charge', description: '', amount: '', chargeId: '' }] })
            }
          >
            <Plus className="size-4" aria-hidden />
            {t('addUnpaidCharge')}
          </Button>
          <Button
            variant="outline"
            disabled={draft.lines.length >= 50}
            onClick={() => edit({ lines: [...draft.lines, { type: 'damage', description: '', amount: '', chargeId: '' }] })}
          >
            <Plus className="size-4" aria-hidden />
            {t('addDeduction')}
          </Button>
        </div>
        <FieldError id="lines-error" message={errors.lines} />
      </Card>

      <Card className="grid gap-4 sm:grid-cols-2">
        <div>
          <Label htmlFor="settlement-settled_on">{t('settledOn')}</Label>
          <Input
            id="settlement-settled_on"
            type="date"
            max={today()}
            value={draft.settledOn}
            aria-invalid={errors.settled_on ? true : undefined}
            aria-describedby="settlement-settled_on-error"
            onChange={(event) => edit({ settledOn: event.target.value })}
          />
          <FieldError id="settlement-settled_on-error" message={errors.settled_on} />
        </div>
        <div>
          <Label htmlFor="settlement-method">{t('refundMethod')}</Label>
          <Select
            id="settlement-method"
            value={draft.method}
            aria-invalid={errors.refund_method ? true : undefined}
            aria-describedby="settlement-method-error"
            onChange={(event) => edit({ method: event.target.value })}
          >
            <option value="">{t('noRefundMethod')}</option>
            {PAYMENT_METHODS.map((value) => (
              <option key={value} value={value}>
                {t(methodLabels[value])}
              </option>
            ))}
          </Select>
          <FieldError id="settlement-method-error" message={errors.refund_method} />
        </div>
        <div>
          <Label htmlFor="settlement-reference">{t('paymentReference')}</Label>
          <Input
            id="settlement-reference"
            dir="auto"
            maxLength={190}
            value={draft.reference}
            aria-invalid={errors.refund_reference ? true : undefined}
            aria-describedby="settlement-reference-error"
            onChange={(event) => edit({ reference: event.target.value })}
          />
          <FieldError id="settlement-reference-error" message={errors.refund_reference} />
        </div>
        <div>
          <Label htmlFor="settlement-note">{t('settlementNote')}</Label>
          <textarea
            id="settlement-note"
            className="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm"
            rows={2}
            maxLength={1000}
            value={draft.note}
            aria-invalid={errors.note ? true : undefined}
            aria-describedby="settlement-note-error"
            onChange={(event) => edit({ note: event.target.value })}
          />
          <FieldError id="settlement-note-error" message={errors.note} />
        </div>
      </Card>

      <Problem message={problem} />
      <div className="flex flex-wrap justify-end gap-2">
        <Button variant="outline" disabled={pending || !dirty} onClick={() => save.mutate()}>
          <Save className="size-4" aria-hidden />
          {t('save')}
        </Button>
        <ConfirmDialog
          trigger={
            <Button disabled={pending}>
              <CheckCheck className="size-4" aria-hidden />
              {t('finalizeSettlement')}
            </Button>
          }
          title={t('finalizeSettlement')}
          description={t('finalizeSettlementHint')}
          confirm={t('finalizeSettlement')}
          cancel={t('cancel')}
          onConfirm={() => finalize.mutate()}
        />
      </div>
    </section>
  );
}

function ClosedSettlement({ settlement }: { settlement: Settlement }) {
  const { t, locale } = useI18n();
  const me = useMe();
  const canReverse =
    settlement.status === 'finalized' && (me.data?.current?.permissions.includes('payments.reverse') ?? false);
  const money = (value: Money | null) => (value ? formatMoney(value, locale) : '—');
  return (
    <section className="flex flex-col gap-4">
      <div className="flex flex-wrap items-center gap-3">
        <div className="grow">
          <Heading settlement={settlement} />
        </div>
        {canReverse ? <ReverseSettlementDialog settlement={settlement} /> : null}
      </div>
      <Totals settlement={settlement} />
      <Card>
        <h2 className="mb-4 text-lg font-bold">{t('settlementLines')}</h2>
        {settlement.lines.length === 0 ? (
          <p className="text-sm text-slate-600">{t('noSettlementLines')}</p>
        ) : (
          <ul className="flex flex-col gap-2 text-sm">
            {settlement.lines.map((line, index) => (
              <li key={index} className="flex flex-wrap justify-between gap-2">
                <span>
                  {t(lineTypeLabels[line.type])}
                  {line.charge ? ` · ${line.charge.description ?? t(chargeTypeLabels[line.charge.type] ?? 'chargeOther')}` : ''}
                  {line.description ? ` · ${line.description}` : ''}
                </span>
                <span>
                  {money(line.amount)}
                  {line.applied && line.applied.amount !== line.amount.amount ? ` (${t('fromDeposit')} ${money(line.applied)})` : ''}
                </span>
              </li>
            ))}
          </ul>
        )}
      </Card>
      <Card>
        <dl className="grid gap-4 text-sm sm:grid-cols-3">
          <Fact label={t('settledOn')}>{settlement.settled_on ? formatDate(settlement.settled_on, locale) : '—'}</Fact>
          <Fact label={t('refundMethod')}>{settlement.refund_method ? t(methodLabels[settlement.refund_method as PaymentMethod]) : '—'}</Fact>
          <Fact label={t('paymentReference')}>{settlement.refund_reference ?? '—'}</Fact>
          <Fact label={t('finalizedBy')}>{settlement.finalized_by ?? '—'}</Fact>
          {settlement.status === 'reversed' ? (
            <>
              <Fact label={t('reversedBy')}>{settlement.reversed_by ?? '—'}</Fact>
              <Fact label={t('voidReason')}>{settlement.reverse_reason ?? '—'}</Fact>
            </>
          ) : null}
        </dl>
        {settlement.note ? <p className="mt-4 whitespace-pre-line text-sm">{settlement.note}</p> : null}
      </Card>
    </section>
  );
}

/** Owner only: undoes a finalized settlement's money with a reason and the password; a new settlement can follow. */
function ReverseSettlementDialog({ settlement }: { settlement: Settlement }) {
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
    mutationFn: () =>
      apiOnce<Settlement>('POST', `deposit-settlements/${settlement.id}/reverse`, { reason, password }, newKey()),
    onSuccess: (updated) => {
      client.setQueryData(['settlement', settlement.id], updated);
      void client.invalidateQueries({ queryKey: ['deposits'] });
      if (updated.contract) void client.invalidateQueries({ queryKey: ['deposit', updated.contract.id] });
      void client.invalidateQueries({ queryKey: ['charges'] });
      void client.invalidateQueries({ queryKey: ['contract'] });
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
        <Button variant="outline">
          <Undo2 className="size-4" aria-hidden />
          {t('reverseSettlement')}
        </Button>
      }
      title={t('reverseSettlement')}
      description={t('reverseSettlementHint')}
      submit={t('reverseSettlement')}
      cancel={t('cancel')}
      open={open}
      onOpenChange={reset}
      onSubmit={() => reverse.mutate()}
      pending={reverse.isPending}
    >
      <div>
        <Label htmlFor="settlement-reverse-reason">{t('voidReason')}</Label>
        <textarea
          id="settlement-reverse-reason"
          className="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm"
          rows={3}
          maxLength={500}
          value={reason}
          onChange={(event) => setReason(event.target.value)}
          aria-invalid={errors.reason ? true : undefined}
          aria-describedby="settlement-reverse-reason-error"
        />
        <FieldError id="settlement-reverse-reason-error" message={errors.reason} />
      </div>
      <div>
        <Label htmlFor="settlement-reverse-password">{t('confirmPassword')}</Label>
        <Input
          id="settlement-reverse-password"
          type="password"
          autoComplete="current-password"
          dir="ltr"
          value={password}
          onChange={(event) => setPassword(event.target.value)}
          aria-invalid={errors.password ? true : undefined}
          aria-describedby="settlement-reverse-password-error"
        />
        <FieldError id="settlement-reverse-password-error" message={errors.password} />
      </div>
      <Problem message={problem} />
    </FormDialog>
  );
}
