import type { FormEvent, ReactNode } from 'react';
import { Dialog } from 'radix-ui';
import { Button } from './button';

type Props = {
  trigger: ReactNode;
  title: string;
  description?: string;
  submit?: string;
  /** Stands in place of the submit button, for a form whose last step is a link. */
  action?: ReactNode;
  cancel: string;
  open: boolean;
  onOpenChange: (open: boolean) => void;
  onSubmit?: () => void;
  pending?: boolean;
  children: ReactNode;
};

/** A small form in a Radix Dialog (focus trap, Escape, ARIA); the caller closes it once the request succeeds. */
export function FormDialog({ trigger, title, description, submit, cancel, open, onOpenChange, onSubmit, pending, action, children }: Props) {
  const send = (event: FormEvent) => {
    event.preventDefault();
    onSubmit?.();
  };
  return (
    <Dialog.Root open={open} onOpenChange={onOpenChange}>
      <Dialog.Trigger asChild>{trigger}</Dialog.Trigger>
      <Dialog.Portal>
        <Dialog.Overlay className="fixed inset-0 z-40 bg-slate-950/50" />
        <Dialog.Content className="fixed inset-0 z-50 m-auto h-fit w-[min(30rem,calc(100vw-2rem))] max-h-[calc(100dvh-2rem)] overflow-y-auto rounded-2xl bg-white p-5 text-start shadow-xl sm:p-6">
          <Dialog.Title className="mb-2 text-lg font-bold">{title}</Dialog.Title>
          {description ? (
            <Dialog.Description className="mb-4 text-sm text-slate-600">{description}</Dialog.Description>
          ) : (
            <Dialog.Description className="sr-only">{title}</Dialog.Description>
          )}
          <form onSubmit={send} className="flex flex-col gap-4" noValidate>
            {children}
            <div className="flex justify-end gap-2">
              <Dialog.Close asChild>
                <Button type="button" variant="outline">
                  {cancel}
                </Button>
              </Dialog.Close>
              {action ?? (
                <Button type="submit" disabled={pending}>
                  {submit}
                </Button>
              )}
            </div>
          </form>
        </Dialog.Content>
      </Dialog.Portal>
    </Dialog.Root>
  );
}
