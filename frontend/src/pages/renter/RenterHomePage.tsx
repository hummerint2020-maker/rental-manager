import { useQuery } from '@tanstack/react-query';
import { Link } from 'react-router-dom';
import { ChevronLeft, CircleCheck, Clock, MessageCircleQuestion, Wallet, Wrench } from 'lucide-react';
import type { ReactNode } from 'react';
import { api, apiPage } from '../../api';
import { Button } from '../../components/ui/button';
import { Card } from '../../components/ui/card';
import { Badge } from '../../components/ui/page';
import { chargeTypeLabels, formatDate, formatMoney, type Contract } from '../../contracts';
import { useI18n } from '../../i18n';
import { daysBetween } from '../../lib/format';
import type { Me } from '../../me';
import { today, type ChargeItem, type ReceiptSummary, type Statement } from '../../payments';
import { useOwnRenter } from '../../portal';
import type { Submission } from '../../submissions';
import { ReceiptPdfButton } from './RenterPaymentsPage';

/** The renter's home (PLAN T6.4): what they owe now, what it is made of, reports waiting, the latest receipt and the contract. */
export function RenterHomePage({ me }: { me: Me }) {
  const { t, locale } = useI18n();
  const permissions = me.current?.permissions ?? [];
  const renter = useOwnRenter();
  const renterId = renter.data?.id;
  const statement = useQuery({
    queryKey: ['statement', renterId, '', today()],
    queryFn: () => api<Statement>('GET', `renters/${renterId}/statement?to=${today()}`),
    enabled: renterId !== undefined,
    meta: { silent: true },
  });
  const charges = useQuery({
    queryKey: ['charges', 'own', 'open'],
    queryFn: () => apiPage<ChargeItem>('charges?status=open&per_page=100'),
    meta: { silent: true },
  });
  const submissions = useQuery({
    queryKey: ['submissions', 'own', 'recent'],
    queryFn: () => apiPage<Submission>('submissions?per_page=50'),
    meta: { silent: true },
  });
  const receipts = useQuery({
    queryKey: ['receipts', 'own', 'latest'],
    queryFn: () => apiPage<ReceiptSummary>('receipts?per_page=1'),
    meta: { silent: true },
  });
  const contracts = useQuery({
    queryKey: ['contracts', 'own'],
    queryFn: () => apiPage<Contract>('contracts?per_page=20'),
    meta: { silent: true },
  });

  const unpaid = [...(charges.data?.data ?? [])]
    .filter((charge) => charge.remaining.amount > 0)
    .sort((a, b) => a.due_date.localeCompare(b.due_date));
  const due = unpaid.filter((charge) => charge.due_date <= today());
  const next = unpaid.find((charge) => charge.due_date > today());
  const open = (submissions.data?.data ?? []).filter(
    (submission) => submission.status === 'pending' || submission.status === 'clarification_requested',
  );
  const asked = open.filter((submission) => submission.status === 'clarification_requested');
  const latest = receipts.data?.data[0];
  const contract =
    (contracts.data?.data ?? []).find((item) => item.status === 'active') ?? (contracts.data?.data ?? [])[0];
  const balance = statement.data?.closing_balance;
  const settled = balance !== undefined && balance.amount <= 0;
  // Counted as the owner's report counts it: from the day the grace period ends.
  const late = (charge: ChargeItem) => daysBetween(charge.due_date, today()) - (contract?.grace_days ?? 0);
  const name = (charge: ChargeItem) => charge.description ?? t(chargeTypeLabels[charge.type] ?? 'chargeOther');

  return (
    <section className="mx-auto flex w-full max-w-md flex-col gap-4">
      <div>
        <h1 className="text-xl font-bold sm:text-2xl">{me.user.display_name}</h1>
        <p className="text-sm text-slate-600">{t('renterWelcome')}</p>
      </div>

      {asked.length > 0 ? (
        <Notice to={`/payments/${asked[0].id}`} icon={<MessageCircleQuestion className="size-5 shrink-0" aria-hidden />} tone="bg-sky-50 text-sky-900">
          {t('clarificationBanner')}
        </Notice>
      ) : open.length > 0 ? (
        <Notice to="/payments" icon={<Clock className="size-5 shrink-0" aria-hidden />} tone="bg-amber-50 text-amber-900">
          {t('pendingBanner')}
        </Notice>
      ) : null}

      <Card className="flex flex-col gap-4">
        <div>
          <p className="text-sm text-slate-600">{t('yourBalance')}</p>
          <p className="text-3xl font-bold tabular-nums" data-testid="balance">
            {balance ? formatMoney(balance, locale) : '—'}
          </p>
          {settled ? (
            <p className="mt-1 flex items-center gap-1.5 text-sm text-emerald-800">
              <CircleCheck className="size-4" aria-hidden />
              {t('nothingDue')}
            </p>
          ) : null}
        </div>
        {due.length > 0 ? (
          <ul className="divide-y divide-slate-100 border-y border-slate-100 text-sm">
            {due.slice(0, 4).map((charge) => (
              <li key={charge.id} className="flex items-center justify-between gap-3 py-2.5">
                <span className="flex flex-col">
                  <span>{name(charge)}</span>
                  <span className="text-xs text-slate-600">{formatDate(charge.due_date, locale)}</span>
                </span>
                <span className="flex items-center gap-2">
                  {late(charge) > 0 ? (
                    <Badge tone="bad">{t('lateDays').replace('{count}', String(late(charge)))}</Badge>
                  ) : (
                    <Badge tone="warn">{t('chargeDueNow')}</Badge>
                  )}
                  <span className="font-bold tabular-nums">{formatMoney(charge.remaining, locale)}</span>
                </span>
              </li>
            ))}
          </ul>
        ) : null}
        <Button asChild>
          <Link to="/pay">
            <Wallet className="size-5" aria-hidden />
            {t('iPaid')}
          </Link>
        </Button>
        {next ? (
          <p className="text-sm text-slate-600">
            {t('nextDue')}: <span className="font-bold text-slate-900">{formatMoney(next.remaining, locale)}</span> · {name(next)} ·{' '}
            {formatDate(next.due_date, locale)}
          </p>
        ) : null}
      </Card>

      <Card className="flex items-center justify-between gap-3 text-sm">
        <div>
          <p className="text-xs text-slate-600">{t('latestReceipt')}</p>
          {latest ? (
            <>
              <p className="font-bold">{formatMoney(latest.amount, locale)}</p>
              <p className="text-xs text-slate-600">
                {formatDate(latest.received_on, locale)} · <bdi dir="ltr">{latest.number}</bdi>
              </p>
            </>
          ) : (
            <p>{t('noReceiptsYet')}</p>
          )}
        </div>
        {latest ? <ReceiptPdfButton receipt={latest} /> : null}
      </Card>

      {contract ? (
        <Card className="text-sm">
          <p className="text-xs text-slate-600">{t('yourContract')}</p>
          <p className="font-bold">{contract.unit?.name ?? '—'}</p>
          <p className="text-slate-600">
            {formatMoney(contract.rent, locale)} · {formatDate(contract.start_date, locale)} – {formatDate(contract.end_date, locale)}
          </p>
        </Card>
      ) : null}

      {permissions.includes('maintenance.create') && contract ? (
        <Button asChild variant="outline">
          <Link to="/maintenance/new">
            <Wrench className="size-5 text-slate-500" aria-hidden />
            {t('reportProblem')}
          </Link>
        </Button>
      ) : null}
    </section>
  );
}

function Notice({ to, icon, tone, children }: { to: string; icon: ReactNode; tone: string; children: ReactNode }) {
  return (
    <Link to={to} role="status" className={`flex min-h-12 items-center gap-3 rounded-xl px-4 py-3 text-sm ${tone}`}>
      {icon}
      <span className="grow">{children}</span>
      <ChevronLeft className="size-4 shrink-0 ltr:-scale-x-100" aria-hidden />
    </Link>
  );
}
