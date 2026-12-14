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
import { PARTY_TYPES, partyLabels, type Renter } from '../renters';
import { RenterForm } from './RenterForm';

const PER_PAGE = 25;

export function RentersPage() {
  const { t } = useI18n();
  const canManage = useMe().data?.current?.permissions.includes('renters.manage') ?? false;
  const [params, setParams] = useSearchParams();
  const [search, setSearch] = useState(params.get('q') ?? '');
  const page = Math.max(1, Number(params.get('page') ?? '1') || 1);
  const query = new URLSearchParams();
  for (const key of ['party_type', 'archived', 'q']) {
    const value = params.get(key);
    if (value) query.set(key, value);
  }
  query.set('page', String(page));
  query.set('per_page', String(PER_PAGE));
  const renters = useQuery({
    queryKey: ['renters', query.toString()],
    queryFn: () => apiPage<Renter>(`renters?${query.toString()}`),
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
  const total = renters.data?.meta.total ?? 0;
  const pages = Math.max(1, Math.ceil(total / PER_PAGE));
  const goTo = (target: number) => {
    const next = new URLSearchParams(params);
    next.set('page', String(target));
    setParams(next);
  };

  return (
    <section className="flex flex-col gap-4">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <h1 className="text-2xl font-bold">{t('renters')}</h1>
        {canManage ? (
          <Button asChild>
            <Link to="/renters/new">
              <Plus className="size-4" aria-hidden />
              {t('addRenter')}
            </Link>
          </Button>
        ) : null}
      </div>

      <Card className="flex flex-col gap-4 p-4">
        <div className="grid gap-3 sm:grid-cols-3">
          <form onSubmit={submitSearch} role="search" className="sm:col-span-2">
            <Label htmlFor="renters-search">{t('searchRenters')}</Label>
            <div className="flex gap-2">
              <Input id="renters-search" value={search} onChange={(e) => setSearch(e.target.value)} />
              <Button type="submit" variant="outline" aria-label={t('search')}>
                <Search className="size-4" aria-hidden />
              </Button>
            </div>
          </form>
          <div>
            <Label htmlFor="renters-type">{t('partyType')}</Label>
            <Select id="renters-type" value={params.get('party_type') ?? ''} onChange={(e) => update('party_type', e.target.value)}>
              <option value="">{t('allPartyTypes')}</option>
              {PARTY_TYPES.map((type) => (
                <option key={type} value={type}>
                  {t(partyLabels[type])}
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
          {t('showArchivedRenters')}
        </label>
      </Card>

      <Card className="p-0">
        {renters.data && renters.data.data.length === 0 ? (
          <p className="p-6 text-sm text-slate-600">{t('noRenters')}</p>
        ) : (
          <ul className="divide-y divide-slate-100">
            {(renters.data?.data ?? []).map((renter) => (
              <li key={renter.id}>
                <Link
                  to={`/renters/${renter.id}`}
                  className="flex flex-wrap items-center justify-between gap-2 px-4 py-3 hover:bg-slate-50"
                >
                  <span className="flex flex-col">
                    <span className="font-medium">{renter.full_name}</span>
                    <span className="text-xs text-slate-500">
                      {t(partyLabels[renter.party_type])}
                      {renter.mobile ? (
                        <>
                          {' · '}
                          <span dir="ltr">{renter.mobile}</span>
                        </>
                      ) : null}
                    </span>
                  </span>
                  {renter.archived_at ? (
                    <span className="rounded bg-slate-100 px-2 py-0.5 text-xs text-slate-600">{t('archived')}</span>
                  ) : null}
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

export function NewRenterPage() {
  const { t } = useI18n();
  const navigate = useNavigate();
  return (
    <section className="flex flex-col gap-4">
      <h1 className="text-2xl font-bold">{t('addRenter')}</h1>
      <Card>
        <RenterForm
          onSaved={(renter) => navigate(`/renters/${renter.id}`, { replace: true })}
          onCancel={() => navigate('/renters')}
        />
      </Card>
    </section>
  );
}
