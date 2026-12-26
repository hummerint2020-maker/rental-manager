import { useQuery } from '@tanstack/react-query';
import { Link } from 'react-router-dom';
import {
  AlertTriangle,
  BadgeCheck,
  CalendarClock,
  CheckCircle2,
  ChevronLeft,
  FileWarning,
  HandCoins,
  Wrench,
} from 'lucide-react';
import type { ReactNode } from 'react';
import { api, apiPage } from '../api';
import { FirstSteps } from '../components/FirstSteps';
import { Button } from '../components/ui/button';
import { Card } from '../components/ui/card';
import { Badge, PageHeader } from '../components/ui/page';
import { formatMoney, type Contract, type Money } from '../contracts';
import { useI18n, type MessageKey } from '../i18n';
import { cn } from '../lib/utils';
import { useMe } from '../me';
import { maintenanceStatusLabels, maintenanceStatusTones } from '../maintenance';
import { useOverdue } from './RentersPage';
import { formatMonth, type DashboardData } from '../reports';

type Attention = DashboardData['attention'][number]['kind'];
const attentionItems: Record<Attention, { label: MessageKey; to: string; icon: typeof AlertTriangle; tone: string; permission: string }> = {
  approvals: { label: 'attentionApprovals', to: '/approvals', icon: BadgeCheck, tone: 'bg-sky-50 text-sky-700', permission: 'payments.view' },
  overdue: { label: 'attentionOverdue', to: '/reports?report=overdue', icon: AlertTriangle, tone: 'bg-red-50 text-red-700', permission: 'reports.view' },
  expired: { label: 'attentionExpired', to: '/contracts?status=active', icon: FileWarning, tone: 'bg-amber-50 text-amber-700', permission: 'contracts.view' },
  expiring: { label: 'attentionExpiring', to: '/contracts?status=active', icon: CalendarClock, tone: 'bg-amber-50 text-amber-700', permission: 'contracts.view' },
  maintenance: { label: 'attentionMaintenance', to: '/maintenance', icon: Wrench, tone: 'bg-slate-100 text-slate-700', permission: 'maintenance.view' },
};

/** The owner's and manager's landing page (PLAN T10.1); others see a short welcome. */
export function DashboardPage({ canView }: { canView: boolean }) {
  const { t } = useI18n();
  if (!canView) {
    return (
      <section className="flex flex-col gap-4">
        <PageHeader title={t('dashboard')} />
        <Card>
          <p className="text-slate-600">{t('dashboardEmpty')}</p>
        </Card>
      </section>
    );
  }
  return <Figures />;
}

