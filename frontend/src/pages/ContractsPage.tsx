import { keepPreviousData, useQuery } from '@tanstack/react-query';
import { Link, useSearchParams } from 'react-router-dom';
import { ChevronLeft, ChevronRight, Plus } from 'lucide-react';
import { apiPage } from '../api';
import { Button } from '../components/ui/button';
import { Card } from '../components/ui/card';
import { Label } from '../components/ui/label';
import { Select } from '../components/ui/select';
import { CONTRACT_STATUSES, formatDate, formatMoney, stateLabels, stateTones, type Contract } from '../contracts';
import { useI18n } from '../i18n';
import { useMe } from '../me';

const PER_PAGE = 25;

export function ContractStateBadge({ state }: { state: Contract['state'] }) {
  const { t } = useI18n();
  return <span className={`rounded px-2 py-0.5 text-xs font-medium ${stateTones[state]}`}>{t(stateLabels[state])}</span>;
}

export function ContractsPage() {
  const { t, locale } = useI18n();
  const canManage = useMe().data?.current?.permissions.includes('contracts.manage') ?? false;
  const [params, setParams] = useSearchParams();
  const page = Math.max(1, Number(params.get('page') ?? '1') || 1);
  const query = new URLSearchParams();
  const status = params.get('status');
  if (status) query.set('status', status);
  query.set('page', String(page));
  query.set('per_page', String(PER_PAGE));
  const contracts = useQuery({
    queryKey: ['contracts', query.toString()],
    queryFn: () => apiPage<Contract>(`contracts?${query.toString()}`),
    placeholderData: keepPreviousData,
  });
  const total = contracts.data?.meta.total ?? 0;
  const pages = Math.max(1, Math.ceil(total / PER_PAGE));
  const goTo = (next: URLSearchParams) => setParams(next);

  return (
    <section className="flex flex-col gap-4">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <h1 className="text-2xl font-bold">{t('contracts')}</h1>
        {canManage ? (
          <Button asChild>
            <Link to="/contracts/new">
              <Plus className="size-4" aria-hidden />
              {t('newContract')}
            </Link>
          </Button>
        ) : null}
      </div>

      <Card className="p-4">
        <div className="max-w-xs">
          <Label htmlFor="contracts-status">{t('contractStatus')}</Label>
          <Select
            id="contracts-status"
            value={status ?? ''}
            onChange={(event) => {
              const next = new URLSearchParams();
              if (event.target.value) next.set('status', event.target.value);
              goTo(next);
            }}
          >
            <option value="">{t('allStatuses')}</option>
            {CONTRACT_STATUSES.map((value) => (
              <option key={value} value={value}>
                {t(stateLabels[value])}
              </option>
            ))}
          </Select>
        </div>
      </Card>

      <Card className="p-0">
        {contracts.data && contracts.data.data.length === 0 ? (
          <p className="p-6 text-sm text-slate-600">{t('noContracts')}</p>
        ) : (
          <ul className="divide-y divide-slate-100">
            {(contracts.data?.data ?? []).map((contract) => (
              <li key={contract.id}>
                <Link
                  to={`/contracts/${contract.id}`}
                  className="flex flex-wrap items-center justify-between gap-2 px-4 py-3 hover:bg-slate-50"
                >
                  <span className="flex flex-col">
                    <span className="font-medium">
                      {contract.unit?.name ?? '—'} · {contract.renter?.name ?? '—'}
                    </span>
                    <span className="text-xs text-slate-500">
                      {formatDate(contract.start_date, locale)} – {formatDate(contract.end_date, locale)} ·{' '}
                      {formatMoney(contract.rent, locale)}
                    </span>
                  </span>
                  <ContractStateBadge state={contract.state} />
                </Link>
              </li>
            ))}
          </ul>
        )}
      </Card>

      {pages > 1 ? (
        <nav aria-label={t('pagination')} className="flex items-center justify-between text-sm">
          <Button
            variant="outline"
            disabled={page <= 1}
            onClick={() => goTo(new URLSearchParams({ ...(status ? { status } : {}), page: String(page - 1) }))}
          >
            <ChevronLeft className="size-4 rtl:-scale-x-100" aria-hidden />
            {t('previous')}
          </Button>
          <span>
            {page} / {pages}
          </span>
          <Button
            variant="outline"
            disabled={page >= pages}
            onClick={() => goTo(new URLSearchParams({ ...(status ? { status } : {}), page: String(page + 1) }))}
          >
            {t('next')}
            <ChevronRight className="size-4 rtl:-scale-x-100" aria-hidden />
          </Button>
        </nav>
      ) : null}
    </section>
  );
}
