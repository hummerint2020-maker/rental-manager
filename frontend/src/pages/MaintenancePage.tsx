import { keepPreviousData, useQuery } from '@tanstack/react-query';
import { Link, useSearchParams } from 'react-router-dom';
import { ChevronLeft, ChevronRight, Plus } from 'lucide-react';
import { apiPage } from '../api';
import { Button } from '../components/ui/button';
import { Card } from '../components/ui/card';
import { Label } from '../components/ui/label';
import { Select } from '../components/ui/select';
import { useI18n } from '../i18n';
import {
  formatMoment,
  MAINTENANCE_STATUSES,
  maintenanceStatusLabels,
  maintenanceStatusTones,
  type MaintenanceStatus,
  type MaintenanceSummary,
} from '../maintenance';
import { useMe } from '../me';
import type { Unit } from '../units';
import { cn } from '../lib/utils';

const PER_PAGE = 25;

export function MaintenanceBadge({ status }: { status: MaintenanceStatus }) {
  const { t } = useI18n();
  return (
    <span className={cn('rounded px-2 py-0.5 text-xs font-medium whitespace-nowrap', maintenanceStatusTones[status])}>
      {t(maintenanceStatusLabels[status])}
    </span>
  );
}

/**
 * Maintenance requests (PLAN T7.3), newest first. Staff filter by status and unit and see open work first; a
 * renter sees the requests they reported.
 */
export function MaintenancePage() {
  const { t, locale } = useI18n();
  const current = useMe().data?.current;
  const renter = current?.role === 'renter';
  const canCreate = (current?.permissions ?? []).includes('maintenance.create');
  const [params, setParams] = useSearchParams();
  const page = Math.max(1, Number(params.get('page') ?? '1') || 1);
  const status = params.get('status') ?? (renter ? '' : 'active');
  const unit = params.get('unit_id') ?? '';
  const query = new URLSearchParams();
  if (status && status !== 'all') query.set('status', status);
  if (unit) query.set('unit_id', unit);
  query.set('page', String(page));
  query.set('per_page', String(PER_PAGE));
  const units = useQuery({
    queryKey: ['units', 'picker'],
    queryFn: () => apiPage<Unit>('units?per_page=100'),
    enabled: !renter,
  });
  const requests = useQuery({
    queryKey: ['maintenance', query.toString()],
    queryFn: () => apiPage<MaintenanceSummary>(`maintenance?${query.toString()}`),
    placeholderData: keepPreviousData,
  });
  const total = requests.data?.meta.total ?? 0;
  const pages = Math.max(1, Math.ceil(total / PER_PAGE));
  const filter = (name: 'status' | 'unit_id', value: string) => {
    const next = new URLSearchParams(params);
    next.delete('page');
    if (value) next.set(name, value);
    else next.delete(name);
    setParams(next);
  };
  const goTo = (target: number) => {
    const next = new URLSearchParams(params);
    next.set('page', String(target));
    setParams(next);
  };

  return (
    <section className={cn('flex flex-col gap-4', renter && 'mx-auto w-full max-w-md')}>
      <div className="flex flex-wrap items-center justify-between gap-3">
        <h1 className="text-2xl font-bold">{t('maintenance')}</h1>
        {canCreate ? (
          <Button asChild>
            <Link to="/maintenance/new">
              <Plus className="size-4" aria-hidden />
              {renter ? t('reportProblem') : t('newMaintenanceRequest')}
            </Link>
          </Button>
        ) : null}
      </div>

      {renter ? null : (
        <Card className="grid gap-4 p-4 sm:grid-cols-2">
          <div>
            <Label htmlFor="maintenance-status">{t('requestStatus')}</Label>
            <Select id="maintenance-status" value={status} onChange={(event) => filter('status', event.target.value)}>
              <option value="active">{t('activeRequests')}</option>
              <option value="all">{t('allStatuses')}</option>
              {MAINTENANCE_STATUSES.map((value) => (
                <option key={value} value={value}>
                  {t(maintenanceStatusLabels[value])}
                </option>
              ))}
            </Select>
          </div>
          <div>
            <Label htmlFor="maintenance-unit">{t('unitLabel')}</Label>
            <Select id="maintenance-unit" value={unit} onChange={(event) => filter('unit_id', event.target.value)}>
              <option value="">{t('allUnits')}</option>
              {(units.data?.data ?? []).map((item) => (
                <option key={item.id} value={item.id}>
                  {item.name}
                </option>
              ))}
            </Select>
          </div>
        </Card>
      )}

      <Card className="p-0">
        {requests.data && requests.data.data.length === 0 ? (
          <p className="p-6 text-sm text-slate-600">{t('noMaintenanceRequests')}</p>
        ) : (
          <ul className="divide-y divide-slate-100">
            {(requests.data?.data ?? []).map((request) => (
              <li key={request.id}>
                <Link
                  to={`/maintenance/${request.id}`}
                  className="flex items-center justify-between gap-2 px-4 py-3 hover:bg-slate-50"
                >
                  <span className="flex min-w-0 flex-col">
                    <span className="truncate font-medium" dir="auto">
                      {request.title}
                    </span>
                    <span className="text-xs text-slate-500">
                      {request.unit?.name ?? '—'} · {formatMoment(request.created_at, locale)}
                      {request.assignee ? ` · ${request.assignee}` : ''}
                    </span>
                  </span>
                  <span className="flex items-center gap-1">
                    <MaintenanceBadge status={request.status} />
                    <ChevronRight className="size-4 text-slate-400 rtl:-scale-x-100" aria-hidden />
                  </span>
                </Link>
              </li>
            ))}
          </ul>
        )}
      </Card>

      {pages > 1 ? (
        <nav aria-label={t('pagination')} className="flex items-center justify-between text-sm">
          <Button variant="outline" disabled={page <= 1} onClick={() => goTo(page - 1)}>
            <ChevronLeft className="size-4 rtl:-scale-x-100" aria-hidden />
            {t('previous')}
          </Button>
          <span>
            {page} / {pages}
          </span>
          <Button variant="outline" disabled={page >= pages} onClick={() => goTo(page + 1)}>
            {t('next')}
            <ChevronRight className="size-4 rtl:-scale-x-100" aria-hidden />
          </Button>
        </nav>
      ) : null}
    </section>
  );
}