function Figures() {
  const { t, locale } = useI18n();
  const dashboard = useQuery({ queryKey: ['dashboard'], queryFn: () => api<DashboardData>('GET', 'dashboard') });
  const report = useOverdue(true);
  const permissions = useMe().data?.current?.permissions ?? [];
  const can = (permission: string) => permissions.includes(permission);
  const money = (value: Money) => formatMoney(value, locale);
  const data = dashboard.data;
  const quiet = data?.kpis.units_rented === 0 && data.kpis.overdue.amount === 0 && data.kpis.held_deposits.amount === 0;
  // A contract that starts next month rents nothing yet, but its account is past its first steps.
  const running = useQuery({
    queryKey: ['contracts', 'active', 'any'],
    queryFn: () => apiPage<Contract>('contracts?status=active&per_page=1'),
    enabled: quiet && can('contracts.manage'),
    meta: { silent: true },
  });
  if (!data) {
    return (
      <section className="flex flex-col gap-4">
        <PageHeader title={t('dashboard')} />
        <Card>
          <p className="text-slate-600">{dashboard.isError ? t('somethingWrong') : t('loading')}</p>
        </Card>
      </section>
    );
  }
  const { kpis } = data;
  // Someone who may only read (an accountant) is not asked to do what they cannot open.
  const attention = data.attention.filter((item) => can(attentionItems[item.kind].permission));
  // The dashboard answer holds only the five largest charges; the report has them all, so a renter's sum is whole.
  const overdue = report?.rows ?? data.overdue;
  if (quiet && can('contracts.manage') && running.data?.meta.total === 0) {
    // Nothing is running yet: figures of zero would only bury the first steps.
    return (
      <section className="flex max-w-3xl flex-col gap-5">
        <PageHeader title={t('dashboard')} />
        <FirstSteps units={kpis.units_total} />
      </section>
    );
  }
  return (
    <section className="flex flex-col gap-5">
      <PageHeader title={t('dashboard')}>
        {can('payments.approve') && kpis.units_rented > 0 ? (
          <Button asChild>
            <Link to="/payments/new">
              <HandCoins className="size-4" aria-hidden />
              {t('recordPayment')}
            </Link>
          </Button>
        ) : null}
      </PageHeader>

      <div className="grid grid-cols-2 gap-3 lg:grid-cols-4 lg:gap-4">
        <Collected collected={kpis.collected_this_month} expected={kpis.expected_this_month} />
        <Kpi
          label={t('kpiOverdue')}
          value={money(kpis.overdue)}
          alarm={kpis.overdue.amount > 0}
          to="/reports?report=overdue"
          testId="kpi-overdue"
        />
        <Kpi
          label={t('kpiUnits')}
          value={`${kpis.units_rented} / ${kpis.units_total}`}
          hint={t('kpiVacant').replace('{count}', String(kpis.units_vacant))}
          to="/units"
          testId="kpi-units"
        />
        <Kpi className="hidden lg:block" label={t('kpiDeposits')} value={money(kpis.held_deposits)} to="/deposits" testId="kpi-deposits" />
      </div>

      <div className="grid items-start gap-5 lg:grid-cols-5">
        <div className="flex flex-col gap-5 lg:col-span-3">
          <Section title={t('needsAttention')}>
            {attention.length === 0 ? (
              <p className="flex items-center gap-2 px-4 pb-5 text-sm text-slate-600 sm:px-6">
                <CheckCircle2 className="size-5 text-emerald-600" aria-hidden />
                {t('nothingNeedsAttention')}
              </p>
            ) : (
              <ul className="divide-y divide-slate-100" data-testid="attention">
                {attention.map((item) => {
                  const { label, to, icon: Icon, tone } = attentionItems[item.kind];
                  return (
                    <Row key={item.kind} to={to}>
                      <span className={cn('grid size-10 shrink-0 place-items-center rounded-full', tone)}>
                        <Icon className="size-5" aria-hidden />
                      </span>
                      <span className="grow">{t(label)}</span>
                      <span className="font-bold tabular-nums">{item.amount ? money(item.amount) : item.count}</span>
                    </Row>
                  );
                })}
              </ul>
            )}
          </Section>

          <Section title={t('overdueCharges')} link={{ to: '/reports?report=overdue', label: t('viewAll') }}>
            {overdue.length === 0 ? (
              <Nothing>{t('noOverdue')}</Nothing>
            ) : (
              <ul className="divide-y divide-slate-100" data-testid="dashboard-overdue">
                {lateRenters(overdue).slice(0, 5).map((row) => (
                  <Row key={row.id} to={`/renters/${row.id}`}>
                    <span className="flex min-w-0 grow flex-col">
                      <span className="font-bold">{row.name}</span>
                      <span className="text-xs text-slate-600">
                        {row.units.length > 0 ? <bdi>{row.units.join('، ')}</bdi> : null}
                        {row.units.length > 0 ? ' · ' : ''}
                        {t('lateDays').replace('{count}', String(row.days))}
                      </span>
                    </span>
                    <span className="font-bold whitespace-nowrap text-red-800 tabular-nums">{money(row.remaining)}</span>
                  </Row>
                ))}
              </ul>
            )}
          </Section>
        </div>

        <div className="flex flex-col gap-5 lg:col-span-2">
          <Section title={t('collectedVsExpected')}>
            <MonthsChart months={data.months} />
          </Section>
          <Section title={t('expiringContracts')}>
            {data.expiring.length === 0 ? (
              <Nothing>{t('noExpiring')}</Nothing>
            ) : (
              <ul className="divide-y divide-slate-100" data-testid="dashboard-expiring">
                {data.expiring.map((row) => (
                  <Row key={row.contract.id} to={`/contracts/${row.contract.id}`}>
                    <span className="flex min-w-0 grow flex-col">
                      <span className="font-bold">{row.unit.name}</span>
                      <span className="text-xs text-slate-600">{row.renter.name}</span>
                    </span>
                    <Badge tone="warn">{t('daysLeft').replace('{count}', String(row.days_left))}</Badge>
                  </Row>
                ))}
              </ul>
            )}
          </Section>
          {can('maintenance.view') ? <Section title={t('openMaintenance')}>
            {data.maintenance.length === 0 ? (
              <Nothing>{t('noOpenMaintenance')}</Nothing>
            ) : (
              <ul className="divide-y divide-slate-100" data-testid="dashboard-maintenance">
                {data.maintenance.map((row) => (
                  <Row key={row.id} to={`/maintenance/${row.id}`}>
                    <span className="flex min-w-0 grow flex-col">
                      <span className="font-bold"><bdi>{row.title}</bdi></span>
                      <span className="text-xs text-slate-600">{row.unit.name}</span>
                    </span>
                    <Badge tone={maintenanceStatusTones[row.status]}>{t(maintenanceStatusLabels[row.status])}</Badge>
                  </Row>
                ))}
              </ul>
            )}
          </Section> : null}
        </div>
      </div>
    </section>
  );
}

