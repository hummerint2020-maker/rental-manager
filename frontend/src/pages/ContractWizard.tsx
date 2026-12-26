import { useState, type ReactNode } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Link, useNavigate, useParams, useSearchParams } from 'react-router-dom';
import { ArrowLeft, ArrowRight, CalendarCheck, Plus, Save, Trash2 } from 'lucide-react';
import { api, apiOnce, apiPage, ApiError } from '../api';
import { Button } from '../components/ui/button';
import { Card } from '../components/ui/card';
import { Disclosure } from '../components/ui/disclosure';
import { PageHeader, Problem } from '../components/ui/page';
import { Input, Textarea } from '../components/ui/input';
import { Label } from '../components/ui/label';
import { Select } from '../components/ui/select';
import {
  chargeTypeLabels,
  formatDate,
  currencyName,
  formatMoney,
  FREQUENCIES,
  frequencyLabels,
  INCREASE_TYPES,
  LATE_FEE_TYPES,
  lateFeeLabels,
  toMajorText,
  toMinor,
  type ChargeLine,
  type ContractDetail,
  type IncreaseType,
  type LateFeeType,
} from '../contracts';
import { useI18n, type MessageKey } from '../i18n';
import { addForContract } from '../lib/contract-return';
import { messageOf } from '../lib/errors';
import { FieldError, fieldErrors } from '../lib/fields';
import { cn } from '../lib/utils';
import { useMe } from '../me';
import type { Renter } from '../renters';
import { today } from '../payments';
import { statusLabels, type Unit } from '../units';
import { NotFound } from './Screens';

const STEPS: MessageKey[] = [
  'contractStepParties',
  'contractStepTerms',
  'contractStepReview',
];

type Terms = {
  unit_id: string;
  renter_id: string;
  start_date: string;
  end_date: string;
  tracking_start_date: string;
  rent: string;
  frequency: string;
  due_day: string;
  grace_days: string;
  late_fee_type: LateFeeType;
  late_fee_value: string;
  increase_type: IncreaseType;
  increase_value: string;
  deposit: string;
  terms: string;
};
type Arrear = { description: string; due_date: string; amount: string };
type Opening = { arrears: Arrear[]; deposit_held: string; credit: string };
type Errors = Record<string, string>;

const EMPTY: Terms = {
  unit_id: '',
  renter_id: '',
  start_date: '',
  end_date: '',
  tracking_start_date: '',
  rent: '',
  frequency: '1',
  due_day: '',
  grace_days: '',
  late_fee_type: 'none',
  late_fee_value: '',
  increase_type: 'none',
  increase_value: '',
  deposit: '',
  terms: '',
};

function fromContract(contract: ContractDetail): [Terms, Opening] {
  const money = (minor: number) => (minor === 0 ? '' : toMajorText(minor));
  const terms: Terms = {
    unit_id: contract.unit?.id ?? '',
    renter_id: contract.renter?.id ?? '',
    start_date: contract.start_date,
    end_date: contract.end_date,
    tracking_start_date: contract.tracking_start_date ?? '',
    rent: money(contract.rent.amount),
    frequency: String(contract.frequency),
    due_day: contract.due_day === null ? '' : String(contract.due_day),
    grace_days: String(contract.grace_days),
    late_fee_type: contract.late_fee_type,
    late_fee_value: money(contract.late_fee_value),
    increase_type: contract.increase_type,
    increase_value: money(contract.increase_value),
    deposit: money(contract.deposit.amount),
    terms: contract.terms ?? '',
  };
  const opening = contract.opening_balance;
  return [
    terms,
    {
      arrears: (opening?.arrears ?? []).map((line) => ({
        description: line.description,
        due_date: line.due_date,
        amount: toMajorText(line.amount.amount),
      })),
      deposit_held: opening?.deposit_held ? toMajorText(opening.deposit_held.amount) : '',
      credit: opening?.credit ? toMajorText(opening.credit.amount) : '',
    },
  ];
}

