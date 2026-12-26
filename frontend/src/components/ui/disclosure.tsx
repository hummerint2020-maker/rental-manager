import type { ReactNode } from 'react';
import { ChevronDown } from 'lucide-react';
import { cn } from '../../lib/utils';

/** Fields most people skip, behind one line that says what is inside. */
export function Disclosure({
  id,
  title,
  hint,
  open,
  onToggle,
  children,
}: {
  id: string;
  title: string;
  hint?: string;
  open: boolean;
  onToggle: (open: boolean) => void;
  children: ReactNode;
}) {
  return (
    <div className="rounded-xl border border-slate-200">
      <button
        type="button"
        aria-expanded={open}
        aria-controls={id}
        onClick={() => onToggle(!open)}
        className="flex min-h-12 w-full items-center justify-between gap-3 rounded-xl px-4 py-3 text-start hover:bg-slate-50"
      >
        <span className="flex flex-col gap-0.5">
          <span className="font-bold text-slate-900">{title}</span>
          {hint ? <span className="text-xs text-slate-600">{hint}</span> : null}
        </span>
        <ChevronDown className={cn('size-5 shrink-0 text-slate-500', open && 'rotate-180')} aria-hidden />
      </button>
      {open ? (
        <div id={id} className="flex flex-col gap-4 border-t border-slate-100 p-4">
          {children}
        </div>
      ) : null}
    </div>
  );
}
