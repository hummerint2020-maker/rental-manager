import { useState } from 'react';
import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Link, useParams } from 'react-router-dom';
import { Archive, ArchiveRestore, ArrowLeft, Pencil, Plus } from 'lucide-react';
import { activityDetail, activityLabels, activityLink, type ActivityEntry } from '../activity';
import { api, apiPage, ApiError } from '../api';
import { formatDate, formatMoney, type Contract } from '../contracts';
import { ContractStateBadge } from './ContractsPage';
import { ConfirmDialog } from '../components/ui/alert-dialog';
import { Button } from '../components/ui/button';
import { Card } from '../components/ui/card';
import { useI18n } from '../i18n';
import { formatMoment } from '../maintenance';
import { useMe } from '../me';
import { UnitStatementCard } from './UnitStatementCard';
import { typeLabels, statusLabels, type Unit } from '../units';
import { NotFound } from './Screens';
import { UnitForm } from './UnitForm';
import { StatusBadge } from './UnitsPage';

export function UnitDetailPage() {
  const { id = '' } = useParams();
  const { t, locale } = useI18n();
  const client = useQueryClient();
  const permissions = useMe().data?.current?.permissions ?? [];
  const canManage = permissions.includes('units.manage');
  const canReport = permissions.includes('reports.view');
  const [editing, setEditing] = useState(false);
  const key = ['unit', id];
  const unit = useQuery({
    queryKey: key,
    queryFn: () => api<Unit>('GET', `units/${id}`),
    retry: false,
    meta: { silent: true },
  });
  const saved = (next: Unit) => {
    client.setQueryData(key, next);
    void client.invalidateQueries({ queryKey: ['units'] });
    setEditing(false);
  };
  const archive = useMutation({ mutationFn: () => api<Unit>('POST', `units/${id}/archive`), onSuccess: saved });
  const restore = useMutation({ mutationFn: () => api<Unit>('POST', `units/${id}/restore`), onSuccess: saved });

  if (unit.error instanceof ApiError && unit.error.status === 404) return <NotFound />;
  if (!unit.data) return <p className="text-sm text-slate-600">{t('loading')}</p>;
  const data = unit.data;
  const date = new Intl.DateTimeFormat(locale === 'ar' ? 'ar-EG' : 'en-GB', { dateStyle: 'medium' });

  return (
    <section className="flex flex-col gap-4">
      <Link to="/units" className="flex items-center gap-1 text-sm text-teal-800 hover:underline">
        <ArrowLeft className="size-4 rtl:-scale-x-100" aria-hidden />
        {t('backToUnits')}
      </Link>
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div className="flex flex-wrap items-center gap-3">
          <h1 className="text-2xl font-bold">{data.name}</h1>
          {data.archived_at ? (
            <span className="rounded bg-slate-100 px-2 py-0.5 text-xs text-slate-600">{t('archived')}</span>
          ) : (
            <StatusBadge status={data.status} />
          )}
        </div>
        {canManage && !editing ? (
          <div className="flex gap-2">
            <Button variant="outline" onClick={() => setEditing(true)}>
              <Pencil className="size-4" aria-hidden />
              {t('edit')}
            </Button>
            {data.archived_at ? (
              <Button variant="outline" onClick={() => restore.mutate()} disabled={restore.isPending}>
                <ArchiveRestore className="size-4" aria-hidden />
                {t('restore')}
              </Button>
            ) : (
              <ConfirmDialog
                trigger={
                  <Button variant="outline">
                    <Archive className="size-4" aria-hidden />
                    {t('archive')}
                  </Button>
                }
                title={t('archiveUnitTitle')}
                description={t('archiveUnitHint')}
                confirm={t('archive')}
                cancel={t('cancel')}
                onConfirm={() => archive.mutate()}
              />
            )}
          </div>
        ) : null}
      </div>

      <Card>
        {editing ? (
          <UnitForm unit={data} onSaved={saved} onCancel={() => setEditing(false)} />
        ) : (
          <>
            <h2 className="mb-4 text-lg font-bold">{t('unitDetails')}</h2>
            <dl className="grid gap-4 text-sm sm:grid-cols-2">
              <div>
                <dt className="text-slate-500">{t('unitType')}</dt>
                <dd className="font-medium">{t(typeLabels[data.type])}</dd>
              </div>
              <div>
                <dt className="text-slate-500">{t('unitAvailability')}</dt>
                <dd className="font-medium">{t(statusLabels[data.availability_flag])}</dd>
              </div>
              <div className="sm:col-span-2">
                <dt className="text-slate-500">{t('unitAddress')}</dt>
                <dd className="font-medium">{data.address ?? '—'}</dd>
              </div>
              <div className="sm:col-span-2">
                <dt className="text-slate-500">{t('unitNotes')}</dt>
                <dd className="whitespace-pre-line">{data.notes ?? '—'}</dd>
              </div>
              <div>
                <dt className="text-slate-500">{t('addedOn')}</dt>
                <dd>{date.format(new Date(data.created_at))}</dd>
              </div>
              {data.archived_at ? (
                <div>
                  <dt className="text-slate-500">{t('archivedOn')}</dt>
                  <dd>{date.format(new Date(data.archived_at))}</dd>
                </div>
              ) : null}
            </dl>
          </>
        )}
      </Card>

      <CurrentContract unitId={data.id} archived={data.archived_at !== null} />

      {canReport ? <UnitStatementCard unitId={data.id} /> : null}

      <UnitTimeline unitId={data.id} />
    </section>
  );
}

