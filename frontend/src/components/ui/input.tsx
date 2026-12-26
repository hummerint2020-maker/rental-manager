import { forwardRef, type InputHTMLAttributes, type TextareaHTMLAttributes } from 'react';
import { cn } from '../../lib/utils';

export const Input = forwardRef<HTMLInputElement, InputHTMLAttributes<HTMLInputElement>>(function Input(
  { className, ...props },
  ref,
) {
  return (
    <input
      ref={ref}
      className={cn(
        // 16px on phones: iOS zooms the page into any smaller field.
        'block min-h-11 w-full rounded-lg border border-slate-300 bg-white px-3 text-start text-base text-slate-900 sm:text-sm',
        'placeholder:text-slate-500 focus:border-brand-700 focus:outline-2 focus:outline-brand-700/25',
        'read-only:bg-slate-50 aria-invalid:border-red-600',
        // A value written with dir="ltr" (a number, a phone) still starts at the reader's side in Arabic.
        'rtl:[&[dir=ltr]]:text-end',
        className,
      )}
      {...props}
    />
  );
});

export const Textarea = forwardRef<HTMLTextAreaElement, TextareaHTMLAttributes<HTMLTextAreaElement>>(function Textarea(
  { className, ...props },
  ref,
) {
  return (
    <textarea
      ref={ref}
      className={cn(
        'block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-start text-base text-slate-900 sm:text-sm',
        'placeholder:text-slate-500 focus:border-brand-700 focus:outline-2 focus:outline-brand-700/25 aria-invalid:border-red-600',
        className,
      )}
      {...props}
    />
  );
});
