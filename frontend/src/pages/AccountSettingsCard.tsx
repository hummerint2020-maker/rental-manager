import { useEffect, useMemo, useState, type FormEvent, type SelectHTMLAttributes } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Save } from 'lucide-react';
import { api, ApiError } from '../api';
import { Button } from '../components/ui/button';
import { Card } from '../components/ui/card';
import { Input } from '../components/ui/input';
import { Label } from '../components/ui/label';
import { useI18n, type MessageKey } from '../i18n';
import { messageOf } from '../lib/errors';
import { cn } from '../lib/utils';
import { ME_KEY } from '../me';

export type AccountSettings = {
  timezone: string;
  currency: string;
  locale: 'ar' | 'en';
  receipt_prefix: string;
  display_name: string | null;
  rounding_mode: 'half_up' | 'half_even';
  rounding_unit: number;
  default_grace_days: number;
};
type Field = keyof AccountSettings;

/** Mirrors AccountSettings::CURRENCIES and ::ROUNDING_UNITS on the server. */
const CURRENCIES = ['EGP', 'SAR', 'AED', 'QAR', 'USD', 'EUR', 'GBP'];
const ROUNDING_UNITS = [1, 5, 10, 25, 50, 100];
const fieldMessages: Record<string, MessageKey> = {
  required: 'fieldRequired',
  too_long: 'fieldTooLong',
  too_large: 'fieldOutOfRange',
  too_small: 'fieldOutOfRange',
};

function timezones(current: string): string[] {
  const zones = typeof Intl.supportedValuesOf === 'function' ? Intl.supportedValuesOf('timeZone') : [];
  return zones.includes(current) ? zones : [current, ...zones];
}

function Select({ className, ...props }: SelectHTMLAttributes<HTMLSelectElement>) {
  return (
    <select
      className={cn('min-h-10 w-full rounded-md border border-slate-300 bg-white ps-3 pe-8 text-sm', className)}
      {...props}
    />
  );
}

export function AccountSettingsCard() {
  const { t } = useI18n();
  const settings = useQuery({ queryKey: ['settings'], queryFn: () => api<AccountSettings>('GET', 'settings') });
  return (
    <Card className="flex flex-col gap-6">
      <div>
        <h2 className="text-lg font-bold">{t('accountSettingsTitle')}</h2>
        <p className="text-sm text-slate-600">{t('accountSettingsHint')}</p>
      </div>
      {settings.data ? <SettingsForm initial={settings.data} /> : <p className="text-sm text-slate-600">{t('loading')}</p>}
    </Card>
  );
}