/** The step a server field error belongs to, so the wizard can go back to it. */
function stepOf(field: string): number {
  return field === 'unit_id' || field === 'renter_id' ? 0 : 1;
}

const EXTRAS = ['due_day', 'grace_days', 'late_fee_type', 'late_fee_value', 'increase_type', 'increase_value', 'terms'];
const isEarlier = (field: string) => field === 'tracking_start_date' || field.startsWith('opening_balance');

/** The last day of a year that starts on this date: how most contracts end. */
function yearFrom(start: string): string {
  const [year, month, day] = start.split('-').map(Number);
  if (!year || year < 1000 || !month || !day) return '';
  return new Date(Date.UTC(year + 1, month - 1, day - 1)).toISOString().slice(0, 10);
}

/** New contract, or a draft to edit (PLAN T4.6): parties → terms → review with the schedule. */
export function ContractWizard({ contract }: { contract?: ContractDetail }) {
  const { t, locale } = useI18n();
  const navigate = useNavigate();
  const client = useQueryClient();
  const [params] = useSearchParams();
  const member = useMe().data?.current;
  const currency = member?.currency ?? 'EGP';
  const canAddUnit = !contract && (member?.permissions.includes('units.manage') ?? false);
  const canAddRenter = !contract && (member?.permissions.includes('renters.manage') ?? false);
  const [initialTerms, initialOpening] = contract
    ? fromContract(contract)
    : [{ ...EMPTY, unit_id: params.get('unit') ?? '', renter_id: params.get('renter') ?? '' }, { arrears: [], deposit_held: '', credit: '' }];
  const [step, setStep] = useState(0);
  const [values, setValues] = useState<Terms>(initialTerms);
  const [opening, setOpening] = useState<Opening>(initialOpening);
  const [errors, setErrors] = useState<Errors>({});
  const [problem, setProblem] = useState<string | null>(null);
  const [preview, setPreview] = useState<ChargeLine[] | null>(null);
  const [extras, setExtras] = useState(
    () => initialTerms.late_fee_type !== 'none' || initialTerms.increase_type !== 'none' || initialTerms.due_day !== '' || initialTerms.terms !== '',
  );
  const [earlier, setEarlier] = useState(
    () => initialTerms.tracking_start_date !== '' || initialOpening.arrears.length > 0 || initialOpening.deposit_held !== '' || initialOpening.credit !== '',
  );
  const [savedId, setSavedId] = useState<string | null>(contract?.id ?? null);

  const units = useQuery({ queryKey: ['units', 'picker'], queryFn: () => apiPage<Unit>('units?per_page=100') });
  const renters = useQuery({ queryKey: ['renters', 'picker'], queryFn: () => apiPage<Renter>('renters?per_page=100') });

  const money = (text: string) => ({ amount: toMinor(text) ?? -1, currency });
  const set = <K extends keyof Terms>(field: K, value: Terms[K]) => {
    setValues((current) => ({ ...current, [field]: value }));
    setPreview(null);
  };
  const setStart = (start: string) => {
    setValues((current) => {
      // Follows the start date until staff choose an end of their own.
      const follows = current.end_date === '' || current.end_date === yearFrom(current.start_date);
      return { ...current, start_date: start, end_date: follows ? yearFrom(start) : current.end_date };
    });
    setPreview(null);
    if (start !== '' && start < `${today().slice(0, 7)}-01`) setEarlier(true);
  };
  const show = (found: Errors) => {
    setErrors(found);
    const names = Object.keys(found);
    if (names.some((name) => EXTRAS.includes(name))) setExtras(true);
    if (names.some(isEarlier)) setEarlier(true);
  };

  /** The request body, or the fields that are not numbers. */
  const termsBody = (): [Record<string, unknown>, Errors] => {
    const bad: Errors = {};
    const amount = (field: keyof Terms, required: boolean) => {
      const text = values[field].trim();
      if (text === '') {
        if (required) bad[field] = t('fieldRequired');
        return null;
      }
      const minor = toMinor(text);
      if (minor === null) bad[field] = t('fieldInvalid');
      return minor;
    };
    const whole = (field: keyof Terms) => {
      const text = values[field].trim();
      if (text === '') return null;
      if (!/^\d+$/.test(text)) bad[field] = t('fieldInvalid');
      return Number(text);
    };
    const rent = amount('rent', true);
    const deposit = amount('deposit', false);
    const body: Record<string, unknown> = {
      unit_id: values.unit_id || null,
      renter_id: values.renter_id || null,
      start_date: values.start_date || null,
      end_date: values.end_date || null,
      tracking_start_date: values.tracking_start_date || null,
      rent: rent === null ? null : { amount: rent, currency },
      frequency: Number(values.frequency),
      due_day: whole('due_day'),
      grace_days: whole('grace_days'),
      late_fee_type: values.late_fee_type,
      late_fee_value: values.late_fee_type === 'none' ? 0 : amount('late_fee_value', true),
      increase_type: values.increase_type,
      increase_value: values.increase_type === 'none' ? 0 : amount('increase_value', true),
      deposit: { amount: deposit ?? 0, currency },
      terms: values.terms.trim() || null,
    };
    return [body, bad];
  };

  const openingBody = (): [Record<string, unknown>, Errors, boolean] => {
    const bad: Errors = {};
    const arrears = opening.arrears.map((line, index) => {
      const minor = toMinor(line.amount);
      if (minor === null) bad[`opening_balance.arrears.${index}.amount`] = t('fieldInvalid');
      return { description: line.description.trim(), due_date: line.due_date || null, amount: money(line.amount) };
    });
    const optional = (field: 'deposit_held' | 'credit') => {
      if (opening[field].trim() === '') return null;
      if (toMinor(opening[field]) === null) bad[`opening_balance.${field}`] = t('fieldInvalid');
      return money(opening[field]);
    };
    const body = { arrears, deposit_held: optional('deposit_held'), credit: optional('credit') };
    const empty = arrears.length === 0 && body.deposit_held === null && body.credit === null;
    return [body, bad, empty];
  };

  const showFailure = (error: unknown) => {
    const fields = fieldErrors(error, t);
    if (fields) {
      show(fields);
      setStep(Math.min(...Object.keys(fields).map(stepOf)));
    } else {
      setProblem(messageOf(error, t('somethingWrong')));
    }
  };

  const check = useMutation({
    mutationFn: (body: Record<string, unknown>) => api<ChargeLine[]>('POST', 'contracts/preview', body),
    onSuccess: (lines) => {
      setPreview(lines);
      setErrors({});
      setStep(2);
    },
    onError: showFailure,
    meta: { silent: true },
  });

  const save = useMutation({
    mutationFn: async (activate: boolean) => {
      const [terms] = termsBody();
      const [openingValues, , empty] = openingBody();
      let id = savedId;
      if (id === null) {
        id = (await api<ContractDetail>('POST', 'contracts', terms)).id;
        setSavedId(id);
      } else {
        await api<ContractDetail>('PATCH', `contracts/${id}`, terms);
      }
      if (!empty || contract?.opening_balance) {
        await api('PUT', `contracts/${id}/opening-balance`, empty ? {} : openingValues);
      }
      if (activate) await apiOnce<ContractDetail>('POST', `contracts/${id}/activate`);
      return id;
    },
    onSuccess: (id) => {
      void client.invalidateQueries({ queryKey: ['contracts'] });
      void client.invalidateQueries({ queryKey: ['contract', id] });
      void client.invalidateQueries({ queryKey: ['units'] });
      navigate(`/contracts/${id}`, { replace: true });
    },
    onError: showFailure,
    meta: { silent: true },
  });

  const next = () => {
    setProblem(null);
    if (step === 0) {
      const bad: Errors = {};
      if (!values.unit_id) bad.unit_id = t('fieldRequired');
      if (!values.renter_id) bad.renter_id = t('fieldRequired');
      setErrors(bad);
      if (Object.keys(bad).length === 0) setStep(1);
      return;
    }
    const [body, bad] = termsBody();
    const [, badOpening] = openingBody();
    const found = { ...bad, ...badOpening };
    show(found);
    if (Object.keys(found).length === 0) check.mutate(body);
  };

  const chosen = { unit: values.unit_id, renter: values.renter_id };
  // Empty units first: they are what a new contract is usually for.
  const pickable = [...(units.data?.data ?? [])].sort((a, b) => Number(b.status === 'available') - Number(a.status === 'available'));
  const unitName = units.data?.data.find((unit) => unit.id === values.unit_id)?.name ?? contract?.unit?.name ?? '—';
  const renterName =
    renters.data?.data.find((renter) => renter.id === values.renter_id)?.full_name ?? contract?.renter?.name ?? '—';
  const field = (name: string, label: string, control: ReactNode, hint?: string, after?: ReactNode) => (
    <div>
      <Label htmlFor={`contract-${name}`}>{label}</Label>
      {control}
      {hint ? <p className="mt-1 text-xs text-slate-500">{hint}</p> : null}
      <FieldError id={`contract-${name}-error`} message={errors[name]} />
      {after}
    </div>
  );
  const aria = (name: string) => ({
    id: `contract-${name}`,
    'aria-invalid': errors[name] ? true : undefined,
    'aria-describedby': errors[name] ? `contract-${name}-error` : undefined,
  });
  const text = (name: keyof Terms, type = 'text', inputMode?: 'decimal' | 'numeric') => (
    <Input
      type={type}
      inputMode={inputMode}
      dir={type === 'date' || inputMode ? 'ltr' : undefined}
      value={values[name]}
      onChange={(event) => set(name, event.target.value as never)}
      {...aria(name)}
    />
  );

  return (
    <section className="flex flex-col gap-4">
      <PageHeader
        title={contract ? t('editContract') : t('newContract')}
        back={contract ? { to: `/contracts/${contract.id}`, label: t('back') } : { to: '/contracts', label: t('contracts') }}
      />
      <ol className="grid grid-cols-3 gap-2 text-xs sm:text-sm" aria-label={t('contractSteps')}>
        {STEPS.map((key, index) => (
          <li
            key={key}
            aria-current={index === step ? 'step' : undefined}
            className={cn('border-t-4 pt-2', index <= step ? 'border-brand-700' : 'border-slate-200', index === step ? 'font-bold text-brand-900' : 'text-slate-600')}
          >
            {index + 1}. {t(key)}
          </li>
        ))}
      </ol>

      <Card className="flex flex-col gap-4">
        <h2 className="text-base font-bold">{t(STEPS[step])}</h2>

        {step === 0 ? (
          <div className="grid gap-4 sm:grid-cols-2">
            {field(
              'unit_id',
              t('contractUnit'),
              <Select value={values.unit_id} onChange={(event) => set('unit_id', event.target.value)} {...aria('unit_id')}>
                <option value="">{t('choose')}</option>
                {pickable.map((unit) => (
                  <option key={unit.id} value={unit.id}>
                    {unit.status === 'available' ? unit.name : `${unit.name} (${t(statusLabels[unit.status])})`}
                  </option>
                ))}
              </Select>,
              undefined,
              canAddUnit ? <AddLink to={addForContract('/units/new', chosen)} label={t('addUnit')} /> : null,
            )}
            {field(
              'renter_id',
              t('contractRenter'),
              <Select value={values.renter_id} onChange={(event) => set('renter_id', event.target.value)} {...aria('renter_id')}>
                <option value="">{t('choose')}</option>
                {(renters.data?.data ?? []).map((renter) => (
                  <option key={renter.id} value={renter.id}>
                    {renter.full_name}
                  </option>
                ))}
              </Select>,
              undefined,
              canAddRenter ? <AddLink to={addForContract('/renters/new', chosen)} label={t('addRenter')} /> : null,
            )}
          </div>
        ) : null}

        {step === 1 ? (
          <>
            <div className="grid gap-4 sm:grid-cols-2">
              {field(
                'start_date',
                t('contractStart'),
                <Input type="date" dir="ltr" value={values.start_date} onChange={(event) => setStart(event.target.value)} {...aria('start_date')} />,
              )}
              {field('end_date', t('contractEnd'), text('end_date', 'date'), t('contractEndHint'))}
              {field('rent', `${t('contractRent')} (${currencyName(currency, locale)})`, text('rent', 'text', 'decimal'))}
              {field(
                'frequency',
                t('contractFrequency'),
                <Select value={values.frequency} onChange={(event) => set('frequency', event.target.value)} {...aria('frequency')}>
                  {FREQUENCIES.map((value) => (
                    <option key={value} value={value}>
                      {t(frequencyLabels[value])}
                    </option>
                  ))}
                </Select>,
              )}
              {field('deposit', `${t('contractDeposit')} (${currencyName(currency, locale)})`, text('deposit', 'text', 'decimal'))}
            </div>
            <Disclosure id="contract-extras" title={t('contractExtras')} hint={t('contractExtrasHint')} open={extras} onToggle={setExtras}>
              <div className="grid gap-4 sm:grid-cols-2">
              {field('due_day', t('contractDueDay'), text('due_day', 'text', 'numeric'), t('contractDueDayHint'))}
              {field('grace_days', t('contractGraceDays'), text('grace_days', 'text', 'numeric'), t('contractGraceDaysHint'))}
              {field(
                'late_fee_type',
                t('contractLateFee'),
                <Select
                  value={values.late_fee_type}
                  onChange={(event) => set('late_fee_type', event.target.value as LateFeeType)}
                  {...aria('late_fee_type')}
                >
                  {LATE_FEE_TYPES.map((value) => (
                    <option key={value} value={value}>
                      {t(lateFeeLabels[value])}
                    </option>
                  ))}
                </Select>,
              )}
              {values.late_fee_type !== 'none'
                ? field(
                    'late_fee_value',
                    values.late_fee_type === 'percent' ? t('contractLateFeePercent') : `${t('contractLateFeeAmount')} (${currencyName(currency, locale)})`,
                    text('late_fee_value', 'text', 'decimal'),
                  )
                : null}
              {field(
                'increase_type',
                t('contractIncrease'),
                <Select
                  value={values.increase_type}
                  onChange={(event) => set('increase_type', event.target.value as IncreaseType)}
                  {...aria('increase_type')}
                >
                  {INCREASE_TYPES.map((value) => (
                    <option key={value} value={value}>
                      {t(lateFeeLabels[value])}
                    </option>
                  ))}
                </Select>,
                t('contractIncreaseHint'),
              )}
              {values.increase_type !== 'none'
                ? field(
                    'increase_value',
                    values.increase_type === 'percent' ? t('contractIncreasePercent') : `${t('contractIncreaseAmount')} (${currencyName(currency, locale)})`,
                    text('increase_value', 'text', 'decimal'),
                  )
                : null}
              <div className="sm:col-span-2">
                {field(
                  'terms',
                  t('contractTermsText'),
                  <Textarea
                    rows={3}
                    maxLength={10000}
                    value={values.terms}
                    onChange={(event) => set('terms', event.target.value)}
                    {...aria('terms')}
                  />,
                )}
              </div>
              </div>
            </Disclosure>
            <Disclosure id="contract-earlier" title={t('contractEarlier')} hint={t('contractEarlierHint')} open={earlier} onToggle={setEarlier}>
              <div className="grid gap-4 sm:grid-cols-2">
              {field(
                'tracking_start_date',
                t('contractTrackingStart'),
                text('tracking_start_date', 'date'),
                t('contractTrackingStartHint'),
              )}
              </div>
              <p className="text-sm text-slate-600">{t('openingBalanceHint')}</p>
            <h3 className="font-bold">{t('openingArrears')}</h3>
            {opening.arrears.map((line, index) => (
              <fieldset key={index} className="grid gap-3 rounded-lg border border-slate-200 p-3 sm:grid-cols-[2fr_1fr_1fr_auto]">
                <legend className="sr-only">
                  {t('openingArrear')} {index + 1}
                </legend>
                {(['description', 'due_date', 'amount'] as const).map((name) => {
                  const key = `opening_balance.arrears.${index}.${name}`;
                  return (
                    <div key={name}>
                      <Label htmlFor={`arrear-${index}-${name}`}>
                        {t(name === 'description' ? 'openingDescription' : name === 'due_date' ? 'dueDate' : 'amount')}
                      </Label>
                      <Input
                        id={`arrear-${index}-${name}`}
                        type={name === 'due_date' ? 'date' : 'text'}
                        inputMode={name === 'amount' ? 'decimal' : undefined}
                        dir={name === 'description' ? undefined : 'ltr'}
                        value={line[name]}
                        aria-invalid={errors[key] ? true : undefined}
                        onChange={(event) =>
                          setOpening((current) => ({
                            ...current,
                            arrears: current.arrears.map((item, at) => (at === index ? { ...item, [name]: event.target.value } : item)),
                          }))
                        }
                      />
                      <FieldError id={`arrear-${index}-${name}-error`} message={errors[key]} />
                    </div>
                  );
                })}
                <Button
                  type="button"
                  variant="outline"
                  className="self-end"
                  aria-label={t('remove')}
                  onClick={() => setOpening((current) => ({ ...current, arrears: current.arrears.filter((_, at) => at !== index) }))}
                >
                  <Trash2 className="size-4" aria-hidden />
                </Button>
              </fieldset>
            ))}
            <Button
              type="button"
              variant="outline"
              className="self-start"
              onClick={() =>
                setOpening((current) => ({ ...current, arrears: [...current.arrears, { description: '', due_date: '', amount: '' }] }))
              }
            >
              <Plus className="size-4" aria-hidden />
              {t('addArrear')}
            </Button>
            <FieldError id="opening-arrears-error" message={errors['opening_balance.arrears']} />
            <div className="grid gap-4 sm:grid-cols-2">
              {(['deposit_held', 'credit'] as const).map((name) => (
                <div key={name}>
                  <Label htmlFor={`opening-${name}`}>
                    {t(name === 'deposit_held' ? 'openingDepositHeld' : 'openingCredit')} ({currencyName(currency, locale)})
                  </Label>
                  <Input
                    id={`opening-${name}`}
                    inputMode="decimal"
                    dir="ltr"
                    value={opening[name]}
                    aria-invalid={errors[`opening_balance.${name}`] ? true : undefined}
                    onChange={(event) => setOpening((current) => ({ ...current, [name]: event.target.value }))}
                  />
                  <FieldError id={`opening-${name}-error`} message={errors[`opening_balance.${name}`]} />
                </div>
              ))}
            </div>
            </Disclosure>
          </>
        ) : null}

        {step === 2 ? (
          <>
          <dl className="grid grid-cols-2 gap-x-4 gap-y-4 text-sm sm:grid-cols-2">
            <Fact label={t('contractUnit')} value={unitName} />
            <Fact label={t('contractRenter')} value={renterName} />
            <Fact
              label={t('contractPeriod')}
              value={values.start_date && values.end_date ? `${formatDate(values.start_date, locale)} – ${formatDate(values.end_date, locale)}` : '—'}
            />
            <Fact
              label={t('contractRent')}
              value={`${formatMoney(money(values.rent), locale)} · ${t(frequencyLabels[Number(values.frequency)])}`}
            />
            <Fact label={t('contractDeposit')} value={values.deposit ? formatMoney(money(values.deposit), locale) : '—'} />
            <Fact
              label={t('openingBalance')}
              value={openingBody()[2] ? t('none') : `${opening.arrears.length} ${t('openingArrears')}`}
            />
          </dl>
          {preview ? <SchedulePreview lines={preview} /> : null}
          </>
        ) : null}

        {problem ? <Problem>{problem}</Problem> : null}

        <div className="flex flex-wrap gap-2">
          {step > 0 ? (
            <Button type="button" variant="outline" onClick={() => setStep(step - 1)}>
              <ArrowLeft className="size-4 rtl:-scale-x-100" aria-hidden />
              {t('back')}
            </Button>
          ) : (
            <Button type="button" variant="outline" onClick={() => navigate(contract ? `/contracts/${contract.id}` : '/contracts')}>
              {t('cancel')}
            </Button>
          )}
          {step < STEPS.length - 1 ? (
            <Button type="button" onClick={next} disabled={check.isPending}>
              {step === 1 ? t('contractToReview') : t('next')}
              <ArrowRight className="size-4 rtl:-scale-x-100" aria-hidden />
            </Button>
          ) : (
            <>
              <Button type="button" variant="outline" onClick={() => save.mutate(false)} disabled={save.isPending}>
                <Save className="size-4" aria-hidden />
                {t('saveDraft')}
              </Button>
              <Button type="button" onClick={() => save.mutate(true)} disabled={save.isPending}>
                <CalendarCheck className="size-4" aria-hidden />
                {t('saveAndActivate')}
              </Button>
            </>
          )}
        </div>
      </Card>
    </section>
  );
}

