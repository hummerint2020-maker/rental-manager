import type { ReactNode } from 'react';
import { DropdownMenu } from 'radix-ui';
import { cn } from '../../lib/utils';

export const menuItem =
  'flex min-h-11 w-full cursor-pointer items-center gap-3 rounded-lg px-3 text-start text-sm text-slate-800 outline-none data-[highlighted]:bg-slate-100';

/** A dropdown under a button, built on Radix (arrow keys, Escape, ARIA, direction). */
export function Menu({ trigger, align = 'end', className, children }: { trigger: ReactNode; align?: 'start' | 'end'; className?: string; children: ReactNode }) {
  return (
    <DropdownMenu.Root>
      <DropdownMenu.Trigger asChild>{trigger}</DropdownMenu.Trigger>
      <DropdownMenu.Portal>
        <DropdownMenu.Content
          align={align}
          sideOffset={8}
          collisionPadding={8}
          className={cn('z-40 min-w-60 rounded-xl border border-slate-200 bg-white p-1.5 text-start shadow-lg', className)}
        >
          {children}
        </DropdownMenu.Content>
      </DropdownMenu.Portal>
    </DropdownMenu.Root>
  );
}
