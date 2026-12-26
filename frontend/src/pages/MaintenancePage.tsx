import { keepPreviousData, useQuery } from '@tanstack/react-query';
import { Link } from 'react-router-dom';
import { Plus, Wrench } from 'lucide-react';
import { apiPage } from '../api';
import { ListBody } from '../components/ListBody';
import { Button } from '../components/ui/button';
import { Filters } from '../components/ui/filters';
import { Badge, ListRow, PageHeader } from '../components/ui/page';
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
import { useListParams } from '../lib/list';
import { cn } from '../lib/utils';

export function MaintenanceBadge({ status }: { status: MaintenanceStatus }) {
  const { t } = useI18n();
  return <Badge tone={maintenanceStatusTones[status]}>{t(maintenanceStatusLabels[status])}</Badge>;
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
  const list = useListParams(['status', 'unit_id'], renter ? {} : { status: 'active' });
  const units = useQuery({
    queryKey: ['units', 'picker'],
    queryFn: () => apiPage<Unit>('units?per_page=100'),
    enabled: !renter,
  });
  const requests = useQuery({
    queryKey: ['maintenance', list.query],
    queryFn: () => apiPage<MaintenanceSummary>(`maintenance?${list.query}`),
    placeholderData: keepPreviousData,
  });
  const add = canCreate ? (
    <Button asChild>
      <Link to="/maintenance/new">
        <Plus className="size-4" aria-hidden />
        {renter ? t('reportProblem') : t('newMaintenanceRequest')}
      </Link>
    </Button>
  ) : null;
  const empty = requests.data?.data.length === 0 && !list.filtered;

  return (
    <section className={cn('flex flex-col gap-4', renter && 'mx-auto w-full max-w-md')}>
      <PageHeader title={t('maintenance')}>{empty ? null : add}</PageHeader>

      {renter ? null : (
        <Filters active={list.active}>
          <div>
            <Label htmlFor="maintenance-status">{t('requestStatus')}</Label>
            <Select id="maintenance-status" value={list.get('status')} onChange={(event) => list.set('status', event.target.value)}>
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
            <Select id="maintenance-unit" value={list.get('unit_id')} onChange={(event) => list.set('unit_id', event.target.value)}>
              <option value="">{t('allUnits')}</option>
              {(units.data?.data ?? []).map((item) => (
                <option key={item.id} value={item.id}>
                  {item.name}
                </option>
              ))}
            </Select>
          </div>
        </Filters>
      )}

      <ListBody
        result={requests.data}
        failed={requests.isError}
        list={list}
        empty={{ icon: Wrench, title: t('noMaintenanceRequests'), hint: renter ? undefined : t('noMaintenanceHint'), action: add }}
      >
        {(request) => (
          <ListRow
            key={request.id}
            to={`/maintenance/${request.id}`}
            title={<bdi>{request.title}</bdi>}
            meta={`${request.unit?.name ?? '—'} · ${formatMoment(request.created_at, locale)}${request.assignee ? ` · ${request.assignee}` : ''}`}
            badge={<MaintenanceBadge status={request.status} />}
          />
        )}
      </ListBody>
    </section>
  );
}
