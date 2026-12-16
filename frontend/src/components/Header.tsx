import { LogOut } from 'lucide-react';
import { useI18n } from '../i18n';
import type { Me } from '../me';
import { useSignOut } from '../session';
import { AccountSwitcher } from './AccountSwitcher';
import { LanguageSelect } from './LanguageSelect';
import { NotificationBell } from './NotificationBell';
import { Button } from './ui/button';

export function Header({ me }: { me: Me }) {
  const { t } = useI18n();
  const signOut = useSignOut();
  return (
    <header className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 bg-white px-4 py-3">
      <AccountSwitcher me={me} />
      <div className="flex items-center gap-3">
        {me.current?.permissions.includes('notifications.view') ? <NotificationBell /> : null}
        <LanguageSelect />
        <Button variant="ghost" onClick={() => signOut.mutate()} disabled={signOut.isPending}>
          <LogOut className="size-4 rtl:-scale-x-100" aria-hidden />
          {t('signOut')}
        </Button>
      </div>
    </header>
  );
}