/** One line per late renter: a person who missed three months is one call, not three rows. */
type Late = Pick<DashboardData['overdue'][number], 'renter' | 'unit' | 'days_overdue' | 'remaining'>;

function lateRenters(rows: Late[]) {
  const renters = new Map<string, { id: string; name: string; units: string[]; days: number; remaining: Money }>();
  for (const row of rows) {
    const seen = renters.get(row.renter.id);
    if (!seen) {
      renters.set(row.renter.id, {
        id: row.renter.id,
        name: row.renter.name,
        units: row.unit ? [row.unit.name] : [],
        days: row.days_overdue,
        remaining: row.remaining,
      });
      continue;
    }
    if (row.unit && !seen.units.includes(row.unit.name)) seen.units.push(row.unit.name);
    seen.days = Math.max(seen.days, row.days_overdue);
    seen.remaining = { ...seen.remaining, amount: seen.remaining.amount + row.remaining.amount };
  }
  return [...renters.values()].sort((a, b) => b.remaining.amount - a.remaining.amount);
}

function Section({ title, link, children }: { title: string; link?: { to: string; label: string }; children: ReactNode }) {
  return (
    <Card className="overflow-hidden p-0 sm:p-0">
      <div className="flex items-center justify-between gap-3 px-4 pt-4 pb-2 sm:px-6 sm:pt-5">
        <h2 className="text-base font-bold">{title}</h2>
        {link ? (
          <Link to={link.to} className="text-sm text-brand-700 hover:underline">
            {link.label}
          </Link>
        ) : null}
      </div>
      {children}
    </Card>
  );
}

function Row({ to, children }: { to: string; children: ReactNode }) {
  return (
    <li>
      <Link to={to} className="flex min-h-14 items-center gap-3 px-4 py-2.5 text-sm hover:bg-slate-50 sm:px-6">
        {children}
        <ChevronLeft className="size-4 shrink-0 text-slate-400 ltr:-scale-x-100" aria-hidden />
      </Link>
    </li>
  );
}

