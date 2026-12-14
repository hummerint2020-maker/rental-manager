import { forwardRef, type InputHTMLAttributes } from 'react';
import { cn } from '../../lib/utils';

export const Input = forwardRef<HTMLInputElement, InputHTMLAttributes<HTMLInputElement>>(function Input(
  { className, ...props },
  ref,
) {
  return (
    <input
      ref={ref}
      className={cn(
        'block min-h-10 w-full rounded-md border border-slate-300 bg-white px-3 text-start text-slate-900',
        'placeholder:text-slate-400 focus:border-teal-700 focus:outline-2 focus:outline-teal-700/30',
        'aria-invalid:border-red-600',
        className,
      )}
      {...props}
    />
  );
});
