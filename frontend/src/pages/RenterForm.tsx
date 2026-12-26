import { useState, type FormEvent } from 'react';
import { useMutation } from '@tanstack/react-query';
import { Save } from 'lucide-react';
import { api } from '../api';
import { Button } from '../components/ui/button';
import { Disclosure } from '../components/ui/disclosure';
import { Problem } from '../components/ui/page';
import { Input } from '../components/ui/input';
import { Label } from '../components/ui/label';
import { Select } from '../components/ui/select';
import { useI18n } from '../i18n';
import { messageOf } from '../lib/errors';
import { FieldError, fieldErrors } from '../lib/fields';
import { PARTY_TYPES, partyLabels, type EmergencyContact, type Renter, type RenterFields } from '../renters';

type Values = {
  party_type: RenterFields['party_type'];
  full_name: string;
  mobile: string;
  email: string;
  employer: string;
  contact_name: string;
  contact_mobile: string;
  contact_relation: string;
  id_number: string;
};

function initialValues(renter?: Renter): Values {
  return {
    party_type: renter?.party_type ?? 'individual',
    full_name: renter?.full_name ?? '',
    mobile: renter?.mobile ?? '',
    email: renter?.email ?? '',
    employer: renter?.employer ?? '',
    contact_name: renter?.emergency_contact?.name ?? '',
    contact_mobile: renter?.emergency_contact?.mobile ?? '',
    contact_relation: renter?.emergency_contact?.relation ?? '',
    id_number: '',
  };
}

/** The fields behind «بيانات إضافية»; an error in one of them, or a value already there, opens it. */
const EXTRA_ERRORS = ['employer', 'id_number', 'emergency_contact'];

function hasExtras(renter?: Renter): boolean {
  return Boolean(renter?.employer || renter?.id_number_last4 || renter?.emergency_contact);
}

const blank = (value: string) => (value.trim() === '' ? null : value.trim());

function fields(values: Values): RenterFields {
  const contact: EmergencyContact = {
    name: blank(values.contact_name),
    mobile: blank(values.contact_mobile),
    relation: blank(values.contact_relation),
  };
  return {
    party_type: values.party_type,
    full_name: values.full_name.trim(),
    mobile: blank(values.mobile),
    email: blank(values.email),
    employer: blank(values.employer),
    emergency_contact: contact.name || contact.mobile || contact.relation ? contact : null,
  };
}

