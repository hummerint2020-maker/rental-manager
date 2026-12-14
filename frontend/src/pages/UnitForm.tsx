import { useState, type FormEvent } from 'react';
import { useMutation } from '@tanstack/react-query';
import { Save } from 'lucide-react';
import { api } from '../api';
import { Button } from '../components/ui/button';
import { Input } from '../components/ui/input';
import { Label } from '../components/ui/label';
import { Select } from '../components/ui/select';
import { useI18n } from '../i18n';
import { messageOf } from '../lib/errors';
import { FieldError, fieldErrors } from '../lib/fields';
import { typeLabels, UNIT_FLAGS, UNIT_TYPES, statusLabels, type Unit, type UnitFields } from '../units';

const EMPTY: UnitFields = { name: '', type: 'apartment', availability_flag: 'available', address: null, notes: null };

/** Create (no unit) or edit (PATCH only the changed fields) a unit. */
export function UnitForm({ unit, onSaved, onCancel }: { unit?: Unit; onSaved: (unit: Unit) => void; onCancel?: () => void }) {
  const { t } = useI18n();
  const initial: UnitFields = unit
    ? { name: unit.name, type: unit.type, availability_flag: unit.availability_flag, address: unit.address, notes: unit.notes }
    : EMPTY;
  const [values, setValues] = useState<UnitFields>(initial);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [problem, setProblem] = useState<string | null>(null);
  const save = useMutation({
    mutationFn: () => {
      const clean: UnitFields = { ...values, address: values.address?.trim() || null, notes: values.notes?.trim() || null };
      if (!unit) return api<Unit>('POST', 'units', clean);
      const changed = Object.fromEntries(
        (Object.keys(clean) as (keyof UnitFields)[]).filter((key) => clean[key] !== initial[key]).map((key) => [key, clean[key]]),
      );
      return api<Unit>('PATCH', `units/${unit.id}`, changed);
    },
    onSuccess: onSaved,
    onError: (error) => {
      const fields = fieldErrors(error, t);
      if (fields) setErrors(fields);
      else setProblem(messageOf(error, t('somethingWrong')));
    },
    meta: { silent: true },
  });
  const set = <K extends keyof UnitFields>(field: K, value: UnitFields[K]) => setValues((current) => ({ ...current, [field]: value }));
  const submit = (event: FormEvent) => {
    event.preventDefault();
    setErrors({});
    setProblem(null);
    if (values.name.trim() === '') {
      setErrors({ name: t('fieldRequired') });
      return;
    }
    save.mutate();
  };
  const aria = (field: string) => ({
    'aria-invalid': errors[field] ? true : undefined,
    'aria-describedby': errors[field] ? `unit-${field}-error` : undefined,
  });

  return (
    <form onSubmit={submit} className="flex flex-col gap-4" noValidate>
      <div className="grid gap-4 sm:grid-cols-2">
        <div className="sm:col-span-2">
          <Label htmlFor="unit-name">{t('unitName')}</Label>
          <Input id="unit-name" value={values.name} maxLength={190} onChange={(e) => set('name', e.target.value)} {...aria('name')} />
          <FieldError id="unit-name-error" message={errors.name} />
        </div>
        <div>
          <Label htmlFor="unit-type">{t('unitType')}</Label>
          <Select id="unit-type" value={values.type} onChange={(e) => set('type', e.target.value as UnitFields['type'])} {...aria('type')}>
            {UNIT_TYPES.map((type) => (
              <option key={type} value={type}>
                {t(typeLabels[type])}
              </option>
            ))}
          </Select>
          <FieldError id="unit-type-error" message={errors.type} />
        </div>
        <div>
          <Label htmlFor="unit-availability_flag">{t('unitAvailability')}</Label>
          <Select
            id="unit-availability_flag"
            value={values.availability_flag}
            onChange={(e) => set('availability_flag', e.target.value as UnitFields['availability_flag'])}
            {...aria('availability_flag')}
          >
            {UNIT_FLAGS.map((flag) => (
              <option key={flag} value={flag}>
                {t(statusLabels[flag])}
              </option>
            ))}
          </Select>
          <FieldError id="unit-availability_flag-error" message={errors.availability_flag} />
        </div>
        <div className="sm:col-span-2">
          <Label htmlFor="unit-address">{t('unitAddress')}</Label>
          <Input
            id="unit-address"
            value={values.address ?? ''}
            maxLength={500}
            onChange={(e) => set('address', e.target.value)}
            {...aria('address')}
          />
          <FieldError id="unit-address-error" message={errors.address} />
        </div>
        <div className="sm:col-span-2">
          <Label htmlFor="unit-notes">{t('unitNotes')}</Label>
          <textarea
            id="unit-notes"
            rows={3}
            maxLength={2000}
            value={values.notes ?? ''}
            onChange={(e) => set('notes', e.target.value)}
            className="w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm"
            {...aria('notes')}
          />
          <FieldError id="unit-notes-error" message={errors.notes} />
        </div>
      </div>
      {problem ? <p role="alert" className="rounded-md bg-red-50 px-3 py-2 text-sm text-red-800">{problem}</p> : null}
      <div className="flex gap-2">
        <Button type="submit" disabled={save.isPending}>
          <Save className="size-4" aria-hidden />
          {unit ? t('save') : t('addUnit')}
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
