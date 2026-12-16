import { useState, type FormEvent } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Link, useParams } from 'react-router-dom';
import { ArrowLeft, Ban, CheckCheck, Hammer, Send, UserRoundCheck, Wrench } from 'lucide-react';
import { api, apiOnce, ApiError, newKey } from '../api';
import { PhotoGrid, PhotoPicker, type PickedPhoto } from '../components/MaintenancePhotos';
import { Button } from '../components/ui/button';
import { Card } from '../components/ui/card';
import { FormDialog } from '../components/ui/form-dialog';
import { Input } from '../components/ui/input';
import { Label } from '../components/ui/label';
import { Select } from '../components/ui/select';
import { formatMoney, toMinor } from '../contracts';
import { RESPONSIBILITIES, responsibilityLabels, type Responsibility } from '../expenses';
import { useI18n } from '../i18n';
import { messageOf } from '../lib/errors';
import { FieldError, fieldErrors } from '../lib/fields';
import { cn } from '../lib/utils';
import {
  finished,
  formatMoment,
  maintenanceStatusLabels,
  type MaintenanceDetail,
  type MaintenanceUpdate,
} from '../maintenance';
import { useMe } from '../me';
import { today } from '../payments';
import { NotFound } from './Screens';
import { MaintenanceBadge } from './MaintenancePage';

type Step = 'assign' | 'start' | 'resolve' | 'close' | 'cancel';

/**
 * One maintenance request (PLAN T7.3): what was reported, its photos and history, a note with photos, and for staff
 * the next steps: assign, start, resolve (with an optional cost that becomes an expense), close or cancel.
 */
export function MaintenanceDetailPage() {
  const { id = '' } = useParams();
  const { t, locale } = useI18n();
  const client = useQueryClient();
  const current = useMe().data?.current;
  const permissions = current?.permissions ?? [];
  const renter = current?.role === 'renter';
  const canManage = permissions.includes('maintenance.manage');
  const canNote = permissions.includes('maintenance.create');
  const [problem, setProblem] = useState<string | null>(null);
  const request = useQuery({
    queryKey: ['maintenance-request', id],
    queryFn: () => api<MaintenanceDetail>('GET', `maintenance/${id}`),
    retry: false,
    meta: { silent: true },
  });
  const saved = (next: MaintenanceDetail) => {
    client.setQueryData(['maintenance-request', id], next);
    void client.invalidateQueries({ queryKey: ['maintenance'] });
    void client.invalidateQueries({ queryKey: ['expenses'] });
    void client.invalidateQueries({ queryKey: ['charges'] });
    setProblem(null);
  };
  const step = useMutation({
    mutationFn: ({ action, body }: { action: Step; body: Record<string, unknown> }) =>
      apiOnce<MaintenanceDetail>('POST', `maintenance/${id}/${action}`, body, newKey()),
    onSuccess: saved,
    onError: (error) => setProblem(messageOf(error, t('somethingWrong'))),
    meta: { silent: true },
  });

  if (request.error instanceof ApiError && request.error.status === 404) return <NotFound />;
  if (!request.data) {
    return <p className="text-sm text-slate-600">{request.isError ? messageOf(request.error, t('somethingWrong')) : t('loading')}</p>;
  }
  const item = request.data;
  const open = !finished(item.status);

  return (
    <section className={cn('flex flex-col gap-4', renter ? 'mx-auto w-full max-w-md' : 'max-w-3xl')}>
      <Link to="/maintenance" className="flex items-center gap-1 text-sm text-teal-800 hover:underline">
        <ArrowLeft className="size-4 rtl:-scale-x-100" aria-hidden />
        {t('back')}
      </Link>
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div className="flex flex-col gap-1">
          <h1 className="text-2xl font-bold" dir="auto">
            {item.title}
          </h1>
          <p className="text-sm text-slate-600">
            {item.unit?.name ?? '—'} · {formatMoment(item.created_at, locale)} ·{' '}
            {item.reporter_type === 'renter' ? t('reportedByRenter') : t('reportedByStaff')}
          </p>
        </div>
        <MaintenanceBadge status={item.status} />
      </div>

      {canManage && open ? (
        <Steps item={item} pending={step.isPending} onStep={(action, body) => step.mutateAsync({ action, body })} />
      ) : null}

      {problem ? (
        <p role="alert" className="rounded-md bg-red-50 p-3 text-sm text-red-800">
          {problem}
        </p>
      ) : null}

      <Card className="flex flex-col gap-3 p-4">
        {item.assignee ? (
          <p className="text-sm">
            <span className="text-slate-500">{t('assignee')}: </span>
            <span className="font-medium" dir="auto">
              {item.assignee}
            </span>
          </p>
        ) : null}
        {item.description ? (
          <p className="text-sm whitespace-pre-line text-slate-700" dir="auto">
            {item.description}
          </p>
        ) : null}
        <PhotoGrid ids={item.documents.map((document) => document.id)} />
      </Card>

      {item.expense ? (
        <Card className="p-4">
          <h2 className="mb-1 font-semibold">{t('maintenanceExpense')}</h2>
          <p className="text-sm">
            {formatMoney(item.expense.amount, locale)} · {t(responsibilityLabels[item.expense.responsibility])}
          </p>
          {permissions.includes('expenses.view') ? (
            <Link to={`/expenses/${item.expense.id}`} className="mt-1 inline-block text-sm text-teal-800 hover:underline">
              {t('viewExpense')}
            </Link>
          ) : null}
        </Card>
      ) : null}

      <Card className="flex flex-col gap-3 p-4">
        <h2 className="font-semibold">{t('history')}</h2>
        <ol className="flex flex-col gap-3">
          {item.updates.map((update) => (
            <HistoryEntry key={update.id} update={update} />
          ))}
        </ol>
      </Card>

      {canNote && open ? <NoteForm id={id} onSaved={saved} /> : null}
    </section>
  );
}

