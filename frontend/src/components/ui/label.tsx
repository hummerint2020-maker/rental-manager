import type { ComponentProps } from 'react';
import { Label as LabelPrimitive } from 'radix-ui';
import { useI18n } from '../../i18n';
import { cn } from '../../lib/utils';

/** `optional` says so beside the name, so what must be filled in is clear before the form is sent. */
export function Label({ className, optional, children, ...props }: ComponentProps<typeof LabelPrimitive.Root> & { optional?: boolean }) {
  const { t } = useI18n();
  return (
    <LabelPrimitive.Root className={cn('mb-1.5 block text-sm text-slate-700', className)} {...props}>
      {children}
      {optional ? <span className="text-slate-600"> {t('optionalMark')}</span> : null}
    </LabelPrimitive.Root>
  );
}
