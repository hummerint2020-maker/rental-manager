import type { ReactNode } from 'react';
import { NavLink } from 'react-router-dom';
import { FileText, Home, ReceiptText, ScrollText, Wallet, Wrench, type LucideIcon } from 'lucide-react';
import { AccessBanner } from '../components/AccessBanner';
import { Header } from '../components/Header';
import { useI18n, type MessageKey } from '../i18n';
import type { Me } from '../me';
import { cn } from '../lib/utils';

const LINKS: { to: string; label: MessageKey; icon: LucideIcon; end?: boolean; permission?: string }[] = [
  { to: '/', label: 'renterHome', icon: Home, end: true },
  { to: '/pay', label: 'navPay', icon: Wallet },
  { to: '/payments', label: 'navPayments', icon: ReceiptText },
  { to: '/statement', label: 'statement', icon: ScrollText },
  { to: '/documents', label: 'documents', icon: FileText },
  { to: '/maintenance', label: 'maintenance', icon: Wrench, permission: 'maintenance.view' },
];

/** Renters mostly use a phone (360–430px): the page on top and a bottom navigation bar. */
export function RenterLayout({ me, children }: { me: Me; children: ReactNode }) {
  const { t } = useI18n();
  const permissions = me.current?.permissions ?? [];
  const links = LINKS.filter((link) => !link.permission || permissions.includes(link.permission));
  return (
    <div className="flex min-h-screen flex-col bg-slate-50 pb-20 text-start text-slate-900">
      <Header me={me} />
      <AccessBanner access={me.current?.access} />
      <main className="grow p-4">{children}</main>
      <nav
        aria-label={t('mainNav')}
        className={cn(
          'fixed inset-x-0 bottom-0 grid border-t border-slate-200 bg-white pt-2 pb-[max(0.5rem,env(safe-area-inset-bottom))]',
          links.length > 5 ? 'grid-cols-6' : 'grid-cols-5',
        )}
      >
        {links.map(({ to, label, icon: Icon, end }) => (
          <NavLink
            key={to}
            to={to}
            end={end}
            className={({ isActive }) =>
              cn(
                'flex min-h-11 flex-col items-center justify-center gap-1 px-1 text-center text-xs',
                isActive ? 'font-medium text-teal-800' : 'text-slate-600',
              )
            }
          >
            <Icon className="size-5" aria-hidden />
            {t(label)}
          </NavLink>
        ))}
      </nav>
    </div>
  );
}