function SettingsForm({ initial }: { initial: AccountSettings }) {
  const { t } = useI18n();
  const client = useQueryClient();
  const [values, setValues] = useState<AccountSettings>(initial);
  const [errors, setErrors] = useState<Partial<Record<Field, string>>>({});
  const [problem, setProblem] = useState<string | null>(null);
  const [saved, setSaved] = useState(false);
  useEffect(() => setValues(initial), [initial]);
  const zones = useMemo(() => timezones(values.timezone), [values.timezone]);
  const save = useMutation({
    mutationFn: () => api<AccountSettings>('PUT', 'settings', { ...values, display_name: values.display_name || null }),
    onSuccess: (next) => {
      client.setQueryData(['settings'], next);
      // The account's locale drives the interface language, which /me reports.
      void client.invalidateQueries({ queryKey: ME_KEY });
      setSaved(true);
    },
    onError: (error) => {
      const fields = error instanceof ApiError ? (error.details.fields as Record<string, string> | undefined) : undefined;
      if (fields) {
        setErrors(
          Object.fromEntries(
            Object.entries(fields).map(([field, code]) => [field, t(fieldMessages[code] ?? 'fieldNotAllowed')]),
          ),
        );
      } else {
        setProblem(messageOf(error, t('somethingWrong')));
      }
    },
    meta: { silent: true },
  });
  const set = <K extends Field>(field: K, value: AccountSettings[K]) => {
    setSaved(false);
    setValues((current) => ({ ...current, [field]: value }));
  };
  const submit = (event: FormEvent) => {
    event.preventDefault();
    setErrors({});
    setProblem(null);
    setSaved(false);
    save.mutate();
  };
  const describe = (field: Field) => (errors[field] ? `settings-${field}-error` : undefined);
  const error = (field: Field) =>
    errors[field] ? (
      <p id={`settings-${field}-error`} className="mt-1 text-xs text-red-700">
        {errors[field]}
      </p>
    ) : null;
  const major = (unit: number) => (unit / 100).toFixed(2);

  return (
    <form onSubmit={submit} className="flex flex-col gap-4" noValidate>
      <div className="grid gap-4 sm:grid-cols-2">
        <div className="sm:col-span-2">
          <Label htmlFor="settings-display_name">{t('documentName')}</Label>
          <Input
            id="settings-display_name"
            value={values.display_name ?? ''}
            maxLength={190}
            aria-invalid={errors.display_name ? true : undefined}
            aria-describedby={describe('display_name')}
            onChange={(event) => set('display_name', event.target.value)}
          />
          {error('display_name')}
        </div>
        <div>
          <Label htmlFor="settings-timezone">{t('timezone')}</Label>
          <Select
            id="settings-timezone"
            dir="ltr"
            value={values.timezone}
            aria-invalid={errors.timezone ? true : undefined}
            aria-describedby={describe('timezone')}
            onChange={(event) => set('timezone', event.target.value)}
          >
            {zones.map((zone) => (
              <option key={zone} value={zone}>
                {zone}
              </option>
            ))}
          </Select>
          {error('timezone')}
        </div>
        <div>
          <Label htmlFor="settings-locale">{t('accountLanguage')}</Label>
          <Select id="settings-locale" value={values.locale} onChange={(event) => set('locale', event.target.value as 'ar' | 'en')}>
            <option value="ar">العربية</option>
            <option value="en">English</option>
          </Select>
          {error('locale')}
        </div>
        <div>
          <Label htmlFor="settings-currency">{t('currency')}</Label>
          <Select
            id="settings-currency"
            dir="ltr"
            value={values.currency}
            aria-invalid={errors.currency ? true : undefined}
            aria-describedby={describe('currency')}
            onChange={(event) => set('currency', event.target.value)}
          >
            {(CURRENCIES.includes(values.currency) ? CURRENCIES : [values.currency, ...CURRENCIES]).map((code) => (
              <option key={code} value={code}>
                {code}
              </option>
            ))}
          </Select>
          <p className="mt-1 text-xs text-slate-500">{t('currencyHint')}</p>
          {error('currency')}
        </div>
        <div>
          <Label htmlFor="settings-receipt_prefix">{t('receiptPrefix')}</Label>
          <Input
            id="settings-receipt_prefix"
            dir="ltr"
            value={values.receipt_prefix}
            maxLength={20}
            aria-invalid={errors.receipt_prefix ? true : undefined}
            aria-describedby={describe('receipt_prefix') ?? 'settings-receipt_prefix-hint'}
            onChange={(event) => set('receipt_prefix', event.target.value.toUpperCase())}
          />
          <p id="settings-receipt_prefix-hint" className="mt-1 text-xs text-slate-500">
            {t('receiptPrefixHint')}
          </p>
          {error('receipt_prefix')}
        </div>
        <div>
          <Label htmlFor="settings-rounding_unit">{t('roundingUnit')}</Label>
          <Select
            id="settings-rounding_unit"
            dir="ltr"
            value={values.rounding_unit}
            aria-invalid={errors.rounding_unit ? true : undefined}
            aria-describedby={describe('rounding_unit')}
            onChange={(event) => set('rounding_unit', Number(event.target.value))}
          >
            {(ROUNDING_UNITS.includes(values.rounding_unit) ? ROUNDING_UNITS : [values.rounding_unit, ...ROUNDING_UNITS]).map(
              (unit) => (
                <option key={unit} value={unit}>
                  {major(unit)} {values.currency}
                </option>
              ),
            )}
          </Select>
          {error('rounding_unit')}
        </div>
        <div>
          <Label htmlFor="settings-rounding_mode">{t('roundingMode')}</Label>
          <Select
            id="settings-rounding_mode"
            value={values.rounding_mode}
            onChange={(event) => set('rounding_mode', event.target.value as AccountSettings['rounding_mode'])}
          >
            <option value="half_up">{t('roundingHalfUp')}</option>
            <option value="half_even">{t('roundingHalfEven')}</option>
          </Select>
          {error('rounding_mode')}
        </div>
        <div>
          <Label htmlFor="settings-default_grace_days">{t('graceDays')}</Label>
          <Input
            id="settings-default_grace_days"
            type="number"
            inputMode="numeric"
            min={0}
            max={90}
            dir="ltr"
            value={values.default_grace_days}
            aria-invalid={errors.default_grace_days ? true : undefined}
            aria-describedby={describe('default_grace_days') ?? 'settings-default_grace_days-hint'}
            onChange={(event) => set('default_grace_days', event.target.value === '' ? 0 : Number(event.target.value))}
          />
          <p id="settings-default_grace_days-hint" className="mt-1 text-xs text-slate-500">
            {t('graceDaysHint')}
          </p>
          {error('default_grace_days')}
        </div>
      </div>
      {problem ? <p role="alert" className="rounded-md bg-red-50 px-3 py-2 text-sm text-red-800">{problem}</p> : null}
      <div className="flex items-center gap-3">
        <Button type="submit" disabled={save.isPending}>
          <Save className="size-4" aria-hidden />
          {t('save')}
        </Button>
        {saved ? (
          <p role="status" className="text-sm text-teal-700">
            {t('settingsSaved')}
          </p>
        ) : null}
      </div>
    </form>
  );
}
