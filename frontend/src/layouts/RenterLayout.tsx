import { useState, type ReactNode } from 'react';
import { useLocation } from 'react-router-dom';
import { FileText, Home, Menu, ReceiptText, ScrollText, Wallet, Wrench, type LucideIcon } from 'lucide-react';
import { AccessBanner } from '../components/AccessBanner';
import { Header } from '../components/Header';
import { Sheet } from '../components/ui/sheet';
import { useI18n, type MessageKey } from '../i18n';
import type { Me } from '../me';
import { cn } from '../lib/utils';
import { barItem, BarLink, NavGroups } from './OwnerLayout';

type Item = { to: string; label: MessageKey; icon: LucideIcon; end?: boolean; permission?: string };

const LINKS: Item[] = [
  { to: '/', label: 'renterHome', icon: Home, end: true },
  { to: '/pay', label: 'navPay', icon: Wallet, permission: 'payments.submit' },
  { to: '/payments', label: 'navPayments', icon: ReceiptText },
  { to: '/maintenance', label: 'maintenance', icon: Wrench, permission: 'maintenance.view' },
];
/** Opened less often: five buttons are the most that stay readable on a narrow phone. */
const MORE: Item[] = [
  { to: '/statement', label: 'statement', icon: ScrollText },
  { to: '/documents', label: 'documents', icon: FileText },
];

/** Renters mostly use a phone (360–430px): the page on top and a bottom navigation bar. */
export function RenterLayout({ me, children }: { me: Me; children: ReactNode }) {
  const { t } = useI18n();
  const { pathname } = useLocation();
  const [more, setMore] = useState(false);
  const permissions = me.current?.permissions ?? [];
  const links = LINKS.filter((link) => !link.permission || permissions.includes(link.permission));
  const access = me.current?.access;
  // The trial and late subscription are between the owner and the platform; the renter hears only of what stops them.
  const theirs = access?.banner?.kind === 'read_only' || access?.banner?.kind === 'blocked';
  return (
    <div className="flex min-h-screen flex-col bg-canvas pb-24 text-start text-slate-900">
      <Header me={me} />
      {theirs ? <AccessBanner access={access} /> : null}
      <main className="grow px-4 py-5">{children}</main>
      <nav
        aria-label={t('mainNav')}
        className="fixed inset-x-0 bottom-0 z-30 flex justify-center border-t border-slate-200 bg-white pb-[env(safe-area-inset-bottom)]"
      >
        <div className="flex w-full max-w-lg">
          {links.map((item) => (
            <BarLink key={item.to} item={item} />
          ))}
          <Sheet
            title={t('allPages')}
            open={more}
            onOpenChange={setMore}
            trigger={
              <button
                type="button"
                className={cn(barItem, MORE.some((item) => pathname.startsWith(item.to)) ? 'font-bold text-brand-800' : 'text-slate-600')}
              >
                <Menu className="size-6" aria-hidden />
                {t('more')}
              </button>
            }
          >
            <NavGroups groups={[{ label: null, items: [...links, ...MORE] }]} onOpen={() => setMore(false)} />
          </Sheet>
        </div>
      </nav>
    </div>
  );
}
