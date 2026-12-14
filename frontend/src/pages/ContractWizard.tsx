import { useState, type ReactNode } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useNavigate, useParams, useSearchParams } from 'react-router-dom';
import { ArrowLeft, ArrowRight, CalendarCheck, Plus, Save, Trash2 } from 'lucide-react';
import { api, apiOnce, apiPage, ApiError } from '../api';
import { Button } from '../components/ui/button';
import { Card } from '../components/ui/card';
import { Input } from '../components/ui/input';
import { Label } from '../components/ui/label';
import { Select } from '../components/ui/select';
import {
  chargeTypeLabels,
  formatDate,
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
import { messageOf } from '../lib/errors';
import { FieldError, fieldErrors } from '../lib/fields';
import { useMe } from '../me';
import type { Renter } from '../renters';
import type { Unit } from '../units';
import { NotFound } from './Screens';

const STEPS: MessageKey[] = [
  'contractStepParties',
  'contractStepTerms',
  'contractStepOpening',
  'contractStepDocuments',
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
  if (field === 'unit_id' || field === 'renter_id') return 0;
  return field.startsWith('opening_balance') ? 2 : 1;
}

/** New contract, or a draft to edit (PLAN T4.6): parties → terms and preview → opening balance → documents → review. */
export function ContractWizard({ contract }: { contract?: ContractDetail }) {
  const { t, locale } = useI18n();
  const navigate = useNavigate();
  const client = useQueryClient();
  const [params] = useSearchParams();
  const currency = useMe().data?.current?.currency ?? 'EGP';
  const [initialTerms, initialOpening] = contract
    ? fromContract(contract)
    : [{ ...EMPTY, unit_id: params.get('unit') ?? '' }, { arrears: [], deposit_held: '', credit: '' }];
  const [step, setStep] = useState(0);
  const [values, setValues] = useState<Terms>(initialTerms);
  const [opening, setOpening] = useState<Opening>(initialOpening);
  const [errors, setErrors] = useState<Errors>({});
  const [problem, setProblem] = useState<string | null>(null);
  const [preview, setPreview] = useState<ChargeLine[] | null>(null);
  const [savedId, setSavedId] = useState<string | null>(contract?.id ?? null);

  const units = useQuery({ queryKey: ['units', 'picker'], queryFn: () => apiPage<Unit>('units?per_page=100') });
  const renters = useQuery({ queryKey: ['renters', 'picker'], queryFn: () => apiPage<Renter>('renters?per_page=100') });

  const money = (text: string) => ({ amount: toMinor(text) ?? -1, currency });
  const set = <K extends keyof Terms>(field: K, value: Terms[K]) => {
    setValues((current) => ({ ...current, [field]: value }));
    setPreview(null);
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
      setErrors(fields);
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
    if (step === 1) {
      const [body, bad] = termsBody();
      setErrors(bad);
      if (Object.keys(bad).length > 0) return;
      if (preview === null) {
        check.mutate(body);
        return;
      }
      setStep(2);
      return;
    }
    if (step === 2) {
      const [, bad] = openingBody();
      setErrors(bad);
      if (Object.keys(bad).length === 0) setStep(3);
      return;
    }
    setStep(step + 1);
  };

  const unitName = units.data?.data.find((unit) => unit.id === values.unit_id)?.name ?? contract?.unit?.name ?? '—';
  const renterName =
    renters.data?.data.find((renter) => renter.id === values.renter_id)?.full_name ?? contract?.renter?.name ?? '—';
  const field = (name: string, label: string, control: ReactNode, hint?: string) => (
    <div>
      <Label htmlFor={`contract-${name}`}>{label}</Label>
      {control}
      {hint ? <p className="mt-1 text-xs text-slate-500">{hint}</p> : null}
      <FieldError id={`contract-${name}-error`} message={errors[name]} />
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
      <h1 className="text-2xl font-bold">{contract ? t('editContract') : t('newContract')}</h1>
      <ol className="flex flex-wrap gap-2 text-sm" aria-label={t('contractSteps')}>
        {STEPS.map((key, index) => (
          <li
            key={key}
            aria-current={index === step ? 'step' : undefined}
            className={`rounded-full px-3 py-1 ${index === step ? 'bg-teal-700 text-white' : index < step ? 'bg-teal-50 text-teal-800' : 'bg-slate-100 text-slate-600'}`}
          >
            {index + 1}. {t(key)}
          </li>
        ))}
      </ol>

      <Card className="flex flex-col gap-4">
        <h2 className="text-lg font-bold">{t(STEPS[step])}</h2>

        {step === 0 ? (
          <div className="grid gap-4 sm:grid-cols-2">
            {field(
              'unit_id',
              t('contractUnit'),
              <Select value={values.unit_id} onChange={(event) => set('unit_id', event.target.value)} {...aria('unit_id')}>
                <option value="">{t('choose')}</option>
                {(units.data?.data ?? []).map((unit) => (
                  <option key={unit.id} value={unit.id}>
                    {unit.name}
                  </option>
                ))}
              </Select>,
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
            )}
          </div>
        ) : null}

        {step === 1 ? (
          <>
            <div className="grid gap-4 sm:grid-cols-2">
              {field('start_date', t('contractStart'), text('start_date', 'date'))}
              {field('end_date', t('contractEnd'), text('end_date', 'date'))}
              {field('rent', `${t('contractRent')} (${currency})`, text('rent', 'text', 'decimal'))}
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
              {field('due_day', t('contractDueDay'), text('due_day', 'text', 'numeric'), t('contractDueDayHint'))}
              {field('grace_days', t('contractGraceDays'), text('grace_days', 'text', 'numeric'), t('contractGraceDaysHint'))}
              {field('deposit', `${t('contractDeposit')} (${currency})`, text('deposit', 'text', 'decimal'))}
              {field(
                'tracking_start_date',
                t('contractTrackingStart'),
                text('tracking_start_date', 'date'),
                t('contractTrackingStartHint'),
              )}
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
                    values.late_fee_type === 'percent' ? t('contractLateFeePercent') : `${t('contractLateFeeAmount')} (${currency})`,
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
                    values.increase_type === 'percent' ? t('contractIncreasePercent') : `${t('contractIncreaseAmount')} (${currency})`,
                    text('increase_value', 'text', 'decimal'),
                  )
                : null}
              <div className="sm:col-span-2">
                {field(
                  'terms',
                  t('contractTermsText'),
                  <textarea
                    rows={3}
                    maxLength={10000}
                    value={values.terms}
                    onChange={(event) => set('terms', event.target.value)}
                    className="w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm"
                    {...aria('terms')}
                  />,
                )}
              </div>
            </div>
            {preview ? <SchedulePreview lines={preview} /> : <p className="text-sm text-slate-600">{t('contractPreviewHint')}</p>}
          </>
        ) : null}

        {step === 2 ? (
          <div className="flex flex-col gap-4">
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
                    {t(name === 'deposit_held' ? 'openingDepositHeld' : 'openingCredit')} ({currency})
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
          </div>
        ) : null}

        {step === 3 ? <p className="text-sm text-slate-600">{t('contractDocumentsLater')}</p> : null}

        {step === 4 ? (
          <dl className="grid gap-4 text-sm sm:grid-cols-2">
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
        ) : null}

        {problem ? <p role="alert" className="rounded-md bg-red-50 px-3 py-2 text-sm text-red-800">{problem}</p> : null}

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
              {step === 1 && preview === null ? t('previewSchedule') : t('next')}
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

function Fact({ label, value }: { label: string; value: string }) {
  return (
    <div>
      <dt className="text-slate-500">{label}</dt>
      <dd className="font-medium">{value}</dd>
    </div>
  );
}

/** The charges the server calculated for these terms; nothing is stored yet. */
export function SchedulePreview({ lines }: { lines: ChargeLine[] }) {
  const { t, locale } = useI18n();
  return (
    <div className="overflow-x-auto">
      <table className="w-full text-sm">
        <caption className="mb-2 text-start font-bold">{t('schedulePreview')}</caption>
        <thead className="text-slate-500">
          <tr>
            <th className="py-1 text-start font-medium">{t('chargeType')}</th>
            <th className="py-1 text-start font-medium">{t('period')}</th>
            <th className="py-1 text-start font-medium">{t('dueDate')}</th>
            <th className="py-1 text-end font-medium">{t('amount')}</th>
          </tr>
        </thead>
        <tbody className="divide-y divide-slate-100">
          {lines.map((line, index) => (
            <tr key={index}>
              <td className="py-1">{t(chargeTypeLabels[line.type] ?? 'chargeOther')}</td>
              <td className="py-1">
                {line.period_start && line.period_end
                  ? `${formatDate(line.period_start, locale)} – ${formatDate(line.period_end, locale)}`
                  : '—'}
              </td>
              <td className="py-1">{formatDate(line.due_date, locale)}</td>
              <td className="py-1 text-end">{formatMoney(line.amount, locale)}</td>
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
