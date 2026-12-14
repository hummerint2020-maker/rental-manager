import { DropdownMenu } from 'radix-ui';
import { Check, ChevronDown } from 'lucide-react';
import { useI18n } from '../i18n';
import type { Me } from '../me';
import { useSwitchAccount } from '../session';
import { Button } from './ui/button';

export function AccountSwitcher({ me }: { me: Me }) {
  const { t } = useI18n();
  const switchTo = useSwitchAccount();
  const current = me.memberships.find((membership) => membership.account.id === me.current?.account_id);
  if (me.memberships.length < 2) {
    return <span className="truncate font-medium">{current?.account.name}</span>;
  }
  return (
    <DropdownMenu.Root>
      <DropdownMenu.Trigger asChild>
        <Button variant="outline" aria-label={t('switchAccount')}>
          <span className="max-w-48 truncate">{current?.account.name}</span>
          <ChevronDown className="size-4" aria-hidden />
        </Button>
      </DropdownMenu.Trigger>
      <DropdownMenu.Portal>
        <DropdownMenu.Content
          align="start"
          sideOffset={6}
          className="z-40 min-w-56 rounded-md border border-slate-200 bg-white p-1 text-start shadow-lg"
        >
          <DropdownMenu.Label className="px-2 py-1 text-xs text-slate-500">{t('switchAccount')}</DropdownMenu.Label>
          {me.memberships.map((membership) => (
            <DropdownMenu.Item
              key={membership.id}
              onSelect={() => switchTo(membership.account.id)}
              className="flex cursor-pointer items-center gap-2 rounded px-2 py-2 text-sm outline-none data-[highlighted]:bg-slate-100"
            >
              <span className="grow">{membership.account.name}</span>
              {membership.account.id === me.current?.account_id ? <Check className="size-4" aria-hidden /> : null}
            </DropdownMenu.Item>
          ))}
        </DropdownMenu.Content>
      </DropdownMenu.Portal>
    </DropdownMenu.Root>
  );
}
