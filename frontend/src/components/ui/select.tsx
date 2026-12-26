import { forwardRef, type SelectHTMLAttributes } from 'react';
import { cn } from '../../lib/utils';

/** A native select styled like Input: native keeps phone pickers and screen readers working without extra code. */
export const Select = forwardRef<HTMLSelectElement, SelectHTMLAttributes<HTMLSelectElement>>(function Select(
  { className, ...props },
  ref,
) {
  return (
    <select
      ref={ref}
      className={cn(
        'rm-select min-h-11 w-full rounded-lg border border-slate-300 bg-white ps-3 pe-9 text-base text-slate-900 sm:text-sm',
        'focus:border-brand-700 focus:outline-2 focus:outline-brand-700/25 aria-invalid:border-red-600',
        className,
      )}
      {...props}
    />
  );
});
