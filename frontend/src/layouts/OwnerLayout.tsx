import { useState, type ReactNode } from 'react';
import { Link, NavLink, useLocation } from 'react-router-dom';
import { Building2, LayoutDashboard, Menu as MenuIcon, Plus, Users, type LucideIcon } from 'lucide-react';
import { AccessBanner } from '../components/AccessBanner';
import { Brand } from '../components/Brand';
import { Header } from '../components/Header';
import { quickActions, staffNavigation, type NavGroup, type NavItem } from '../components/navigation';
import { SupportBanner } from '../components/SupportBanner';
import { Sheet } from '../components/ui/sheet';
import { useI18n, type MessageKey } from '../i18n';
import type { Me } from '../me';
import { cn } from '../lib/utils';

/** Owners, managers and accountants: a sidebar beside the page, or a bar at the bottom of a phone. */
export function OwnerLayout({ me, children }: { me: Me; children: ReactNode }) {
  const { t } = useI18n();
  const permissions = me.current?.permissions ?? [];
  const groups = staffNavigation(permissions);
  const actions = quickActions(permissions);
  return (
    <div className="flex min-h-screen bg-canvas text-start text-slate-900">
      <aside className="sticky top-0 hidden h-screen w-64 shrink-0 flex-col overflow-y-auto border-e border-slate-200 bg-white md:flex">
        <Brand className="h-16 shrink-0 px-5" />
        <nav aria-label={t('mainNav')} className="flex flex-col gap-5 px-3 py-3">
          <NavGroups groups={groups} />
        </nav>
      </aside>
      <div className="flex min-w-0 grow flex-col">
        <Header me={me} actions={actions} hideMark />
        <SupportBanner support={me.current?.support} />
        {me.current?.access?.mode === 'blocked' ? null : <AccessBanner access={me.current?.access} />}
        <main className="mx-auto w-full max-w-6xl grow px-4 pt-5 pb-28 sm:px-6 md:py-7">{children}</main>
        <PhoneBar groups={groups} actions={actions} />
      </div>
    </div>
  );
}

export function NavGroups({ groups, onOpen }: { groups: NavGroup[]; onOpen?: () => void }) {
  const { t } = useI18n();
  return groups.map((group, index) => (
    <div key={group.label ?? index} className="flex flex-col gap-0.5">
      {group.label ? <p className="px-3 pb-1 text-xs text-slate-500">{t(group.label)}</p> : null}
      {group.items.map(({ to, label, icon: Icon, end }) => (
        <NavLink
          key={to}
          to={to}
          end={end}
          onClick={onOpen}
          className={({ isActive }) =>
            cn(
              'flex min-h-11 items-center gap-3 rounded-lg px-3 text-sm',
              isActive ? 'bg-brand-700 font-bold text-white' : 'text-slate-700 hover:bg-slate-100',
            )
          }
        >
          <Icon className="size-5 shrink-0" aria-hidden />
          {t(label)}
        </NavLink>
      ))}
    </div>
  ));
}

const PHONE: (NavItem & { permission?: string })[] = [
  { to: '/', label: 'home', icon: LayoutDashboard, end: true },
  { to: '/units', label: 'units', icon: Building2, permission: 'units.view' },
  { to: '/renters', label: 'renters', icon: Users, permission: 'renters.view' },
];

/** On a phone: the pages opened most, a plus for adding, and everything else one tap away under More. */
function PhoneBar({ groups, actions }: { groups: NavGroup[]; actions: NavItem[] }) {
  const { t } = useI18n();
  const { pathname } = useLocation();
  const [adding, setAdding] = useState(false);
  const [more, setMore] = useState(false);
  const reachable = new Set(groups.flatMap((group) => group.items.map((item) => item.to)));
  const links = PHONE.filter((item) => reachable.has(item.to));
  const elsewhere = !links.some((item) => (item.end ? pathname === item.to : pathname.startsWith(item.to)));
  const add = actions.length > 0;
  const [first, second, ...rest] = links;
  return (
    <nav
      aria-label={t('mainNav')}
      className="fixed inset-x-0 bottom-0 z-30 flex border-t border-slate-200 bg-white pb-[env(safe-area-inset-bottom)] md:hidden"
    >
      {[first, second].filter(Boolean).map((item) => (
        <BarLink key={item.to} item={item} />
      ))}
      {add ? (
        <Sheet
          title={t('quickAdd')}
          open={adding}
          onOpenChange={setAdding}
          trigger={
            <button type="button" className={barItem}>
              <span className="grid size-10 place-items-center rounded-full bg-brand-700 text-white">
                <Plus className="size-6" aria-hidden />
              </span>
              <span className="sr-only">{t('quickAdd')}</span>
            </button>
          }
        >
          <ul className="flex flex-col gap-1">
            {actions.map(({ to, label, icon: Icon }) => (
              <li key={to}>
                <Link to={to} onClick={() => setAdding(false)} className="flex min-h-13 items-center gap-3 rounded-xl px-2 hover:bg-slate-50">
                  <span className="grid size-10 place-items-center rounded-full bg-brand-50 text-brand-700">
                    <Icon className="size-5" aria-hidden />
                  </span>
                  {t(label)}
                </Link>
              </li>
            ))}
          </ul>
        </Sheet>
      ) : null}
      {rest.map((item) => (
        <BarLink key={item.to} item={item} />
      ))}
      <Sheet
        title={t('allPages')}
        open={more}
        onOpenChange={setMore}
        trigger={
          <button type="button" className={cn(barItem, elsewhere ? 'font-bold text-brand-800' : 'text-slate-600')}>
            <MenuIcon className="size-6" aria-hidden />
            {t('more')}
          </button>
        }
      >
        <div className="flex flex-col gap-4">
          <NavGroups groups={groups} onOpen={() => setMore(false)} />
        </div>
      </Sheet>
    </nav>
  );
}

export const barItem = 'flex min-h-16 min-w-0 flex-1 flex-col items-center justify-center gap-0.5 px-1 text-center text-xs';

export function BarLink({ item }: { item: { to: string; label: MessageKey; icon: LucideIcon; end?: boolean } }) {
  const { t } = useI18n();
  const Icon = item.icon;
  return (
    <NavLink
      to={item.to}
      end={item.end}
      className={({ isActive }) => cn(barItem, isActive ? 'font-bold text-brand-800' : 'text-slate-600')}
    >
      <Icon className="size-6" aria-hidden />
      {t(item.label)}
    </NavLink>
  );
}
