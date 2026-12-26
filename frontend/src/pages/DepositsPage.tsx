import { useState } from 'react';
import { keepPreviousData, useMutation, useQuery } from '@tanstack/react-query';
import { Link, useNavigate } from 'react-router-dom';
import { PiggyBank } from 'lucide-react';
import { api, apiOnce, apiPage, ApiError } from '../api';
import { ListBody } from '../components/ListBody';
import { Button } from '../components/ui/button';
import { Card } from '../components/ui/card';
import { Badge, ListRow, PageHeader, Problem } from '../components/ui/page';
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
import { useListParams } from '../lib/list';

export function SettlementBadge({ status }: { status: SettlementStatus }) {
  const { t } = useI18n();
  const tone = status === 'finalized' ? 'good' : status === 'draft' ? 'warn' : 'neutral';
  return <Badge tone={tone}>{t(settlementStatusLabels[status])}</Badge>;
}

/** Deposits the account still holds, largest first (PLAN T7.1); each opens its contract's settlement. */
export function DepositsPage() {
  const { t, locale } = useI18n();
  const list = useListParams([]);
  const deposits = useQuery({
    queryKey: ['deposits', list.query],
    queryFn: () => apiPage<HeldDeposit>(`deposits?${list.query}`),
    placeholderData: keepPreviousData,
  });

  return (
    <section className="flex flex-col gap-4">
      <PageHeader title={t('deposits')} hint={t('depositsHint')} />
      <ListBody result={deposits.data} failed={deposits.isError} list={list} empty={{ icon: PiggyBank, title: t('noDeposits') }}>
        {(row) =>
          row.contract ? (
            <ListRow
              key={row.contract.id}
              to={row.settlement ? `/deposit-settlements/${row.settlement.id}` : `/contracts/${row.contract.id}`}
              title={`${row.contract.unit_name ?? '—'} · ${row.renter?.name ?? '—'}`}
              meta={t(stateLabels[row.contract.status])}
              value={formatMoney(row.held, locale)}
              badge={row.settlement ? <SettlementBadge status={row.settlement.status} /> : undefined}
            />
          ) : null
        }
      </ListBody>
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
          <h2 className="text-base font-bold">{t('depositHeld')}</h2>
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
          <Link className="text-brand-800 hover:underline" to={`/contracts/${data.moved_to.id}`}>
            {t('openRenewedContract')}
          </Link>
        </p>
      ) : null}
      {data.warnings.includes('contract_current') && !settled ? (
        <p className="rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-800">{t('settlementContractCurrent')}</p>
      ) : null}
      {problem ? (
        <Problem>{problem}</Problem>
      ) : null}
    </Card>
  );
}