/** Create (no renter) or edit (PATCH only the changed fields) a renter. An empty id number keeps the stored one. */
export function RenterForm({ renter, onSaved, onCancel }: { renter?: Renter; onSaved: (renter: Renter) => void; onCancel?: () => void }) {
  const { t } = useI18n();
  const initial = initialValues(renter);
  const [values, setValues] = useState<Values>(initial);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [problem, setProblem] = useState<string | null>(null);
  const [extras, setExtras] = useState(() => hasExtras(renter));
  const save = useMutation({
    mutationFn: () => {
      const next = fields(values);
      const idNumber = blank(values.id_number);
      if (!renter) return api<Renter>('POST', 'renters', { ...next, id_number: idNumber });
      const before = fields(initial);
      const changed: Record<string, unknown> = Object.fromEntries(
        (Object.keys(next) as (keyof RenterFields)[])
          .filter((key) => JSON.stringify(next[key]) !== JSON.stringify(before[key]))
          .map((key) => [key, next[key]]),
      );
      if (idNumber !== null) changed.id_number = idNumber;
      return api<Renter>('PATCH', `renters/${renter.id}`, changed);
    },
    onSuccess: onSaved,
    onError: (error) => {
      const found = fieldErrors(error, t);
      if (found) {
        setErrors(found);
        if (Object.keys(found).some((name) => EXTRA_ERRORS.some((extra) => name.startsWith(extra)))) setExtras(true);
      } else setProblem(messageOf(error, t('somethingWrong')));
    },
    meta: { silent: true },
  });
  const set = (field: keyof Values, value: string) => setValues((current) => ({ ...current, [field]: value }));
  const submit = (event: FormEvent) => {
    event.preventDefault();
    setErrors({});
    setProblem(null);
    if (values.full_name.trim() === '') {
      setErrors({ full_name: t('fieldRequired') });
      return;
    }
    save.mutate();
  };
  const aria = (field: string) => ({
    'aria-invalid': errors[field] ? true : undefined,
    'aria-describedby': errors[field] ? `renter-${field.replace('.', '-')}-error` : undefined,
  });
  const text = (field: keyof Values, error: string, label: string, props: { type?: string; dir?: string; maxLength: number }, optional = false) => (
    <div>
      <Label htmlFor={`renter-${field}`} optional={optional}>
        {label}
      </Label>
      <Input
        id={`renter-${field}`}
        value={values[field]}
        onChange={(e) => set(field, e.target.value)}
        {...props}
        {...aria(error)}
      />
      <FieldError id={`renter-${error.replace('.', '-')}-error`} message={errors[error]} />
    </div>
  );

  return (
    <form onSubmit={submit} className="flex flex-col gap-4" noValidate>
      <div className="grid gap-4 sm:grid-cols-2">
        <div className="sm:col-span-2">
          <Label htmlFor="renter-full_name">{t('renterName')}</Label>
          <Input
            id="renter-full_name"
            value={values.full_name}
            maxLength={190}
            onChange={(e) => set('full_name', e.target.value)}
            {...aria('full_name')}
          />
          <FieldError id="renter-full_name-error" message={errors.full_name} />
        </div>
        {text('mobile', 'mobile', t('mobile'), { type: 'tel', dir: 'ltr', maxLength: 32 })}
        {text('email', 'email', t('email'), { type: 'email', dir: 'ltr', maxLength: 190 }, true)}
        <div>
          <Label htmlFor="renter-party_type">{t('partyType')}</Label>
          <Select
            id="renter-party_type"
            value={values.party_type}
            onChange={(e) => set('party_type', e.target.value)}
            {...aria('party_type')}
          >
            {PARTY_TYPES.map((type) => (
              <option key={type} value={type}>
                {t(partyLabels[type])}
              </option>
            ))}
          </Select>
          <FieldError id="renter-party_type-error" message={errors.party_type} />
        </div>
      </div>
      <Disclosure id="renter-extras" title={t('renterExtras')} hint={t('renterExtrasHint')} open={extras} onToggle={setExtras}>
        <div className="grid gap-4 sm:grid-cols-2">
          <div>
            <Label htmlFor="renter-id_number">{t('idNumber')}</Label>
            <Input
              id="renter-id_number"
              value={values.id_number}
              dir="ltr"
              maxLength={64}
              autoComplete="off"
              onChange={(e) => set('id_number', e.target.value)}
              {...aria('id_number')}
            />
            <p className="mt-1 text-xs text-slate-600">{renter?.id_number_last4 ? t('idNumberKeep') : t('idNumberHint')}</p>
            <FieldError id="renter-id_number-error" message={errors.id_number} />
          </div>
          {text('employer', 'employer', t('employer'), { maxLength: 190 })}
        </div>
        <fieldset className="grid gap-4 rounded-md border border-slate-200 p-3 sm:grid-cols-3">
          <legend className="px-1 text-sm font-medium">{t('emergencyContact')}</legend>
          {text('contact_name', 'emergency_contact.name', t('emergencyName'), { maxLength: 190 })}
          {text('contact_mobile', 'emergency_contact.mobile', t('mobile'), { type: 'tel', dir: 'ltr', maxLength: 32 })}
          {text('contact_relation', 'emergency_contact.relation', t('emergencyRelation'), { maxLength: 64 })}
        </fieldset>
      </Disclosure>
      {problem ? <Problem>{problem}</Problem> : null}
      <div className="flex gap-2">
        <Button type="submit" disabled={save.isPending}>
          <Save className="size-4" aria-hidden />
          {renter ? t('save') : t('addRenter')}
        </Button>
        {onCancel ? (
          <Button type="button" variant="outline" onClick={onCancel}>
            {t('cancel')}
          </Button>
        ) : null}
      </div>
    </form>
  );
}
