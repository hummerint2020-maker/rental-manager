import { DropdownMenu } from 'radix-ui';
import { Languages, LogOut } from 'lucide-react';
import { useI18n } from '../i18n';
import type { Me } from '../me';
import { roleLabels } from '../pages/AccountPicker';
import { useSignOut } from '../session';
import { Menu, menuItem } from './ui/menu';

/** Who is signed in, the language and signing out: things needed rarely, so they share one button. */
export function UserMenu({ me }: { me: Me }) {
  const { t, locale, setLocale } = useI18n();
  const signOut = useSignOut();
  const name = me.user.display_name || me.user.email;
  const membership = me.memberships.find((item) => item.account.id === me.current?.account_id);
  return (
    <Menu
      trigger={
        <button
          type="button"
          aria-label={t('userMenu')}
          className="grid size-11 place-items-center rounded-full focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-700"
        >
          <span aria-hidden className="grid size-9 place-items-center rounded-full bg-brand-100 text-sm font-bold text-brand-900">
            {[...name.trim()][0] ?? '؟'}
          </span>
        </button>
      }
    >
      <DropdownMenu.Label className="px-3 py-2">
        <span className="block text-sm font-bold text-slate-900">{name}</span>
        <span className="block text-xs text-slate-600">
          {membership ? t(roleLabels[membership.role]) : null}
          {me.user.email && me.user.email !== name ? <span className="block truncate" dir="ltr">{me.user.email}</span> : null}
        </span>
      </DropdownMenu.Label>
      <DropdownMenu.Separator className="my-1 h-px bg-slate-100" />
      <DropdownMenu.Item className={menuItem} onSelect={() => setLocale(locale === 'ar' ? 'en' : 'ar')}>
        <Languages className="size-5 text-slate-500" aria-hidden />
        {/* Written in the language it switches to, so whoever needs it can read it. */}
        <span lang={locale === 'ar' ? 'en' : 'ar'}>{locale === 'ar' ? 'English' : 'العربية'}</span>
      </DropdownMenu.Item>
      <DropdownMenu.Item className={menuItem} disabled={signOut.isPending} onSelect={() => signOut.mutate()}>
        <LogOut className="size-5 text-slate-500 rtl:-scale-x-100" aria-hidden />
        {t('signOut')}
      </DropdownMenu.Item>
    </Menu>
  );
}