function HistoryEntry({ update }: { update: MaintenanceUpdate }) {
  const { t, locale } = useI18n();
  const who = update.mine ? t('you') : update.author_type === 'renter' ? t('reportedByRenter') : t('reportedByStaff');
  return (
    <li className="border-s-2 border-slate-200 ps-3">
      <p className="text-xs text-slate-500">
        {who} · {formatMoment(update.created_at, locale)}
      </p>
      {update.to ? (
        <p className="text-sm font-medium">
          {update.from === null ? t('requestCreated') : t(maintenanceStatusLabels[update.to])}
        </p>
      ) : null}
      {update.note ? (
        <p className="text-sm whitespace-pre-line" dir="auto">
          {update.note}
        </p>
      ) : null}
      {update.documents.length > 0 ? (
        <div className="mt-2">
          <PhotoGrid ids={update.documents.map((document) => document.id)} />
        </div>
      ) : null}
    </li>
  );
}

function NoteForm({ id, onSaved }: { id: string; onSaved: (next: MaintenanceDetail) => void }) {
  const { t } = useI18n();
  const [note, setNote] = useState('');
  const [photos, setPhotos] = useState<PickedPhoto[]>([]);
  const [key, setKey] = useState(newKey);
  const [error, setError] = useState<string | null>(null);
  const send = useMutation({
    mutationFn: () =>
      apiOnce<MaintenanceDetail>(
        'POST',
        `maintenance/${id}/updates`,
        { note: note.trim() === '' ? null : note.trim(), photo_ids: photos.map((photo) => photo.id) },
        key,
      ),
    onSuccess: (next) => {
      onSaved(next);
      setNote('');
      setPhotos([]);
      setKey(newKey());
      setError(null);
    },
    onError: (failure) => {
      const fields = fieldErrors(failure, t);
      setError(fields ? (fields.note ?? fields.photo_ids ?? Object.values(fields)[0]) : messageOf(failure, t('somethingWrong')));
    },
    meta: { silent: true },
  });
  const submit = (event: FormEvent) => {
    event.preventDefault();
    if (note.trim() === '' && photos.length === 0) {
      setError(t('noteOrPhotoRequired'));
      return;
    }
    send.mutate();
  };
  return (
    <Card className="p-4">
      <form onSubmit={submit} className="flex flex-col gap-3" noValidate>
        <h2 className="font-semibold">{t('addNote')}</h2>
        <div>
          <Label htmlFor="maintenance-note">{t('noteLabel')}</Label>
          <textarea
            id="maintenance-note"
            dir="auto"
            rows={3}
            maxLength={2000}
            value={note}
            aria-describedby={error ? 'maintenance-note-error' : undefined}
            onChange={(event) => {
              setKey(newKey());
              setNote(event.target.value);
            }}
            className="w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus-visible:outline-2 focus-visible:outline-teal-700"
          />
          <FieldError id="maintenance-note-error" message={error ?? undefined} />
        </div>
        <PhotoPicker
          idPrefix="maintenance-note"
          photos={photos}
          onChange={(next) => {
            setKey(newKey());
            setPhotos(next);
          }}
        />
        <Button type="submit" className="min-h-11 self-start" disabled={send.isPending}>
          <Send className="size-4" aria-hidden />
          {t('sendNote')}
        </Button>
      </form>
    </Card>
  );
}

