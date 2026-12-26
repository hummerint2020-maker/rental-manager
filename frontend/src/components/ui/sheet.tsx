import type { ReactNode } from 'react';
import { Dialog } from 'radix-ui';
import { X } from 'lucide-react';
import { useI18n } from '../../i18n';

/** A panel from the bottom of a phone screen, within reach of the thumb (Radix Dialog: focus trap, Escape, ARIA). */
export function Sheet({
  trigger,
  title,
  open,
  onOpenChange,
  children,
}: {
  trigger: ReactNode;
  title: string;
  open: boolean;
  onOpenChange: (open: boolean) => void;
  children: ReactNode;
}) {
  const { t } = useI18n();
  return (
    <Dialog.Root open={open} onOpenChange={onOpenChange}>
      <Dialog.Trigger asChild>{trigger}</Dialog.Trigger>
      <Dialog.Portal>
        <Dialog.Overlay className="fixed inset-0 z-40 bg-slate-950/50" />
        <Dialog.Content
          aria-describedby={undefined}
          className="fixed inset-x-0 bottom-0 z-50 max-h-[85dvh] overflow-y-auto rounded-t-3xl bg-white px-4 pt-3 pb-[max(1.25rem,env(safe-area-inset-bottom))] text-start shadow-xl"
        >
          <div className="mb-2 flex items-center justify-between">
            <Dialog.Title className="px-2 text-lg font-bold">{title}</Dialog.Title>
            <Dialog.Close aria-label={t('dismiss')} className="grid size-11 place-items-center rounded-lg text-slate-600 hover:bg-slate-100">
              <X className="size-5" aria-hidden />
            </Dialog.Close>
          </div>
          {children}
        </Dialog.Content>
      </Dialog.Portal>
    </Dialog.Root>
  );
}