/** Beside a picker: add what is missing and come back with it chosen. */
function AddLink({ to, label }: { to: string; label: string }) {
  return (
    <Link to={to} className="mt-1 inline-flex min-h-11 items-center gap-1.5 text-sm font-bold text-brand-800 hover:underline">
      <Plus className="size-4" aria-hidden />
      {label}
    </Link>
  );
}

function Fact({ label, value }: { label: string; value: string }) {
  return (
    <div>
      <dt className="text-xs text-slate-600">{label}</dt>
      <dd className="font-medium">{value}</dd>
    </div>
  );
}

/** The charges the server calculated for these terms; nothing is stored yet. */
export function SchedulePreview({ lines }: { lines: ChargeLine[] }) {
  const { t, locale } = useI18n();
  return (
    <div className="overflow-x-auto">
      <table className="rm-table">
        <caption>{t('schedulePreview')}</caption>
        <thead>
          <tr>
            <th>{t('chargeType')}</th>
            <th>{t('period')}</th>
            <th>{t('dueDate')}</th>
            <th data-end>{t('amount')}</th>
          </tr>
        </thead>
        <tbody>
          {lines.map((line, index) => (
            <tr key={index}>
              <td data-slot="title">{t(chargeTypeLabels[line.type] ?? 'chargeOther')}</td>
              <td data-slot="skip">
                {line.period_start && line.period_end
                  ? `${formatDate(line.period_start, locale)} – ${formatDate(line.period_end, locale)}`
                  : '—'}
              </td>
              <td>{formatDate(line.due_date, locale)}</td>
              <td data-end data-slot="value">{formatMoney(line.amount, locale)}</td>
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
}

/** /contracts/:id/edit: only a draft opens in the wizard. */
export function EditContractPage() {
  const { id = '' } = useParams();
  const { t } = useI18n();
  const contract = useQuery({
    queryKey: ['contract', id],
    queryFn: () => api<ContractDetail>('GET', `contracts/${id}`),
    retry: false,
    meta: { silent: true },
  });
  if (contract.error instanceof ApiError && contract.error.status === 404) return <NotFound />;
  if (!contract.data) return <p className="text-sm text-slate-600">{t('loading')}</p>;
  if (contract.data.status !== 'draft') return <NotFound />;
  return <ContractWizard contract={contract.data} />;
}
