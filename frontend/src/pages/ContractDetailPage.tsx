import { useState, type ReactNode } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Link, useNavigate, useParams } from 'react-router-dom';
import { ArrowLeft, CalendarCheck, CalendarX, FilePen, Pencil, Repeat, Trash2, XCircle } from 'lucide-react';
import { api, apiOnce, ApiError } from '../api';
import { ConfirmDialog } from '../components/ui/alert-dialog';
import { Button } from '../components/ui/button';
import { Card } from '../components/ui/card';
import { FormDialog } from '../components/ui/form-dialog';
import { Input } from '../components/ui/input';
import { Label } from '../components/ui/label';
import {
  chargeTypeLabels,
  formatDate,
  formatMoney,
  frequencyLabels,
  toMajorText,
  toMinor,
  type ChargeLine,
  type ContractDetail,
} from '../contracts';
import { useI18n } from '../i18n';
import { messageOf } from '../lib/errors';
import { FieldError, fieldErrors } from '../lib/fields';
import { useMe } from '../me';
import { AddChargeDialog, WaiveDialog } from './ChargeActions';
import { ContractStateBadge } from './ContractsPage';
import { DepositCard } from './DepositsPage';
import { SchedulePreview } from './ContractWizard';
import { NotFound } from './Screens';

export function ContractDetailPage() {
  const { id = '' } = useParams();
  const { t, locale } = useI18n();
  const client = useQueryClient();
  const navigate = useNavigate();
  const permissions = useMe().data?.current?.permissions ?? [];
  const canManage = permissions.includes('contracts.manage');
  const canCharge = permissions.includes('charges.manage');
  const canSettle = permissions.includes('deposits.manage');
  const [problem, setProblem] = useState<string | null>(null);
  const key = ['contract', id];
  const contract = useQuery({
    queryKey: key,
    queryFn: () => api<ContractDetail>('GET', `contracts/${id}`),
    retry: false,
    meta: { silent: true },
  });
  const draft = contract.data?.status === 'draft';
  const schedule = useQuery({
    queryKey: ['contract', id, 'schedule'],
    queryFn: () => api<ChargeLine[]>('GET', `contracts/${id}/schedule`),
    enabled: draft && canManage,
    retry: false,
    meta: { silent: true },
  });
  const saved = (next: ContractDetail) => {
    client.setQueryData(key, next);
    void client.invalidateQueries({ queryKey: ['contracts'] });
    void client.invalidateQueries({ queryKey: ['units'] });
    setProblem(null);
  };
  const chargesChanged = () => {
    void client.invalidateQueries({ queryKey: key });
    void client.invalidateQueries({ queryKey: ['charges'] });
  };
  const failed = (error: unknown) => setProblem(messageOf(error, t('somethingWrong')));
  const activate = useMutation({
    mutationFn: () => apiOnce<ContractDetail>('POST', `contracts/${id}/activate`),
    onSuccess: saved,
    onError: failed,
    meta: { silent: true },
  });
  const discard = useMutation({
    mutationFn: () => api<ContractDetail>('POST', `contracts/${id}/discard`),
    onSuccess: saved,
    onError: failed,
    meta: { silent: true },
  });
  const close = useMutation({
    mutationFn: () => api<ContractDetail>('POST', `contracts/${id}/close`),
    onSuccess: saved,
    onError: failed,
    meta: { silent: true },
  });

  if (contract.error instanceof ApiError && contract.error.status === 404) return <NotFound />;
  if (!contract.data) return <p className="text-sm text-slate-600">{t('loading')}</p>;
  const data = contract.data;
  const active = data.status === 'active';
  const lateFee =
    data.late_fee_type === 'none'
      ? t('feeNone')
      : data.late_fee_type === 'percent'
        ? `${toMajorText(data.late_fee_value)}%`
        : formatMoney({ amount: data.late_fee_value, currency: data.rent.currency }, locale);
  const increase =
    data.increase_type === 'none'
      ? t('feeNone')
      : data.increase_type === 'percent'
        ? `${toMajorText(data.increase_value)}% ${t('perYear')}`
        : `${formatMoney({ amount: data.increase_value, currency: data.rent.currency }, locale)} ${t('perYear')}`;

  return (
    <section className="flex flex-col gap-4">
      <Link to="/contracts" className="flex items-center gap-1 text-sm text-teal-800 hover:underline">
        <ArrowLeft className="size-4 rtl:-scale-x-100" aria-hidden />
        {t('backToContracts')}
      </Link>
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div className="flex flex-wrap items-center gap-3">
          <h1 className="text-2xl font-bold">
            {data.unit?.name ?? '—'} · {data.renter?.name ?? '—'}
          </h1>
          <ContractStateBadge state={data.state} />
        </div>
        {canManage ? (
          <div className="flex flex-wrap gap-2">
            {draft ? (
              <>
                <Button variant="outline" asChild>
                  <Link to={`/contracts/${id}/edit`}>
                    <Pencil className="size-4" aria-hidden />
                    {t('edit')}
                  </Link>
                </Button>
                <Button onClick={() => activate.mutate()} disabled={activate.isPending}>
                  <CalendarCheck className="size-4" aria-hidden />
                  {t('activateContract')}
                </Button>
                <ConfirmDialog
                  trigger={
                    <Button variant="outline">
                      <Trash2 className="size-4" aria-hidden />
                      {t('discardContract')}
                    </Button>
                  }
                  title={t('discardContractTitle')}
                  description={t('discardContractHint')}
                  confirm={t('discardContract')}
                  cancel={t('cancel')}
                  onConfirm={() => discard.mutate()}
                />
              </>
            ) : null}
            {active ? (
              <>
                <AmendDialog contract={data} onDone={saved} />
                <TerminateDialog contract={data} onDone={saved} />
                <ConfirmDialog
                  trigger={
                    <Button variant="outline">
                      <XCircle className="size-4" aria-hidden />
                      {t('closeContract')}
                    </Button>
                  }
                  title={t('closeContractTitle')}
                  description={t('closeContractHint')}
                  confirm={t('closeContract')}
                  cancel={t('cancel')}
                  onConfirm={() => close.mutate()}
                />
              </>
            ) : null}
            {(active || data.status === 'ended') && !data.renewed ? (
              <RenewDialog contract={data} onDone={(next) => navigate(`/contracts/${next.id}`)} />
            ) : null}
          </div>
        ) : null}
      </div>
      {problem ? <p role="alert" className="rounded-md bg-red-50 px-3 py-2 text-sm text-red-800">{problem}</p> : null}

      <Card>
        <h2 className="mb-4 text-lg font-bold">{t('contractTerms')}</h2>
        <dl className="grid gap-4 text-sm sm:grid-cols-3">
          <Fact label={t('contractUnit')} value={data.unit ? <Link className="text-teal-800 hover:underline" to={`/units/${data.unit.id}`}>{data.unit.name}</Link> : '—'} />
          <Fact label={t('contractRenter')} value={data.renter ? <Link className="text-teal-800 hover:underline" to={`/renters/${data.renter.id}`}>{data.renter.name}</Link> : '—'} />
          <Fact label={t('contractPeriod')} value={`${formatDate(data.start_date, locale)} – ${formatDate(data.end_date, locale)}`} />
          <Fact label={t('contractRent')} value={`${formatMoney(data.rent, locale)} · ${t(frequencyLabels[data.frequency] ?? 'frequencyMonthly')}`} />
          <Fact label={t('contractDeposit')} value={formatMoney(data.deposit, locale)} />
          <Fact label={t('contractDueDay')} value={data.due_day === null ? t('contractDueDayDefault') : String(data.due_day)} />
          <Fact label={t('contractGraceDays')} value={String(data.grace_days)} />
          <Fact label={t('contractLateFee')} value={lateFee} />
          <Fact label={t('contractIncrease')} value={increase} />
          {data.tracking_start_date ? <Fact label={t('contractTrackingStart')} value={formatDate(data.tracking_start_date, locale)} /> : null}
          {data.termination_date ? <Fact label={t('terminationDate')} value={formatDate(data.termination_date, locale)} /> : null}
          {data.renews_contract_id ? (
            <Fact label={t('renews')} value={<Link className="text-teal-800 hover:underline" to={`/contracts/${data.renews_contract_id}`}>{t('previousContract')}</Link>} />
          ) : null}
        </dl>
        {data.terms ? <p className="mt-4 whitespace-pre-line text-sm">{data.terms}</p> : null}
      </Card>

      {data.opening_balance ? (
        <Card>
          <h2 className="mb-4 text-lg font-bold">{t('openingBalance')}</h2>
          <ul className="flex flex-col gap-1 text-sm">
            {data.opening_balance.arrears.map((line, index) => (
              <li key={index}>
                {line.description} · {formatDate(line.due_date, locale)} · {formatMoney(line.amount, locale)}
              </li>
            ))}
            {data.opening_balance.deposit_held ? (
              <li>
                {t('openingDepositHeld')}: {formatMoney(data.opening_balance.deposit_held, locale)}
              </li>
            ) : null}
            {data.opening_balance.credit ? (
              <li>
                {t('openingCredit')}: {formatMoney(data.opening_balance.credit, locale)}
              </li>
            ) : null}
          </ul>
        </Card>
      ) : null}

      {data.amendments.length > 0 ? (
        <Card>
          <h2 className="mb-4 text-lg font-bold">{t('amendments')}</h2>
          <ul className="flex flex-col gap-1 text-sm">
            {data.amendments.map((amendment) => (
              <li key={amendment.id}>
                {formatDate(amendment.effective_date, locale)} · {formatMoney(amendment.rent, locale)}
              </li>
            ))}
          </ul>
        </Card>
      ) : null}

      {canSettle && ['active', 'ended', 'terminated'].includes(data.status) ? <DepositCard contractId={data.id} /> : null}

      <Card>
        {draft ? (
          schedule.data ? <SchedulePreview lines={schedule.data} /> : <p className="text-sm text-slate-600">{t('loading')}</p>
        ) : (
          <>
            <div className="mb-4 flex flex-wrap items-center justify-between gap-2">
              <h2 className="text-lg font-bold">{t('charges')}</h2>
              {canCharge && data.status !== 'discarded' ? (
                <AddChargeDialog contractId={data.id} currency={data.rent.currency} onDone={chargesChanged} />
              ) : null}
            </div>
            {data.charges.length === 0 ? (
              <p className="text-sm text-slate-600">{t('noCharges')}</p>
            ) : (
              <div className="overflow-x-auto">
                <table className="w-full text-sm">
                  <thead className="text-slate-500">
                    <tr>
                      <th className="py-1 text-start font-medium">{t('chargeType')}</th>
                      <th className="py-1 text-start font-medium">{t('dueDate')}</th>
                      <th className="py-1 text-end font-medium">{t('amount')}</th>
                      <th className="py-1 text-end font-medium">{t('paid')}</th>
                      {canCharge ? <th className="py-1"><span className="sr-only">{t('actions')}</span></th> : null}
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-slate-100">
                    {data.charges.map((charge) => (
                      <tr key={charge.id} className={charge.status === 'cancelled' ? 'text-slate-400 line-through' : undefined}>
                        <td className="py-1">
                          {charge.description ?? t(chargeTypeLabels[charge.type] ?? 'chargeOther')}
                          {charge.status === 'waived' ? (
                            <span className="ms-2 rounded bg-slate-100 px-1.5 py-0.5 text-xs text-slate-600">{t('chargeWaived')}</span>
                          ) : null}
                        </td>
                        <td className="py-1">{formatDate(charge.due_date, locale)}</td>
                        <td className="py-1 text-end">{formatMoney(charge.amount, locale)}</td>
                        <td className="py-1 text-end">{formatMoney(charge.paid, locale)}</td>
                        {canCharge ? (
                          <td className="py-1 text-end">
                            {charge.status === 'open' && charge.type !== 'deposit' && charge.paid.amount < charge.amount.amount ? (
                              <WaiveDialog
                                charge={charge}
                                remaining={{ amount: charge.amount.amount - charge.paid.amount, currency: charge.amount.currency }}
                                onDone={chargesChanged}
                              />
                            ) : null}
                          </td>
                        ) : null}
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )}
          </>
        )}
      </Card>
    </section>
  );
}

function Fact({ label, value }: { label: string; value: ReactNode }) {
  return (
    <div>
      <dt className="text-slate-500">{label}</dt>
      <dd className="font-medium">{value}</dd>
    </div>
  );
}

function useAction(onDone: (contract: ContractDetail) => void) {
  const { t } = useI18n();
  const [open, setOpen] = useState(false);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [problem, setProblem] = useState<string | null>(null);
  const reset = (next: boolean) => {
    setOpen(next);
    setErrors({});
    setProblem(null);
  };
  const handlers = {
    onSuccess: (contract: ContractDetail) => {
      setOpen(false);
      onDone(contract);
    },
    onError: (error: unknown) => {
      const fields = fieldErrors(error, t);
      if (fields) setErrors(fields);
      else setProblem(messageOf(error, t('somethingWrong')));
    },
    meta: { silent: true },
  };
  return { open, setOpen: reset, errors, setErrors, problem, handlers };
}

function DateField({ id, label, value, onChange, error }: { id: string; label: string; value: string; onChange: (v: string) => void; error?: string }) {
  return (
    <div>
      <Label htmlFor={id}>{label}</Label>
      <Input id={id} type="date" dir="ltr" value={value} onChange={(e) => onChange(e.target.value)} aria-invalid={error ? true : undefined} />
      <FieldError id={`${id}-error`} message={error} />
    </div>
  );
}

function MoneyField({ id, label, value, onChange, error }: { id: string; label: string; value: string; onChange: (v: string) => void; error?: string }) {
  return (
    <div>
      <Label htmlFor={id}>{label}</Label>
      <Input id={id} inputMode="decimal" dir="ltr" value={value} onChange={(e) => onChange(e.target.value)} aria-invalid={error ? true : undefined} />
      <FieldError id={`${id}-error`} message={error} />
    </div>
  );
}

function Problem({ message }: { message: string | null }) {
  return message ? <p role="alert" className="rounded-md bg-red-50 px-3 py-2 text-sm text-red-800">{message}</p> : null;
}

function TerminateDialog({ contract, onDone }: { contract: ContractDetail; onDone: (c: ContractDetail) => void }) {
  const { t } = useI18n();
  const action = useAction(onDone);
  const [day, setDay] = useState('');
  const terminate = useMutation({
    mutationFn: () => apiOnce<ContractDetail>('POST', `contracts/${contract.id}/terminate`, { termination_date: day || null }),
    ...action.handlers,
  });
  return (
    <FormDialog
      trigger={
        <Button variant="outline">
          <CalendarX className="size-4" aria-hidden />
          {t('terminateContract')}
        </Button>
      }
      title={t('terminateContract')}
      description={t('terminateContractHint')}
      submit={t('terminateContract')}
      cancel={t('cancel')}
      open={action.open}
      onOpenChange={action.setOpen}
      onSubmit={() => terminate.mutate()}
      pending={terminate.isPending}
    >
      <DateField id="terminate-date" label={t('terminationDate')} value={day} onChange={setDay} error={action.errors.termination_date} />
      <Problem message={action.problem} />
    </FormDialog>
  );
}

function AmendDialog({ contract, onDone }: { contract: ContractDetail; onDone: (c: ContractDetail) => void }) {
  const { t } = useI18n();
  const action = useAction(onDone);
  const [day, setDay] = useState('');
  const [rent, setRent] = useState('');
  const amend = useMutation({
    mutationFn: () =>
      apiOnce<ContractDetail>('POST', `contracts/${contract.id}/amendments`, {
        effective_date: day || null,
        rent: rent.trim() === '' ? null : { amount: toMinor(rent) ?? -1, currency: contract.rent.currency },
      }),
    ...action.handlers,
  });
  const submit = () => {
    if (rent.trim() !== '' && toMinor(rent) === null) {
      action.setErrors({ rent: t('fieldInvalid') });
      return;
    }
    amend.mutate();
  };
  return (
    <FormDialog
      trigger={
        <Button variant="outline">
          <FilePen className="size-4" aria-hidden />
          {t('amendRent')}
        </Button>
      }
      title={t('amendRent')}
      description={t('amendRentHint')}
      submit={t('amendRent')}
      cancel={t('cancel')}
      open={action.open}
      onOpenChange={action.setOpen}
      onSubmit={submit}
      pending={amend.isPending}
    >
      <DateField id="amend-date" label={t('effectiveDate')} value={day} onChange={setDay} error={action.errors.effective_date} />
      <MoneyField id="amend-rent" label={`${t('newRent')} (${contract.rent.currency})`} value={rent} onChange={setRent} error={action.errors.rent} />
      <Problem message={action.problem} />
    </FormDialog>
  );
}

function RenewDialog({ contract, onDone }: { contract: ContractDetail; onDone: (c: ContractDetail) => void }) {
  const { t } = useI18n();
  const action = useAction(onDone);
  const [start, setStart] = useState('');
  const [end, setEnd] = useState('');
  const [rent, setRent] = useState(toMajorText(contract.rent.amount));
  const [keep, setKeep] = useState(contract.deposit.amount > 0);
  const renew = useMutation({
    mutationFn: () =>
      api<ContractDetail>('POST', `contracts/${contract.id}/renew`, {
        start_date: start || null,
        end_date: end || null,
        rent: rent.trim() === '' ? null : { amount: toMinor(rent) ?? -1, currency: contract.rent.currency },
        frequency: contract.frequency,
        due_day: contract.due_day,
        grace_days: contract.grace_days,
        late_fee_type: contract.late_fee_type,
        late_fee_value: contract.late_fee_value,
        increase_type: contract.increase_type,
        increase_value: contract.increase_value,
        keep_deposit: keep,
        ...(keep ? {} : { deposit: contract.deposit }),
      }),
    ...action.handlers,
  });
  const submit = () => {
    if (rent.trim() !== '' && toMinor(rent) === null) {
      action.setErrors({ rent: t('fieldInvalid') });
      return;
    }
    renew.mutate();
  };
  return (
    <FormDialog
      trigger={
        <Button variant="outline">
          <Repeat className="size-4" aria-hidden />
          {t('renewContract')}
        </Button>
      }
      title={t('renewContract')}
      description={t('renewContractHint')}
      submit={t('renewContract')}
      cancel={t('cancel')}
      open={action.open}
      onOpenChange={action.setOpen}
      onSubmit={submit}
      pending={renew.isPending}
    >
      <DateField id="renew-start" label={t('contractStart')} value={start} onChange={setStart} error={action.errors.start_date} />
      <DateField id="renew-end" label={t('contractEnd')} value={end} onChange={setEnd} error={action.errors.end_date} />
      <MoneyField id="renew-rent" label={`${t('contractRent')} (${contract.rent.currency})`} value={rent} onChange={setRent} error={action.errors.rent} />
      <label className="flex items-center gap-2 text-sm">
        <input type="checkbox" checked={keep} onChange={(e) => setKeep(e.target.checked)} className="size-4 accent-teal-700" />
        {t('keepDeposit')}
      </label>
      <Problem message={action.problem} />
    </FormDialog>
  );
}

