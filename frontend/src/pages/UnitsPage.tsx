import { useState, type FormEvent } from 'react';
import { keepPreviousData, useQuery } from '@tanstack/react-query';
import { Link, useNavigate, useSearchParams } from 'react-router-dom';
import { ChevronLeft, ChevronRight, Plus, Search } from 'lucide-react';
import { apiPage } from '../api';
import { Button } from '../components/ui/button';
import { Card } from '../components/ui/card';
import { Input } from '../components/ui/input';
import { Label } from '../components/ui/label';
import { Select } from '../components/ui/select';
import { useI18n } from '../i18n';
import { useMe } from '../me';
import { statusLabels, statusTones, typeLabels, UNIT_STATUSES, UNIT_TYPES, type Unit } from '../units';
import { UnitForm } from './UnitForm';

const PER_PAGE = 25;

export function StatusBadge({ status }: { status: Unit['status'] }) {
  const { t } = useI18n();
  return <span className={`rounded px-2 py-0.5 text-xs font-medium ${statusTones[status]}`}>{t(statusLabels[status])}</span>;
}

export function UnitsPage() {
  const { t } = useI18n();
  const canManage = useMe().data?.current?.permissions.includes('units.manage') ?? false;
  const [params, setParams] = useSearchParams();
  const [search, setSearch] = useState(params.get('q') ?? '');
  const page = Math.max(1, Number(params.get('page') ?? '1') || 1);
  const query = new URLSearchParams();
  for (const key of ['type', 'status', 'archived', 'q']) {
    const value = params.get(key);
    if (value) query.set(key, value);
  }
  query.set('page', String(page));
  query.set('per_page', String(PER_PAGE));
  const units = useQuery({
    queryKey: ['units', query.toString()],
    queryFn: () => apiPage<Unit>(`units?${query.toString()}`),
    placeholderData: keepPreviousData,
  });
  const update = (key: string, value: string) => {
    const next = new URLSearchParams(params);
    if (value) next.set(key, value);
    else next.delete(key);
    next.delete('page');
    setParams(next);
  };
  const submitSearch = (event: FormEvent) => {
    event.preventDefault();
    update('q', search.trim());
  };
  const total = units.data?.meta.total ?? 0;
  const pages = Math.max(1, Math.ceil(total / PER_PAGE));
  const goTo = (target: number) => {
    const next = new URLSearchParams(params);
    next.set('page', String(target));
    setParams(next);
  };

  return (
    <section className="flex flex-col gap-4">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <h1 className="text-2xl font-bold">{t('units')}</h1>
        {canManage ? (
          <Button asChild>
            <Link to="/units/new">
              <Plus className="size-4" aria-hidden />
              {t('addUnit')}
            </Link>
          </Button>
        ) : null}
      </div>

      <Card className="flex flex-col gap-4 p-4">
        <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
          <form onSubmit={submitSearch} role="search" className="lg:col-span-2">
            <Label htmlFor="units-search">{t('searchUnits')}</Label>
            <div className="flex gap-2">
              <Input id="units-search" value={search} onChange={(e) => setSearch(e.target.value)} />
              <Button type="submit" variant="outline" aria-label={t('search')}>
                <Search className="size-4" aria-hidden />
              </Button>
            </div>
          </form>
          <div>
            <Label htmlFor="units-type">{t('unitType')}</Label>
            <Select id="units-type" value={params.get('type') ?? ''} onChange={(e) => update('type', e.target.value)}>
              <option value="">{t('allTypes')}</option>
              {UNIT_TYPES.map((type) => (
                <option key={type} value={type}>
                  {t(typeLabels[type])}
                </option>
              ))}
            </Select>
          </div>
          <div>
            <Label htmlFor="units-status">{t('unitStatus')}</Label>
            <Select id="units-status" value={params.get('status') ?? ''} onChange={(e) => update('status', e.target.value)}>
              <option value="">{t('allStatuses')}</option>
              {UNIT_STATUSES.map((status) => (
                <option key={status} value={status}>
                  {t(statusLabels[status])}
                </option>
              ))}
            </Select>
          </div>
        </div>
        <label className="flex items-center gap-2 text-sm">
          <input
            type="checkbox"
            checked={params.get('archived') === '1'}
            onChange={(e) => update('archived', e.target.checked ? '1' : '')}
            className="size-4 accent-teal-700"
          />
          {t('showArchived')}
        </label>
      </Card>

      <Card className="p-0">
        {units.data && units.data.data.length === 0 ? (
          <p className="p-6 text-sm text-slate-600">{t('noUnits')}</p>
        ) : (
          <ul className="divide-y divide-slate-100">
            {(units.data?.data ?? []).map((unit) => (
              <li key={unit.id}>
                <Link to={`/units/${unit.id}`} className="flex flex-wrap items-center justify-between gap-2 px-4 py-3 hover:bg-slate-50">
                  <span className="flex flex-col">
                    <span className="font-medium">{unit.name}</span>
                    <span className="text-xs text-slate-500">
                      {t(typeLabels[unit.type])}
                      {unit.address ? ` · ${unit.address}` : ''}
                    </span>
                  </span>
                  {unit.archived_at ? (
                    <span className="rounded bg-slate-100 px-2 py-0.5 text-xs text-slate-600">{t('archived')}</span>
                  ) : (
                    <StatusBadge status={unit.status} />
                  )}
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

export function NewUnitPage() {
  const { t } = useI18n();
  const navigate = useNavigate();
  return (
    <section className="flex flex-col gap-4">
      <h1 className="text-2xl font-bold">{t('addUnit')}</h1>
      <Card>
        <UnitForm onSaved={(unit) => navigate(`/units/${unit.id}`, { replace: true })} onCancel={() => navigate('/units')} />
      </Card>
    </section>
  );
}