/** The steps staff can take from the request's status; each asks only what it needs. */
function Steps({
  item,
  pending,
  onStep,
}: {
  item: MaintenanceDetail;
  pending: boolean;
  onStep: (action: Step, body: Record<string, unknown>) => Promise<MaintenanceDetail>;
}) {
  const { t } = useI18n();
  const currency = useMe().data?.current?.currency ?? 'EGP';
  const [dialog, setDialog] = useState<Step | null>(null);
  const [assignee, setAssignee] = useState(item.assignee ?? '');
  const [note, setNote] = useState('');
  const [cost, setCost] = useState('');
  const [who, setWho] = useState<Responsibility>('owner');
  const [spentOn, setSpentOn] = useState(today());
  const [supplier, setSupplier] = useState('');
  const [errors, setErrors] = useState<Record<string, string>>({});
  const openDialog = (step: Step | null) => {
    setErrors({});
    setNote('');
    setDialog(step);
  };
  const run = async (action: Step, body: Record<string, unknown>) => {
    try {
      await onStep(action, body);
      openDialog(null);
    } catch (error) {
      const fields = fieldErrors(error, t);
      if (fields) setErrors(fields);
      else openDialog(null);
    }
  };
  const text = (value: string) => (value.trim() === '' ? null : value.trim());
  const noteField = (required: boolean, label = required ? t('cancelReason') : t('noteOptional')) => (
    <div>
      <Label htmlFor="step-note">{label}</Label>
      <textarea
        id="step-note"
        dir="auto"
        rows={2}
        maxLength={2000}
        value={note}
        aria-invalid={errors.note ? true : undefined}
        aria-describedby={errors.note ? 'step-note-error' : undefined}
        onChange={(event) => setNote(event.target.value)}
        className="w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus-visible:outline-2 focus-visible:outline-teal-700"
      />
      <FieldError id="step-note-error" message={errors.note} />
    </div>
  );
  const status = item.status;

  return (
    <div className="flex flex-wrap gap-2">
      {status === 'open' || status === 'assigned' ? (
        <FormDialog
          trigger={
            <Button variant={status === 'open' ? 'primary' : 'outline'} disabled={pending}>
              <UserRoundCheck className="size-4" aria-hidden />
              {status === 'open' ? t('assignRequest') : t('reassignRequest')}
            </Button>
          }
          title={t('assignRequest')}
          submit={t('save')}
          cancel={t('cancel')}
          open={dialog === 'assign'}
          onOpenChange={(value) => openDialog(value ? 'assign' : null)}
          pending={pending}
          onSubmit={() => void run('assign', { assignee: assignee.trim(), note: text(note) })}
        >
          <div>
            <Label htmlFor="step-assignee">{t('assignee')}</Label>
            <Input
              id="step-assignee"
              dir="auto"
              maxLength={190}
              value={assignee}
              aria-invalid={errors.assignee ? true : undefined}
              aria-describedby={errors.assignee ? 'step-assignee-error' : undefined}
              onChange={(event) => setAssignee(event.target.value)}
            />
            <FieldError id="step-assignee-error" message={errors.assignee} />
          </div>
          {noteField(false)}
        </FormDialog>
      ) : null}
      {status === 'assigned' ? (
        <Button disabled={pending} onClick={() => void run('start', {})}>
          <Hammer className="size-4" aria-hidden />
          {t('startWork')}
        </Button>
      ) : null}
      {status === 'in_progress' ? (
        <FormDialog
          trigger={
            <Button disabled={pending}>
              <Wrench className="size-4" aria-hidden />
              {t('markResolved')}
            </Button>
          }
          title={t('markResolved')}
          description={t('repairCostHint')}
          submit={t('save')}
          cancel={t('cancel')}
          open={dialog === 'resolve'}
          onOpenChange={(value) => {
            if (value) setSupplier(item.assignee ?? '');
            openDialog(value ? 'resolve' : null);
          }}
          pending={pending}
          onSubmit={() => {
            const amount = cost.trim() === '' ? null : toMinor(cost);
            if (cost.trim() !== '' && (amount === null || amount <= 0)) {
              setErrors({ cost: t('fieldInvalid') });
              return;
            }
            void run(
              'resolve',
              amount === null
                ? { note: text(note) }
                : {
                    note: text(note),
                    cost: { amount, currency },
                    responsibility: who,
                    spent_on: spentOn || null,
                    supplier: text(supplier),
                  },
            );
          }}
        >
          {noteField(false)}
          <div>
            <Label htmlFor="step-cost">{t('repairCost')}</Label>
            <Input
              id="step-cost"
              inputMode="decimal"
              dir="ltr"
              value={cost}
              aria-invalid={errors.cost ? true : undefined}
              aria-describedby={errors.cost ? 'step-cost-error' : undefined}
              onChange={(event) => setCost(event.target.value)}
            />
            <FieldError id="step-cost-error" message={errors.cost} />
          </div>
          {cost.trim() !== '' ? (
            <>
              <div>
                <Label htmlFor="step-who">{t('whoPays')}</Label>
                <Select id="step-who" value={who} onChange={(event) => setWho(event.target.value as Responsibility)}>
                  {RESPONSIBILITIES.map((value) => (
                    <option key={value} value={value}>
                      {t(responsibilityLabels[value])}
                    </option>
                  ))}
                </Select>
                <FieldError id="step-who-error" message={errors.responsibility} />
              </div>
              <div>
                <Label htmlFor="step-spent">{t('spentOn')}</Label>
                <Input id="step-spent" type="date" max={today()} value={spentOn} onChange={(event) => setSpentOn(event.target.value)} />
                <FieldError id="step-spent-error" message={errors.spent_on} />
              </div>
              <div>
                <Label htmlFor="step-supplier">{t('supplier')}</Label>
                <Input id="step-supplier" dir="auto" maxLength={190} value={supplier} onChange={(event) => setSupplier(event.target.value)} />
              </div>
            </>
          ) : null}
        </FormDialog>
      ) : null}
      {status === 'resolved' ? (
        <Button disabled={pending} onClick={() => void run('close', {})}>
          <CheckCheck className="size-4" aria-hidden />
          {t('closeRequest')}
        </Button>
      ) : null}
      {status === 'open' || status === 'assigned' ? (
        <FormDialog
          trigger={
            <Button variant="outline" disabled={pending}>
              <Ban className="size-4" aria-hidden />
              {t('cancelRequest')}
            </Button>
          }
          title={t('cancelRequest')}
          submit={t('cancelRequest')}
          cancel={t('back')}
          open={dialog === 'cancel'}
          onOpenChange={(value) => openDialog(value ? 'cancel' : null)}
          pending={pending}
          onSubmit={() => {
            if (note.trim() === '') {
              setErrors({ note: t('fieldRequired') });
              return;
            }
            void run('cancel', { note: note.trim() });
          }}
        >
          {noteField(true)}
        </FormDialog>
      ) : null}
    </div>
  );
}
