import { keepPreviousData, useQuery } from '@tanstack/react-query';
import { Link, useNavigate } from 'react-router-dom';
import { Plus, Users } from 'lucide-react';
import { api, apiPage } from '../api';
import { ListBody } from '../components/ListBody';
import { Button } from '../components/ui/button';
import { Card } from '../components/ui/card';
import { FilterCheck, Filters } from '../components/ui/filters';
import { Label } from '../components/ui/label';
import { Badge, ListRow, PageHeader } from '../components/ui/page';
import { Select } from '../components/ui/select';
import { formatMoney } from '../contracts';
import { useI18n } from '../i18n';
import { useContractReturn } from '../lib/contract-return';
import { useListParams } from '../lib/list';
import { useTenancies } from '../lib/tenancies';
import { useMe } from '../me';
import { PARTY_TYPES, partyLabels, type Renter } from '../renters';
import type { OverdueReport } from '../reports';
import { RenterForm } from './RenterForm';

/** Every overdue charge of the account; undefined for members without reports and until it arrives. */
export function useOverdue(enabled: boolean): OverdueReport | undefined {
  return useQuery({
    queryKey: ['report', 'overdue', ''],
    queryFn: () => api<OverdueReport>('GET', 'reports/overdue'),
    enabled,
    retry: false,
    meta: { silent: true },
  }).data;
}

/** What each renter owes past its due date. */
export function overdueByRenter(report: OverdueReport | undefined): Map<string, number> {
  const sums = new Map<string, number>();
  for (const row of report?.rows ?? []) {
    sums.set(row.renter.id, (sums.get(row.renter.id) ?? 0) + row.remaining.amount);
  }
  return sums;
}

export function RentersPage() {
  const { t, locale } = useI18n();
  const current = useMe().data?.current;
  const permissions = current?.permissions ?? [];
  const currency = current?.currency ?? 'EGP';
  const canManage = permissions.includes('renters.manage');
  const list = useListParams(['party_type', 'archived', 'q']);
  const renters = useQuery({
    queryKey: ['renters', list.query],
    queryFn: () => apiPage<Renter>(`renters?${list.query}`),
    placeholderData: keepPreviousData,
  });
  const tenancies = useTenancies(permissions.includes('contracts.view'));
  const overdue = overdueByRenter(useOverdue(permissions.includes('reports.view')));
  const add = canManage ? (
    <Button asChild>
      <Link to="/renters/new">
        <Plus className="size-4" aria-hidden />
        {t('addRenter')}
      </Link>
    </Button>
  ) : null;
  const empty = renters.data?.data.length === 0 && !list.filtered;

  return (
    <section className="flex flex-col gap-4">
      <PageHeader title={t('renters')}>{empty ? null : add}</PageHeader>
      <Filters
        active={list.active}
        search={{ id: 'renters-search', label: t('searchRenters'), value: list.get('q'), onSearch: (value) => list.set('q', value) }}
      >
        <div>
          <Label htmlFor="renters-type">{t('partyType')}</Label>
          <Select id="renters-type" value={list.get('party_type')} onChange={(event) => list.set('party_type', event.target.value)}>
            <option value="">{t('allPartyTypes')}</option>
            {PARTY_TYPES.map((type) => (
              <option key={type} value={type}>
                {t(partyLabels[type])}
              </option>
            ))}
          </Select>
        </div>
        <FilterCheck checked={list.get('archived') === '1'} onChange={(on) => list.set('archived', on ? '1' : '')}>
          {t('showArchivedRenters')}
        </FilterCheck>
      </Filters>

      <ListBody result={renters.data} failed={renters.isError} list={list} empty={{ icon: Users, title: t('noRenters'), hint: t('noRentersHint'), action: add }}>
        {(renter) => {
          const units = tenancies.ofRenter(renter.id).map((contract) => contract.unit?.name).filter(Boolean);
          const late = overdue.get(renter.id) ?? 0;
          return (
            <ListRow
              key={renter.id}
              to={`/renters/${renter.id}`}
              title={renter.full_name}
              meta={
                <>
                  {units.length > 0 ? <span className="block text-sm text-slate-800">{units.join('، ')}</span> : null}
                  {t(partyLabels[renter.party_type])}
                  {renter.mobile ? (
                    <>
                      {' · '}
                      <span dir="ltr">{renter.mobile}</span>
                    </>
                  ) : null}
                </>
              }
              value={late > 0 ? <span className="text-red-800">{formatMoney({ amount: late, currency }, locale)}</span> : undefined}
              badge={renter.archived_at ? <Badge>{t('archived')}</Badge> : late > 0 ? <Badge tone="bad">{t('late')}</Badge> : undefined}
            />
          );
        }}
      </ListBody>
    </section>
  );
}

export function NewRenterPage() {
  const { t } = useI18n();
  const navigate = useNavigate();
  const contract = useContractReturn();
  return (
    <section className="flex max-w-3xl flex-col gap-4">
      <PageHeader title={t('addRenter')} back={contract ? { to: contract(), label: t('newContract') } : { to: '/renters', label: t('backToRenters') }} />
      <Card>
        <RenterForm
          onSaved={(renter) => navigate(contract ? contract({ renter: renter.id }) : `/renters/${renter.id}`, { replace: true })}
          onCancel={() => navigate(contract ? contract() : '/renters')}
        />
      </Card>
    </section>
  );
}
