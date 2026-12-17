import type { ReactNode } from 'react';
import { NavLink } from 'react-router-dom';
import { BadgeCheck, BarChart3, Building2, FileText, House, LayoutDashboard, PiggyBank, ReceiptText, Settings, Users, Wallet, Wrench } from 'lucide-react';
import { AccessBanner } from '../components/AccessBanner';
import { Header } from '../components/Header';
import { SupportBanner } from '../components/SupportBanner';
import { useI18n } from '../i18n';
import { canOpenSettings, type Me } from '../me';
import { cn } from '../lib/utils';

/** Owners, managers and accountants: a sidebar on the start side, the page beside it. */
export function OwnerLayout({ me, children }: { me: Me; children: ReactNode }) {
  const { t } = useI18n();
  const link = ({ isActive }: { isActive: boolean }) =>
    cn(
      'flex items-center gap-2 rounded-md px-3 py-2 text-sm font-medium',
      isActive ? 'bg-teal-50 text-teal-800' : 'text-slate-700 hover:bg-slate-100',
    );
  const links = (
    <>
      <NavLink to="/" end className={link}>
        <LayoutDashboard className="size-4" aria-hidden />
        {t('dashboard')}
      </NavLink>
      {me.current?.permissions.includes('units.view') ? (
        <NavLink to="/units" className={link}>
          <House className="size-4" aria-hidden />
          {t('units')}
        </NavLink>
      ) : null}
      {me.current?.permissions.includes('renters.view') ? (
        <NavLink to="/renters" className={link}>
          <Users className="size-4" aria-hidden />
          {t('renters')}
        </NavLink>
      ) : null}
      {me.current?.permissions.includes('contracts.view') ? (
        <NavLink to="/contracts" className={link}>
          <FileText className="size-4" aria-hidden />
          {t('contracts')}
        </NavLink>
      ) : null}
      {me.current?.permissions.includes('payments.view') ? (
        <NavLink to="/approvals" className={link}>
          <BadgeCheck className="size-4" aria-hidden />
          {t('approvals')}
        </NavLink>
      ) : null}
      {me.current?.permissions.includes('receipts.view') ? (
        <NavLink to="/receipts" className={link}>
          <ReceiptText className="size-4" aria-hidden />
          {t('receipts')}
        </NavLink>
      ) : null}
      {me.current?.permissions.includes('deposits.view') ? (
        <NavLink to="/deposits" className={link}>
          <PiggyBank className="size-4" aria-hidden />
          {t('deposits')}
        </NavLink>
      ) : null}
      {me.current?.permissions.includes('expenses.view') ? (
        <NavLink to="/expenses" className={link}>
          <Wallet className="size-4" aria-hidden />
          {t('expenses')}
        </NavLink>
      ) : null}
      {me.current?.permissions.includes('maintenance.view') ? (
        <NavLink to="/maintenance" className={link}>
          <Wrench className="size-4" aria-hidden />
          {t('maintenance')}
        </NavLink>
      ) : null}
      {me.current?.permissions.includes('reports.view') ? (
        <NavLink to="/reports" className={link}>
          <BarChart3 className="size-4" aria-hidden />
          {t('reports')}
        </NavLink>
      ) : null}
      {canOpenSettings(me.current?.permissions) ? (
        <NavLink to="/settings" className={link}>
          <Settings className="size-4" aria-hidden />
          {t('settings')}
        </NavLink>
      ) : null}
    </>
  );
  return (
    <div className="flex min-h-screen bg-slate-50 text-start text-slate-900">
      <aside className="hidden w-60 shrink-0 flex-col border-e border-slate-200 bg-white md:flex">
        <div className="flex items-center gap-2 px-4 py-4 font-bold text-teal-800">
          <Building2 className="size-5" aria-hidden />
          {t('appName')}
        </div>
        <nav aria-label={t('mainNav')} className="flex flex-col gap-1 px-2">
          {links}
        </nav>
      </aside>
      <div className="flex min-w-0 grow flex-col">
        <Header me={me} />
        <SupportBanner support={me.current?.support} />
        {me.current?.access?.mode === 'blocked' ? null : <AccessBanner access={me.current?.access} />}
        {/* On small screens the sidebar is hidden; the same links sit under the header. */}
        <nav aria-label={t('mainNav')} className="flex gap-1 overflow-x-auto border-b border-slate-200 bg-white px-2 py-1 md:hidden">
          {links}
        </nav>
        <main className="grow p-6">{children}</main>
      </div>
    </div>
  );
}
