import { keepPreviousData, useQuery } from '@tanstack/react-query';
import { Link, useNavigate } from 'react-router-dom';
import { Building2, Plus } from 'lucide-react';
import { apiPage } from '../api';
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
import { statusLabels, statusTones, typeLabels, UNIT_STATUSES, UNIT_TYPES, type Unit } from '../units';
import { ContractStateBadge } from './ContractsPage';
import { UnitForm } from './UnitForm';

export function StatusBadge({ status }: { status: Unit['status'] }) {
  const { t } = useI18n();
  return <Badge tone={statusTones[status]}>{t(statusLabels[status])}</Badge>;
}

export function UnitsPage() {
  const { t, locale } = useI18n();
  const permissions = useMe().data?.current?.permissions ?? [];
  const canManage = permissions.includes('units.manage');
  const list = useListParams(['type', 'status', 'archived', 'q']);
  const units = useQuery({
    queryKey: ['units', list.query],
    queryFn: () => apiPage<Unit>(`units?${list.query}`),
    placeholderData: keepPreviousData,
  });
  const tenancies = useTenancies(permissions.includes('contracts.view'));
  const add = canManage ? (
    <Button asChild>
      <Link to="/units/new">
        <Plus className="size-4" aria-hidden />
        {t('addUnit')}
      </Link>
    </Button>
  ) : null;
  const empty = units.data?.data.length === 0 && !list.filtered;

  return (
    <section className="flex flex-col gap-4">
      <PageHeader title={t('units')}>{empty ? null : add}</PageHeader>
      <Filters active={list.active} search={{ id: 'units-search', label: t('searchUnits'), value: list.get('q'), onSearch: (value) => list.set('q', value) }}>
        <div>
          <Label htmlFor="units-type">{t('unitType')}</Label>
          <Select id="units-type" value={list.get('type')} onChange={(event) => list.set('type', event.target.value)}>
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
          <Select id="units-status" value={list.get('status')} onChange={(event) => list.set('status', event.target.value)}>
            <option value="">{t('allStatuses')}</option>
            {UNIT_STATUSES.map((status) => (
              <option key={status} value={status}>
                {t(statusLabels[status])}
              </option>
            ))}
          </Select>
        </div>
        <FilterCheck checked={list.get('archived') === '1'} onChange={(on) => list.set('archived', on ? '1' : '')}>
          {t('showArchived')}
        </FilterCheck>
      </Filters>

      <ListBody result={units.data} failed={units.isError} list={list} empty={{ icon: Building2, title: t('noUnits'), hint: t('noUnitsHint'), action: add }}>
        {(unit) => {
          const contract = unit.archived_at ? undefined : tenancies.ofUnit(unit.id);
          const place = [t(typeLabels[unit.type]), unit.address].filter(Boolean).join(' · ');
          return (
            <ListRow
              key={unit.id}
              to={`/units/${unit.id}`}
              title={unit.name}
              meta={
                <>
                  {contract?.renter ? <span className="block text-sm text-slate-800">{contract.renter.name}</span> : null}
                  {place}
                </>
              }
              value={contract ? formatMoney(contract.rent, locale) : undefined}
              badge={
                unit.archived_at ? (
                  <Badge>{t('archived')}</Badge>
                ) : contract?.state === 'expired' ? (
                  // The date passed but nobody closed the contract: "available" beside a renter's name would mislead.
                  <ContractStateBadge state={contract.state} />
                ) : (
                  <StatusBadge status={unit.status} />
                )
              }
            />
          );
        }}
      </ListBody>
    </section>
  );
}

export function NewUnitPage() {
  const { t } = useI18n();
  const navigate = useNavigate();
  const contract = useContractReturn();
  return (
    <section className="flex max-w-3xl flex-col gap-4">
      <PageHeader title={t('addUnit')} back={contract ? { to: contract(), label: t('newContract') } : { to: '/units', label: t('backToUnits') }} />
      <Card>
        <UnitForm
          onSaved={(unit) => navigate(contract ? contract({ unit: unit.id }) : `/units/${unit.id}`, { replace: true })}
          onCancel={() => navigate(contract ? contract() : '/units')}
        />
      </Card>
    </section>
  );
}
