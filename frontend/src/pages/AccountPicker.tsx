import { Brand } from '../components/Brand';
import { Card } from '../components/ui/card';
import { useI18n, type MessageKey } from '../i18n';
import type { Me, MembershipRole } from '../me';
import { useSignOut, useSwitchAccount } from '../session';
import { Button } from '../components/ui/button';

export const roleLabels: Record<MembershipRole, MessageKey> = {
  owner: 'roleOwner',
  manager: 'roleManager',
  accountant: 'roleAccountant',
  renter: 'roleRenter',
  support: 'roleSupport',
};

export function AccountPicker({ me }: { me: Me }) {
  const { t } = useI18n();
  const switchTo = useSwitchAccount();
  return (
    <main className="flex min-h-screen flex-col items-center justify-center gap-6 bg-canvas px-4 text-start text-slate-900">
      <Brand className="text-xl" />
      <Card className="w-full max-w-md">
        <h1 className="text-xl font-bold sm:text-2xl">{t('chooseAccount')}</h1>
        <p className="mb-6 text-slate-600">{t('chooseAccountHint')}</p>
        <ul className="flex flex-col gap-2">
          {me.memberships.map((membership) => (
            <li key={membership.id}>
              <Button variant="outline" className="w-full justify-between" onClick={() => switchTo(membership.account.id)}>
                <span>{membership.account.name}</span>
                <span className="text-xs text-slate-600">{t(roleLabels[membership.role])}</span>
              </Button>
            </li>
          ))}
        </ul>
      </Card>
    </main>
  );
}

export function NoAccess() {
  const { t } = useI18n();
  const signOut = useSignOut();
  return (
    <main className="flex min-h-screen flex-col items-center justify-center gap-6 bg-canvas px-4 text-start text-slate-900">
      <Brand className="text-xl" />
      <Card className="w-full max-w-md">
        <h1 className="text-xl font-bold sm:text-2xl">{t('noAccess')}</h1>
        <p className="mb-6 text-slate-600">{t('noAccessHint')}</p>
        <Button variant="outline" onClick={() => signOut.mutate()}>{t('signOut')}</Button>
      </Card>
    </main>
  );
}
