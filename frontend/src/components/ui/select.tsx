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
      className={cn('min-h-10 w-full rounded-md border border-slate-300 bg-white ps-3 pe-8 text-sm', className)}
      {...props}
    />
  );
});
