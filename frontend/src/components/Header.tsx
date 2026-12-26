import { DropdownMenu } from 'radix-ui';
import { ChevronDown, Plus } from 'lucide-react';
import { Link } from 'react-router-dom';
import { useI18n } from '../i18n';
import type { Me } from '../me';
import { AccountSwitcher } from './AccountSwitcher';
import { BrandMark } from './Brand';
import type { NavItem } from './navigation';
import { NotificationBell } from './NotificationBell';
import { Button } from './ui/button';
import { Menu, menuItem } from './ui/menu';
import { UserMenu } from './UserMenu';

/** One line on every screen size: the account, what can be added, notifications and the signed-in person. */
export function Header({ me, actions = [], hideMark = false }: { me: Me; actions?: NavItem[]; hideMark?: boolean }) {
  const { t } = useI18n();
  return (
    <header className="sticky top-0 z-30 flex h-16 items-center gap-2 border-b border-slate-200 bg-white px-4 sm:px-6">
      <Link to="/" aria-label={t('home')} className={hideMark ? 'md:hidden' : undefined}>
        <BrandMark />
      </Link>
      <div className="flex min-w-0 grow">
        <AccountSwitcher me={me} />
      </div>
      {actions.length > 0 ? (
        <div className="hidden md:block">
          <Menu
            trigger={
              <Button variant="outline">
                <Plus className="size-4" aria-hidden />
                {t('quickAdd')}
                <ChevronDown className="size-4 text-slate-500" aria-hidden />
              </Button>
            }
          >
            {actions.map(({ to, label, icon: Icon }) => (
              <DropdownMenu.Item key={to} asChild className={menuItem}>
                <Link to={to}>
                  <Icon className="size-5 text-slate-500" aria-hidden />
                  {t(label)}
                </Link>
              </DropdownMenu.Item>
            ))}
          </Menu>
        </div>
      ) : null}
      {me.current?.permissions.includes('notifications.view') ? <NotificationBell /> : null}
      <UserMenu me={me} />
    </header>
  );
}