/** What happened on the unit, newest first, for staff who may read the timeline (PLAN T8.4). */
function UnitTimeline({ unitId }: { unitId: string }) {
  const { t, locale } = useI18n();
  const canView = useMe().data?.current?.permissions.includes('activity.view') ?? false;
  const [perPage, setPerPage] = useState(10);
  const timeline = useQuery({
    queryKey: ['activity', 'unit', unitId, perPage],
    queryFn: () => apiPage<ActivityEntry>(`activity?scope=unit&id=${unitId}&per_page=${perPage}`),
    enabled: canView,
    placeholderData: keepPreviousData,
    retry: false,
    meta: { silent: true },
  });
  if (!canView) return null;
  const entries = timeline.data?.data ?? [];
  const total = timeline.data?.meta.total ?? 0;
  return (
    <Card>
      <h2 className="mb-2 text-lg font-bold">{t('unitTimeline')}</h2>
      {timeline.isPending ? (
        <p className="text-sm text-slate-600">{t('loading')}</p>
      ) : entries.length === 0 ? (
        <p className="text-sm text-slate-600">{t('unitTimelineEmpty')}</p>
      ) : (
        <ol className="flex flex-col">
          {entries.map((entry) => {
            const label = activityLabels[entry.type];
            const link = activityLink(entry);
            const detail = activityDetail(entry, t, locale);
            const body = (
              <>
                <span className="flex flex-col text-sm">
                  <span className="font-medium">{label ? t(label) : entry.type}</span>
                  {detail ? <span className="text-slate-600">{detail}</span> : null}
                </span>
                <time dateTime={entry.occurred_at} className="text-xs text-slate-500">
                  {formatMoment(entry.occurred_at, locale)}
                </time>
              </>
            );
            return (
              <li key={`${entry.id}-${entry.type}`} className="border-b border-slate-100 last:border-b-0">
                {link ? (
                  <Link to={link} className="flex flex-wrap items-center justify-between gap-2 rounded-lg p-2 hover:bg-slate-50">
                    {body}
                  </Link>
                ) : (
                  <div className="flex flex-wrap items-center justify-between gap-2 p-2">{body}</div>
                )}
              </li>
            );
          })}
        </ol>
      )}
      {entries.length < total && perPage < 100 ? (
        <Button
          variant="outline"
          className="mt-3"
          disabled={timeline.isFetching}
          onClick={() => setPerPage((current) => Math.min(current + 10, 100))}
        >
          {t('activityLoadMore')}
        </Button>
      ) : null}
    </Card>
  );
}

/** The unit's active contract, if any, with a way to start one (PLAN T4.6). */
function CurrentContract({ unitId, archived }: { unitId: string; archived: boolean }) {
  const { t, locale } = useI18n();
  const permissions = useMe().data?.current?.permissions ?? [];
  const canView = permissions.includes('contracts.view');
  const canManage = permissions.includes('contracts.manage');
  const contracts = useQuery({
    queryKey: ['contracts', 'unit', unitId],
    queryFn: () => apiPage<Contract>(`contracts?unit_id=${unitId}&status=active&per_page=1`),
    enabled: canView,
    retry: false,
    meta: { silent: true },
  });
  const current = contracts.data?.data[0];
  return (
    <Card>
      <div className="mb-2 flex flex-wrap items-center justify-between gap-2">
        <h2 className="text-lg font-bold">{t('currentContract')}</h2>
        {canManage && !archived ? (
          <Button variant="outline" asChild>
            <Link to={`/contracts/new?unit=${unitId}`}>
              <Plus className="size-4" aria-hidden />
              {t('newContract')}
            </Link>
          </Button>
        ) : null}
      </div>
      {current ? (
        <Link to={`/contracts/${current.id}`} className="flex flex-wrap items-center justify-between gap-2 rounded-lg p-2 hover:bg-slate-50">
          <span className="flex flex-col text-sm">
            <span className="font-medium">{current.renter?.name ?? '—'}</span>
            <span className="text-slate-500">
              {formatDate(current.start_date, locale)} – {formatDate(current.end_date, locale)} · {formatMoney(current.rent, locale)}
            </span>
          </span>
          <ContractStateBadge state={current.state} />
        </Link>
      ) : (
        <p className="text-sm text-slate-600">{t('noContractYet')}</p>
      )}
    </Card>
  );
}
