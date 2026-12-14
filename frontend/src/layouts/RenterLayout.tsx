import type { ReactNode } from 'react';
import { NavLink } from 'react-router-dom';
import { Home } from 'lucide-react';
import { Header } from '../components/Header';
import { useI18n } from '../i18n';
import type { Me } from '../me';
import { cn } from '../lib/utils';

/** Renters mostly use a phone: the page on top and a bottom navigation bar. */
export function RenterLayout({ me, children }: { me: Me; children: ReactNode }) {
  const { t } = useI18n();
  return (
    <div className="flex min-h-screen flex-col bg-slate-50 pb-16 text-start text-slate-900">
      <Header me={me} />
      <main className="grow p-4">{children}</main>
      <nav
        aria-label={t('mainNav')}
        className="fixed inset-x-0 bottom-0 flex justify-around border-t border-slate-200 bg-white py-2"
      >
        <NavLink
          to="/"
          end
          className={({ isActive }) =>
            cn('flex flex-col items-center gap-1 px-4 text-xs', isActive ? 'text-teal-800' : 'text-slate-600')
          }
        >
          <Home className="size-5" aria-hidden />
          {t('renterHome')}
        </NavLink>
      </nav>
    </div>
  );
}
