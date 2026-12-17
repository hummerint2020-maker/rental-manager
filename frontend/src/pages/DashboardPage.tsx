import { useQuery } from '@tanstack/react-query';
import { Link } from 'react-router-dom';
import { AlertTriangle, BadgeCheck, CalendarClock, FileWarning, Wrench } from 'lucide-react';
import { api } from '../api';
import { Card } from '../components/ui/card';
import { chargeTypeLabels, formatDate, formatMoney, type Money } from '../contracts';
import { useI18n, type MessageKey } from '../i18n';
import { maintenanceStatusLabels } from '../maintenance';
import { formatMonth, type DashboardData } from '../reports';

const attentionItems: Record<
  DashboardData['attention'][number]['kind'],
  { label: MessageKey; to: string | null; icon: typeof AlertTriangle }
> = {
  approvals: { label: 'attentionApprovals', to: '/approvals', icon: BadgeCheck },
  overdue: { label: 'attentionOverdue', to: '/reports?report=overdue', icon: AlertTriangle },
  expired: { label: 'attentionExpired', to: '/contracts', icon: FileWarning },
  expiring: { label: 'attentionExpiring', to: '/contracts', icon: CalendarClock },
  maintenance: { label: 'attentionMaintenance', to: '/maintenance', icon: Wrench },
};

/** The owner's and manager's landing page (PLAN T10.1); others see a short welcome. */
export function DashboardPage({ canView }: { canView: boolean }) {
  const { t } = useI18n();
  if (!canView) {
    return (
      <section>
        <h1 className="mb-4 text-2xl font-bold">{t('dashboard')}</h1>
        <Card>
          <p className="leading-8 text-slate-600">{t('dashboardEmpty')}</p>
        </Card>
      </section>
    );
  }
  return <Figures />;
}

