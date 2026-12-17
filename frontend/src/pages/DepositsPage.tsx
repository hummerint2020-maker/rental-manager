import { useState } from 'react';
import { keepPreviousData, useMutation, useQuery } from '@tanstack/react-query';
import { Link, useNavigate, useSearchParams } from 'react-router-dom';
import { ChevronLeft, ChevronRight, PiggyBank } from 'lucide-react';
import { api, apiOnce, apiPage, ApiError } from '../api';
import { Button } from '../components/ui/button';
import { Card } from '../components/ui/card';
import { formatMoney, stateLabels } from '../contracts';
import {
  settlementStatusLabels,
  type ContractDeposit,
  type HeldDeposit,
  type Settlement,
  type SettlementStatus,
} from '../deposits';
import { useI18n } from '../i18n';
import { useMe } from '../me';
import { messageOf } from '../lib/errors';

const PER_PAGE = 25;

export function SettlementBadge({ status }: { status: SettlementStatus }) {
  const { t } = useI18n();
  const tone =
    status === 'finalized'
      ? 'bg-teal-50 text-teal-800'
      : status === 'draft'
        ? 'bg-amber-50 text-amber-800'
        : 'bg-slate-100 text-slate-700';
  return <span className={`rounded px-2 py-0.5 text-xs font-medium ${tone}`}>{t(settlementStatusLabels[status])}</span>;
}

/** Deposits the account still holds, largest first (PLAN T7.1); each opens its contract's settlement. */
export function DepositsPage() {
  const { t, locale } = useI18n();
  const [params, setParams] = useSearchParams();
  const page = Math.max(1, Number(params.get('page') ?? '1') || 1);
  const deposits = useQuery({
    queryKey: ['deposits', page],
    queryFn: () => apiPage<HeldDeposit>(`deposits?page=${page}&per_page=${PER_PAGE}`),
    placeholderData: keepPreviousData,
  });
  const total = deposits.data?.meta.total ?? 0;
  const pages = Math.max(1, Math.ceil(total / PER_PAGE));
  const goTo = (target: number) => setParams(new URLSearchParams({ page: String(target) }));

  return (
    <section className="flex flex-col gap-4">
      <h1 className="text-2xl font-bold">{t('deposits')}</h1>
      <p className="text-sm text-slate-600">{t('depositsHint')}</p>
      <Card className="p-0">
        {deposits.data && deposits.data.data.length === 0 ? (
          <p className="p-6 text-sm text-slate-600">{t('noDeposits')}</p>
        ) : (
          <ul className="divide-y divide-slate-100">
            {(deposits.data?.data ?? []).map((row) =>
              row.contract ? (
                <li key={row.contract.id}>
                  <Link
                    to={row.settlement ? `/deposit-settlements/${row.settlement.id}` : `/contracts/${row.contract.id}`}
                    className="flex flex-wrap items-center justify-between gap-2 px-4 py-3 hover:bg-slate-50"
                  >
                    <span className="flex flex-col">
                      <span className="font-medium">
                        {row.contract.unit_name ?? '—'} · {row.renter?.name ?? '—'}
                      </span>
                      <span className="text-xs text-slate-500">
                        {t(stateLabels[row.contract.status])} · {formatMoney(row.held, locale)}
                      </span>
                    </span>
                    {row.settlement ? <SettlementBadge status={row.settlement.status} /> : null}
                  </Link>
                </li>
              ) : null,
            )}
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

/** On a contract page: what is held for it and the way into its settlement. Only deposits.manage can start one. */
export function DepositCard({ contractId }: { contractId: string }) {
  const { t, locale } = useI18n();
  const navigate = useNavigate();
  const canStart = useMe().data?.current?.permissions.includes('deposits.manage') ?? false;
  const [problem, setProblem] = useState<string | null>(null);
  const deposit = useQuery({
    queryKey: ['deposit', contractId],
    queryFn: () => api<ContractDeposit>('GET', `contracts/${contractId}/deposit`),
    retry: false,
    meta: { silent: true },
  });
  const start = useMutation({
    mutationFn: () => apiOnce<Settlement>('POST', `contracts/${contractId}/deposit-settlement`, {}),
    onSuccess: (settlement) => navigate(`/deposit-settlements/${settlement.id}`),
    onError: (error) => {
      if (error instanceof ApiError && error.code === 'settlement_exists') void deposit.refetch();
      setProblem(messageOf(error, t('somethingWrong')));
    },
    meta: { silent: true },
  });
  if (!deposit.data) return null;
  const data = deposit.data;
  const settled = data.settlement?.status === 'finalized';
  return (
    <Card className="flex flex-col gap-3">
      <div className="flex flex-wrap items-center gap-3">
        <div>
          <h2 className="text-lg font-bold">{t('depositHeld')}</h2>
          <p className="text-2xl font-bold">{formatMoney(data.held, locale)}</p>
        </div>
        <div className="ms-auto flex flex-wrap items-center gap-2">
          {data.settlement ? <SettlementBadge status={data.settlement.status} /> : null}
          {data.settlement ? (
            <Button variant="outline" asChild>
              <Link to={`/deposit-settlements/${data.settlement.id}`}>{t(settled ? 'viewSettlement' : 'continueSettlement')}</Link>
            </Button>
          ) : data.moved_to === null && canStart ? (
            <Button variant="outline" disabled={start.isPending} onClick={() => start.mutate()}>
              <PiggyBank className="size-4" aria-hidden />
              {t('startSettlement')}
            </Button>
          ) : null}
        </div>
      </div>
      {data.moved_to ? (
        <p className="text-sm text-slate-600">
          {t('depositMoved')}{' '}
          <Link className="text-teal-800 hover:underline" to={`/contracts/${data.moved_to.id}`}>
            {t('openRenewedContract')}
          </Link>
        </p>
      ) : null}
      {data.warnings.includes('contract_current') && !settled ? (
        <p className="rounded-md bg-amber-50 px-3 py-2 text-sm text-amber-800">{t('settlementContractCurrent')}</p>
      ) : null}
      {problem ? (
        <p role="alert" className="rounded-md bg-red-50 px-3 py-2 text-sm text-red-800">
          {problem}
        </p>
      ) : null}
    </Card>
  );
}
