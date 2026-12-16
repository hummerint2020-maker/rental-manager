import { useQuery } from '@tanstack/react-query';
import { Link } from 'react-router-dom';
import { CalendarClock, Clock, FileText, ReceiptText, Wallet } from 'lucide-react';
import { api, apiPage } from '../../api';
import { Card } from '../../components/ui/card';
import { chargeTypeLabels, formatDate, formatMoney, type Contract } from '../../contracts';
import { useI18n } from '../../i18n';
import type { Me } from '../../me';
import { today, type ChargeItem, type ReceiptSummary, type Statement } from '../../payments';
import { useOwnRenter } from '../../portal';
import type { Submission } from '../../submissions';
import { ReceiptPdfButton } from './RenterPaymentsPage';

/** The renter's home (PLAN T6.4): what they owe, what is next, reports waiting, the latest receipt and the contract. */
export function RenterHomePage({ me }: { me: Me }) {
  const { t, locale } = useI18n();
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

  const next = [...(charges.data?.data ?? [])]
    .filter((charge) => charge.remaining.amount > 0)
    .sort((a, b) => a.due_date.localeCompare(b.due_date))[0];
  const open = (submissions.data?.data ?? []).filter(
    (submission) => submission.status === 'pending' || submission.status === 'clarification_requested',
  );
  const asked = open.filter((submission) => submission.status === 'clarification_requested');
  const latest = receipts.data?.data[0];
  const contract =
    (contracts.data?.data ?? []).find((item) => item.status === 'active') ?? (contracts.data?.data ?? [])[0];
  const balance = statement.data?.closing_balance;

  return (
    <section className="mx-auto flex w-full max-w-md flex-col gap-4">
      <div>
        <h1 className="text-2xl font-bold">{me.user.display_name}</h1>
        <p className="leading-8 text-slate-600">{t('renterWelcome')}</p>
      </div>

      {asked.length > 0 ? (
        <Link
          to={`/payments/${asked[0].id}`}
          role="status"
          className="flex items-start gap-2 rounded-md bg-sky-50 p-3 text-sm text-sky-900"
        >
          <Clock className="mt-0.5 size-4 shrink-0" aria-hidden />
          {t('clarificationBanner')}
        </Link>
      ) : open.length > 0 ? (
        <Link to="/payments" role="status" className="flex items-start gap-2 rounded-md bg-amber-50 p-3 text-sm text-amber-900">
          <Clock className="mt-0.5 size-4 shrink-0" aria-hidden />
          {t('pendingBanner')}
        </Link>
      ) : null}

      <Card className="flex flex-col gap-3">
        <p className="text-sm text-slate-600">{t('yourBalance')}</p>
        <p className="text-3xl font-bold" data-testid="balance">
          {balance ? formatMoney(balance, locale) : '—'}
        </p>
        {balance && balance.amount <= 0 ? <p className="text-sm text-teal-800">{t('nothingDue')}</p> : null}
        <Link
          to="/pay"
          className="flex min-h-11 items-center justify-center gap-2 rounded-md bg-teal-700 px-4 text-sm font-medium text-white hover:bg-teal-800"
        >
          <Wallet className="size-4" aria-hidden />
          {t('iPaid')}
        </Link>
      </Card>

      <Card className="flex items-start gap-3">
        <CalendarClock className="mt-1 size-5 shrink-0 text-slate-500" aria-hidden />
        <div className="text-sm">
          <p className="text-slate-600">{t('nextDue')}</p>
          {next ? (
            <p className="font-medium">
              {next.description ?? t(chargeTypeLabels[next.type] ?? 'chargeOther')} · {formatMoney(next.remaining, locale)} ·{' '}
              {formatDate(next.due_date, locale)}
            </p>
          ) : (
            <p className="font-medium">{t('nothingDue')}</p>
          )}
        </div>
      </Card>

      <Card className="flex items-start gap-3">
        <ReceiptText className="mt-1 size-5 shrink-0 text-slate-500" aria-hidden />
        <div className="flex grow flex-col gap-2 text-sm">
          <p className="text-slate-600">{t('latestReceipt')}</p>
          {latest ? (
            <div className="flex flex-wrap items-center justify-between gap-2">
              <span className="font-medium">
                <span dir="ltr">{latest.number}</span> · {formatMoney(latest.amount, locale)} ·{' '}
                {formatDate(latest.received_on, locale)}
              </span>
              <ReceiptPdfButton receipt={latest} />
            </div>
          ) : (
            <p className="font-medium">{t('noReceiptsYet')}</p>
          )}
        </div>
      </Card>

      {contract ? (
        <Card className="flex items-start gap-3">
          <FileText className="mt-1 size-5 shrink-0 text-slate-500" aria-hidden />
          <div className="text-sm">
            <p className="text-slate-600">{t('yourContract')}</p>
            <p className="font-medium">{contract.unit?.name ?? '—'}</p>
            <p className="text-slate-600">
              {formatDate(contract.start_date, locale)} – {formatDate(contract.end_date, locale)} ·{' '}
              {formatMoney(contract.rent, locale)}
            </p>
          </div>
        </Card>
      ) : null}
    </section>
  );
}