function Nothing({ children }: { children: ReactNode }) {
  return <p className="px-4 pb-5 text-sm text-slate-600 sm:px-6">{children}</p>;
}

/** The month's rent: how much is in, out of how much. */
function Collected({ collected, expected }: { collected: Money; expected: Money }) {
  const { t, locale } = useI18n();
  const percent = expected.amount > 0 ? Math.min(100, Math.round((collected.amount / expected.amount) * 100)) : 0;
  return (
    <Link
      to="/reports?report=income"
      data-testid="kpi-collected"
      className="col-span-2 flex flex-col gap-1 rounded-2xl bg-brand-800 p-4 text-white hover:bg-brand-900 sm:p-5 lg:col-span-1"
    >
      <span className="text-sm text-brand-100">{t('kpiCollected')}</span>
      <span className="text-2xl font-bold tabular-nums">{formatMoney(collected, locale)}</span>
      <span className="my-1 block h-1.5 overflow-hidden rounded-full bg-brand-950/50" aria-hidden>
        <span className="block h-full rounded-full bg-amber-400" style={{ width: `${percent}%` }} />
      </span>
      <span className="text-xs text-brand-100">
        {t('kpiOfExpected').replace('{amount}', formatMoney(expected, locale))} · {percent}%
      </span>
    </Link>
  );
}

function Kpi({
  label,
  value,
  hint,
  to,
  alarm = false,
  className,
  testId,
}: {
  label: string;
  value: string;
  hint?: string;
  to: string;
  alarm?: boolean;
  className?: string;
  testId: string;
}) {
  return (
    <Link
      to={to}
      data-testid={testId}
      className={cn('flex flex-col gap-1 rounded-2xl border border-slate-200 bg-white p-4 hover:border-slate-300 sm:p-5', className)}
    >
      <span className="block text-sm text-slate-600">{label}</span>
      <span className={cn('block text-xl font-bold tabular-nums sm:text-2xl', alarm && 'text-red-800')}>{value}</span>
      {hint ? <span className="block text-xs text-slate-600">{hint}</span> : null}
    </Link>
  );
}

/** Six months of rent: the pale column is what was due, the solid part is what came in. */
function MonthsChart({ months }: { months: DashboardData['months'] }) {
  const { t, locale } = useI18n();
  const top = Math.max(1, ...months.flatMap((month) => [month.expected.amount, month.collected.amount]));
  const height = (amount: number) => `${Math.round((amount / top) * 100)}%`;
  return (
    <figure className="px-4 pb-5 sm:px-6" data-testid="months-chart">
      <div className="flex h-36 items-end gap-3">
        {months.map((month) => {
          const label = `${formatMonth(month.month, locale)}: ${formatMoney(month.collected, locale)} / ${formatMoney(month.expected, locale)}`;
          return (
            <div key={month.month} role="img" aria-label={label} title={label} className="relative flex h-full flex-1 items-end">
              <span className="absolute inset-x-0 bottom-0 rounded-t-md bg-slate-200" style={{ height: height(month.expected.amount) }} />
              <span className="absolute inset-x-0 bottom-0 rounded-t-md bg-brand-600" style={{ height: height(month.collected.amount) }} />
            </div>
          );
        })}
      </div>
      <div className="mt-2 flex gap-1 text-center text-xs text-slate-600" aria-hidden>
        {months.map((month) => (
          <span key={month.month} className="min-w-0 flex-1 truncate">
            {formatMonth(month.month, locale, false)}
          </span>
        ))}
      </div>
      <figcaption className="mt-3 flex gap-4 text-xs text-slate-600">
        <span className="flex items-center gap-1.5">
          <span className="size-3 rounded-sm bg-brand-600" aria-hidden />
          {t('collected')}
        </span>
        <span className="flex items-center gap-1.5">
          <span className="size-3 rounded-sm bg-slate-200" aria-hidden />
          {t('expected')}
        </span>
      </figcaption>
    </figure>
  );
}
