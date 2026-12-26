import { keepPreviousData, useQuery } from '@tanstack/react-query';
import { Link } from 'react-router-dom';
import { FileText, Plus } from 'lucide-react';
import { apiPage } from '../api';
import { ListBody } from '../components/ListBody';
import { Button } from '../components/ui/button';
import { Filters } from '../components/ui/filters';
import { Label } from '../components/ui/label';
import { Badge, ListRow, PageHeader } from '../components/ui/page';
import { Select } from '../components/ui/select';
import { CONTRACT_STATUSES, formatDate, formatMoney, stateLabels, stateTones, type Contract } from '../contracts';
import { useI18n } from '../i18n';
import { useListParams } from '../lib/list';
import { useMe } from '../me';

export function ContractStateBadge({ state }: { state: Contract['state'] }) {
  const { t } = useI18n();
  return <Badge tone={stateTones[state]}>{t(stateLabels[state])}</Badge>;
}

export function ContractsPage() {
  const { t, locale } = useI18n();
  const canManage = useMe().data?.current?.permissions.includes('contracts.manage') ?? false;
  const list = useListParams(['status']);
  const contracts = useQuery({
    queryKey: ['contracts', list.query],
    queryFn: () => apiPage<Contract>(`contracts?${list.query}`),
    placeholderData: keepPreviousData,
  });
  const add = canManage ? (
    <Button asChild>
      <Link to="/contracts/new">
        <Plus className="size-4" aria-hidden />
        {t('newContract')}
      </Link>
    </Button>
  ) : null;
  const empty = contracts.data?.data.length === 0 && !list.filtered;

  return (
    <section className="flex flex-col gap-4">
      <PageHeader title={t('contracts')}>{empty ? null : add}</PageHeader>
      <Filters active={list.active}>
        <div>
          <Label htmlFor="contracts-status">{t('contractStatus')}</Label>
          <Select id="contracts-status" value={list.get('status')} onChange={(event) => list.set('status', event.target.value)}>
            <option value="">{t('allStatuses')}</option>
            {CONTRACT_STATUSES.map((value) => (
              <option key={value} value={value}>
                {t(stateLabels[value])}
              </option>
            ))}
          </Select>
        </div>
      </Filters>

      <ListBody result={contracts.data} failed={contracts.isError} list={list} empty={{ icon: FileText, title: t('noContracts'), hint: t('noContractsHint'), action: add }}>
        {(contract) => (
          <ListRow
            key={contract.id}
            to={`/contracts/${contract.id}`}
            title={`${contract.unit?.name ?? '—'} · ${contract.renter?.name ?? '—'}`}
            meta={`${formatDate(contract.start_date, locale)} – ${formatDate(contract.end_date, locale)}`}
            value={formatMoney(contract.rent, locale)}
            badge={<ContractStateBadge state={contract.state} />}
          />
        )}
      </ListBody>
    </section>
  );
}
