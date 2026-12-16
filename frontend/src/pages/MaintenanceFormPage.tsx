import { useState, type FormEvent } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Link, useNavigate } from 'react-router-dom';
import { ArrowLeft, Send } from 'lucide-react';
import { api, apiOnce, ApiError, apiPage, newKey } from '../api';
import { PhotoPicker, type PickedPhoto } from '../components/MaintenancePhotos';
import { Button } from '../components/ui/button';
import { Card } from '../components/ui/card';
import { Input } from '../components/ui/input';
import { Label } from '../components/ui/label';
import { Select } from '../components/ui/select';
import { useI18n } from '../i18n';
import { messageOf } from '../lib/errors';
import { FieldError, fieldErrors } from '../lib/fields';
import { cn } from '../lib/utils';
import type { MaintenanceDetail, MaintenanceOptions } from '../maintenance';
import { useMe } from '../me';
import type { Unit } from '../units';

const FIELDS = ['unit_id', 'title', 'description', 'photo_ids'];

/**
 * Report a problem (PLAN T7.3). Staff pick any active unit; a renter reports on the unit they rent, picked for them
 * when they rent one.
 */
export function MaintenanceFormPage() {
  const { t } = useI18n();
  const navigate = useNavigate();
  const client = useQueryClient();
  const renter = useMe().data?.current?.role === 'renter';
  const options = useQuery({
    queryKey: ['maintenance-options'],
    queryFn: () => api<MaintenanceOptions>('GET', 'maintenance-options'),
    enabled: renter,
  });
  const units = useQuery({
    queryKey: ['units', 'picker'],
    queryFn: () => apiPage<Unit>('units?per_page=100'),
    enabled: !renter,
  });
  const choices = renter
    ? (options.data?.units ?? [])
    : (units.data?.data ?? []).filter((unit) => unit.archived_at === null).map((unit) => ({ id: unit.id, name: unit.name }));
  const [unit, setUnit] = useState('');
  const [title, setTitle] = useState('');
  const [description, setDescription] = useState('');
  const [photos, setPhotos] = useState<PickedPhoto[]>([]);
  const [key, setKey] = useState(newKey);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [problem, setProblem] = useState<string | null>(null);
  const changed = () => setKey(newKey());
  const only = renter && choices.length === 1 ? choices[0] : null;

  const save = useMutation({
    mutationFn: () =>
      apiOnce<MaintenanceDetail>(
        'POST',
        'maintenance',
        {
          unit_id: only ? only.id : unit || null,
          title: title.trim(),
          description: description.trim() === '' ? null : description.trim(),
          photo_ids: photos.map((photo) => photo.id),
        },
        key,
      ),
    onSuccess: (request) => {
      client.setQueryData(['maintenance-request', request.id], request);
      void client.invalidateQueries({ queryKey: ['maintenance'] });
      navigate(`/maintenance/${request.id}`);
    },
    onError: (error) => {
      const fields = fieldErrors(error, t);
      if (fields) {
        const raw = error instanceof ApiError ? (error.details.fields as Record<string, string>) : {};
        if (raw.unit_id === 'not_allowed') fields.unit_id = renter ? t('noRentedUnit') : t('unitArchivedHint');
        const other = Object.keys(fields).find((field) => !FIELDS.includes(field));
        if (other) setProblem(fields[other]);
        setErrors(fields);
        return;
      }
      setProblem(messageOf(error, t('somethingWrong')));
    },
    meta: { silent: true },
  });

  const submit = (event: FormEvent) => {
    event.preventDefault();
    setErrors({});
    setProblem(null);
    save.mutate();
  };
  const describe = (field: string) => (errors[field] ? `maintenance-${field}-error` : undefined);

  if (renter && options.isSuccess && choices.length === 0) {
    return (
      <section className="mx-auto flex w-full max-w-md flex-col gap-4">
        <h1 className="text-2xl font-bold">{t('reportProblem')}</h1>
        <Card className="p-4 text-sm text-slate-700">{t('noRentedUnit')}</Card>
      </section>
    );
  }

  return (
    <section className={cn('flex flex-col gap-4', renter ? 'mx-auto w-full max-w-md' : 'max-w-2xl')}>
      <Link to="/maintenance" className="flex items-center gap-1 text-sm text-teal-800 hover:underline">
        <ArrowLeft className="size-4 rtl:-scale-x-100" aria-hidden />
        {t('back')}
      </Link>
      <h1 className="text-2xl font-bold">{renter ? t('reportProblem') : t('newMaintenanceRequest')}</h1>
      <form onSubmit={submit} className="flex flex-col gap-4" noValidate>
        <Card className="flex flex-col gap-4 p-4">
          {only ? (
            <p className="text-sm">
              <span className="text-slate-500">{t('unitLabel')}: </span>
              <span className="font-medium">{only.name}</span>
            </p>
          ) : (
            <div>
              <Label htmlFor="maintenance-unit_id">{t('unitLabel')}</Label>
              <Select
                id="maintenance-unit_id"
                value={unit}
                aria-invalid={errors.unit_id ? true : undefined}
                aria-describedby={describe('unit_id')}
                onChange={(event) => {
                  changed();
                  setUnit(event.target.value);
                }}
              >
                <option value="">{t('chooseUnit')}</option>
                {choices.map((choice) => (
                  <option key={choice.id} value={choice.id}>
                    {choice.name}
                  </option>
                ))}
              </Select>
              <FieldError id="maintenance-unit_id-error" message={errors.unit_id} />
            </div>
          )}
          <div>
            <Label htmlFor="maintenance-title">{t('maintenanceTitle')}</Label>
            <Input
              id="maintenance-title"
              dir="auto"
              maxLength={190}
              value={title}
              aria-invalid={errors.title ? true : undefined}
              aria-describedby={describe('title')}
              onChange={(event) => {
                changed();
                setTitle(event.target.value);
              }}
            />
            <FieldError id="maintenance-title-error" message={errors.title} />
          </div>
          <div>
            <Label htmlFor="maintenance-description">{t('maintenanceDescription')}</Label>
            <textarea
              id="maintenance-description"
              dir="auto"
              rows={4}
              maxLength={4000}
              value={description}
              onChange={(event) => {
                changed();
                setDescription(event.target.value);
              }}
              className="w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus-visible:outline-2 focus-visible:outline-teal-700"
            />
            <FieldError id="maintenance-description-error" message={errors.description} />
          </div>
        </Card>
        <Card className="flex flex-col gap-3 p-4">
          <h2 className="font-bold">{t('maintenancePhotos')}</h2>
          <PhotoPicker
            idPrefix="maintenance-new"
            photos={photos}
            onChange={(next) => {
              changed();
              setPhotos(next);
            }}
          />
          <FieldError id="maintenance-photo_ids-error" message={errors.photo_ids} />
        </Card>
        {problem ? (
          <p role="alert" className="text-sm text-red-700">
            {problem}
          </p>
        ) : null}
        <Button type="submit" className="min-h-11" disabled={save.isPending}>
          <Send className="size-4" aria-hidden />
          {t('sendRequest')}
        </Button>
      </form>
    </section>
  );
}