function Figures() {
  const { t, locale } = useI18n();
  const dashboard = useQuery({ queryKey: ['dashboard'], queryFn: () => api<DashboardData>('GET', 'dashboard') });
  const money = (value: Money) => formatMoney(value, locale);
  const data = dashboard.data;

  return (
    <section className="flex flex-col gap-4">
      <h1 className="text-2xl font-bold">{t('dashboard')}</h1>
      {!data ? (
        <Card>
          <p className="text-slate-600">{dashboard.isError ? t('somethingWrong') : t('loading')}</p>
        </Card>
      ) : (
        <>
          <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <Kpi
              label={t('kpiCollected')}
              value={money(data.kpis.collected_this_month)}
              hint={t('kpiOfExpected').replace('{amount}', money(data.kpis.expected_this_month))}
              testId="kpi-collected"
            />
            <Kpi label={t('kpiOverdue')} value={money(data.kpis.overdue)} testId="kpi-overdue" />
            <Kpi
              label={t('kpiUnits')}
              value={`${data.kpis.units_rented} / ${data.kpis.units_total}`}
              hint={t('kpiVacant').replace('{count}', String(data.kpis.units_vacant))}
              testId="kpi-units"
            />
            <Kpi label={t('kpiDeposits')} value={money(data.kpis.held_deposits)} testId="kpi-deposits" />
          </div>
          {data.kpis.units_total === 0 ? (
            <Card>
              <p className="leading-8 text-slate-600">{t('dashboardEmpty')}</p>
            </Card>
          ) : null}
          <div className="grid gap-4 lg:grid-cols-2">
            <Card className="flex flex-col gap-3">
              <h2 className="text-lg font-bold">{t('needsAttention')}</h2>
              {data.attention.length === 0 ? (
                <p className="text-sm text-slate-600">{t('nothingNeedsAttention')}</p>
              ) : (
                <ul className="flex flex-col gap-2" data-testid="attention">
                  {data.attention.map((item) => {
                    const meta = attentionItems[item.kind];
                    const Icon = meta.icon;
                    const text = t(meta.label).replace('{count}', String(item.count));
                    const label = item.amount ? `${text} (${money(item.amount)})` : text;
                    return (
                      <li key={item.kind} className="flex items-center gap-2 text-sm">
                        <Icon className="size-4 shrink-0 text-amber-600" aria-hidden />
                        {meta.to ? (
                          <Link to={meta.to} className="text-teal-800 underline">
                            {label}
                          </Link>
                        ) : (
                          <span>{label}</span>
                        )}
                      </li>
                    );
                  })}
                </ul>
              )}
            </Card>
            <Card className="flex flex-col gap-3">
              <h2 className="text-lg font-bold">{t('collectedVsExpected')}</h2>
              <MonthsChart months={data.months} />
            </Card>
          </div>
          <Card className="flex flex-col gap-3">
            <h2 className="text-lg font-bold">{t('overdueCharges')}</h2>
            {data.overdue.length === 0 ? (
              <p className="text-sm text-slate-600">{t('noOverdue')}</p>
            ) : (
              <div className="overflow-x-auto">
                <table className="w-full text-sm" data-testid="dashboard-overdue">
                  <thead className="text-slate-500">
                    <tr>
                      <th className="py-1 text-start font-medium">{t('reportRenter')}</th>
                      <th className="py-1 text-start font-medium">{t('unitLabel')}</th>
                      <th className="py-1 text-start font-medium">{t('reportCharge')}</th>
                      <th className="py-1 text-end font-medium">{t('daysOverdue')}</th>
                      <th className="py-1 text-end font-medium">{t('remaining')}</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-slate-100">
                    {data.overdue.map((row) => (
                      <tr key={row.charge.id}>
                        <td className="py-1">
                          <Link to={`/renters/${row.renter.id}`} className="text-teal-800 underline">
                            {row.renter.name}
                          </Link>
                        </td>
                        <td className="py-1">{row.unit?.name ?? '—'}</td>
                        <td className="py-1">
                          {row.charge.description ?? t(chargeTypeLabels[row.charge.type] ?? 'chargeOther')}{' '}
                          <span className="text-slate-500">{formatDate(row.charge.due_date, locale)}</span>
                        </td>
                        <td className="py-1 text-end">{row.days_overdue}</td>
                        <td className="py-1 text-end font-medium">{money(row.remaining)}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )}
          </Card>
          <div className="grid gap-4 lg:grid-cols-2">
            <Card className="flex flex-col gap-3">
              <h2 className="text-lg font-bold">{t('expiringContracts')}</h2>
              {data.expiring.length === 0 ? (
                <p className="text-sm text-slate-600">{t('noExpiring')}</p>
              ) : (
                <ul className="flex flex-col divide-y divide-slate-100 text-sm" data-testid="dashboard-expiring">
                  {data.expiring.map((row) => (
                    <li key={row.contract.id} className="flex flex-wrap items-center gap-2 py-2">
                      <Link to={`/contracts/${row.contract.id}`} className="text-teal-800 underline">
                        {row.unit.name} · {row.renter.name}
                      </Link>
                      <span className="ms-auto text-slate-600">
                        {formatDate(row.contract.end_date, locale)} ·{' '}
                        {t('daysLeft').replace('{count}', String(row.days_left))}
                      </span>
                    </li>
                  ))}
                </ul>
              )}
            </Card>
            <Card className="flex flex-col gap-3">
              <h2 className="text-lg font-bold">{t('openMaintenance')}</h2>
              {data.maintenance.length === 0 ? (
                <p className="text-sm text-slate-600">{t('noOpenMaintenance')}</p>
              ) : (
                <ul className="flex flex-col divide-y divide-slate-100 text-sm" data-testid="dashboard-maintenance">
                  {data.maintenance.map((row) => (
                    <li key={row.id} className="flex flex-wrap items-center gap-2 py-2">
                      <Link to={`/maintenance/${row.id}`} className="text-teal-800 underline">
                        {row.title}
                      </Link>
                      <span className="text-slate-500">{row.unit.name}</span>
                      <span className="ms-auto text-slate-600">{t(maintenanceStatusLabels[row.status])}</span>
                    </li>
                  ))}
                </ul>
              )}
            </Card>
          </div>
        </>
      )}
    </section>
  );
}

function Kpi({ label, value, hint, testId }: { label: string; value: string; hint?: string; testId: string }) {
  return (
    <Card className="flex flex-col gap-1 p-4" data-testid={testId}>
      <p className="text-sm text-slate-500">{label}</p>
      <p className="text-2xl font-bold">{value}</p>
      {hint ? <p className="text-xs text-slate-500">{hint}</p> : null}
    </Card>
  );
}

/** Six months of collected against expected as paired bars, the larger of the two filling the row. */
function MonthsChart({ months }: { months: DashboardData['months'] }) {
  const { t, locale } = useI18n();
  const top = Math.max(1, ...months.flatMap((m) => [m.expected.amount, m.collected.amount]));
  const width = (amount: number) => `${Math.round((amount / top) * 100)}%`;
  return (
    <div className="flex flex-col gap-2" data-testid="months-chart">
      <div className="flex gap-4 text-xs text-slate-600">
        <span className="flex items-center gap-1">
          <span className="inline-block size-3 rounded-sm bg-slate-300" aria-hidden />
          {t('expected')}
        </span>
        <span className="flex items-center gap-1">
          <span className="inline-block size-3 rounded-sm bg-teal-600" aria-hidden />
          {t('collected')}
        </span>
      </div>
      {months.map((month) => (
        <div key={month.month} className="grid grid-cols-[5.5rem_1fr] items-center gap-2 text-xs">
          <span className="text-slate-600">{formatMonth(month.month, locale)}</span>
          <div
            className="flex flex-col gap-0.5"
            title={`${t('expected')}: ${formatMoney(month.expected, locale)} · ${t('collected')}: ${formatMoney(
              month.collected,
              locale,
            )}`}
          >
            <span className="block h-2 rounded-e-sm bg-slate-300" style={{ width: width(month.expected.amount) }} />
            <span className="block h-2 rounded-e-sm bg-teal-600" style={{ width: width(month.collected.amount) }} />
          </div>
        </div>
      ))}
    </div>
  );
}
