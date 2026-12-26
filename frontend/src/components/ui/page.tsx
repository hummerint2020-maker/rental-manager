import type { ReactNode } from 'react';
import { Link } from 'react-router-dom';
import { ArrowLeft, ChevronLeft, ChevronRight, type LucideIcon } from 'lucide-react';
import { useI18n } from '../../i18n';
import { cn } from '../../lib/utils';
import { Button } from './button';
import { Card } from './card';

/** The top of every page: where it leads back to, its title with a badge, and what can be done on it. */
export function PageHeader({
  title,
  back,
  badge,
  hint,
  children,
}: {
  title: ReactNode;
  back?: { to: string; label: string };
  badge?: ReactNode;
  hint?: ReactNode;
  children?: ReactNode;
}) {
  return (
    <header className="flex flex-col gap-1">
      {back ? <BackLink {...back} /> : null}
      <div className="flex flex-wrap items-center justify-between gap-x-4 gap-y-3">
        <div className="min-w-0">
          <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
            <h1 className="text-xl font-bold text-slate-900 sm:text-2xl">{title}</h1>
            {badge}
          </div>
          {hint ? <p className="text-sm text-slate-600">{hint}</p> : null}
        </div>
        {children ? <div className="flex flex-wrap gap-2">{children}</div> : null}
      </div>
    </header>
  );
}

export function BackLink({ to, label }: { to: string; label: string }) {
  return (
    <Link to={to} className="-ms-1 inline-flex min-h-9 items-center gap-1 self-start rounded-md px-1 text-sm text-slate-600 hover:text-brand-800">
      <ArrowLeft className="size-4 rtl:-scale-x-100" aria-hidden />
      {label}
    </Link>
  );
}

export type Tone = 'neutral' | 'good' | 'info' | 'warn' | 'bad';

const tones: Record<Tone, string> = {
  neutral: 'bg-slate-100 text-slate-700',
  good: 'bg-emerald-50 text-emerald-800',
  info: 'bg-sky-50 text-sky-800',
  warn: 'bg-amber-50 text-amber-800',
  bad: 'bg-red-50 text-red-800',
};

/** A state in one or two words; the same tone always means the same thing on every page. */
export function Badge({ tone = 'neutral', className, children }: { tone?: Tone; className?: string; children: ReactNode }) {
  return (
    <span className={cn('inline-flex shrink-0 items-center rounded-full px-2.5 py-0.5 text-xs whitespace-nowrap', tones[tone], className)}>
      {children}
    </span>
  );
}

/** Says what would be here and how to put it there, instead of a bare "nothing yet". */
export function EmptyState({
  icon: Icon,
  title,
  hint,
  children,
}: {
  icon: LucideIcon;
  title: string;
  hint?: string;
  children?: ReactNode;
}) {
  return (
    <div className="flex flex-col items-center gap-2 px-6 py-10 text-center">
      <span className="mb-1 grid size-12 place-items-center rounded-full bg-brand-50 text-brand-700">
        <Icon className="size-6" aria-hidden />
      </span>
      <p className="font-bold text-slate-900">{title}</p>
      {hint ? <p className="max-w-sm text-sm text-slate-600">{hint}</p> : null}
      {children ? <div className="mt-2 flex flex-wrap justify-center gap-2">{children}</div> : null}
    </div>
  );
}

/** Grey bars the size of the rows to come, so the page does not jump when they arrive. */
export function ListSkeleton({ rows = 5 }: { rows?: number }) {
  const { t } = useI18n();
  return (
    <div role="status" aria-label={t('loading')} className="divide-y divide-slate-100">
      {Array.from({ length: rows }, (_, index) => (
        <div key={index} className="flex items-center gap-4 px-4 py-4">
          <span className="h-4 w-2/5 animate-pulse rounded bg-slate-100" />
          <span className="ms-auto h-4 w-20 animate-pulse rounded bg-slate-100" />
        </div>
      ))}
    </div>
  );
}

/** A problem with the whole form or page (a field's own problem sits next to it). */
export function Problem({ children, className }: { children: ReactNode; className?: string }) {
  return children ? (
    <p role="alert" className={cn('rounded-lg bg-red-50 px-4 py-3 text-sm text-red-800', className)}>
      {children}
    </p>
  ) : null;
}

/** Previous and next under a list; nothing when it fits on one page. */
export function Pagination({ page, pages, onGo }: { page: number; pages: number; onGo: (page: number) => void }) {
  const { t } = useI18n();
  if (pages <= 1) return null;
  return (
    <nav aria-label={t('pagination')} className="flex items-center justify-between text-sm">
      <Button variant="outline" disabled={page <= 1} onClick={() => onGo(page - 1)}>
        <ChevronLeft className="size-4 rtl:-scale-x-100" aria-hidden />
        {t('previous')}
      </Button>
      <span className="text-slate-600">
        {page} / {pages}
      </span>
      <Button variant="outline" disabled={page >= pages} onClick={() => onGo(page + 1)}>
        {t('next')}
        <ChevronRight className="size-4 rtl:-scale-x-100" aria-hidden />
      </Button>
    </nav>
  );
}

/** One row of a list card: what it is and its details on the start side, the figure and state on the end side. */
export function ListRow({
  to,
  title,
  meta,
  value,
  badge,
}: {
  to: string;
  title: ReactNode;
  meta?: ReactNode;
  value?: ReactNode;
  badge?: ReactNode;
}) {
  return (
    <li>
      <Link to={to} className="flex items-center gap-3 px-4 py-3.5 hover:bg-slate-50 sm:px-5">
        <span className="flex min-w-0 grow flex-col gap-0.5">
          <span className="font-bold text-slate-900">{title}</span>
          {meta ? <span className="text-xs text-slate-600">{meta}</span> : null}
        </span>
        {value || badge ? (
          <span className="flex shrink-0 flex-col items-end gap-1 sm:flex-row-reverse sm:items-center sm:gap-4">
            {value ? <span className="font-bold tabular-nums text-slate-900">{value}</span> : null}
            {badge}
          </span>
        ) : null}
        <ChevronRight className="size-4 shrink-0 text-slate-400 rtl:-scale-x-100" aria-hidden />
      </Link>
    </li>
  );
}

export function List({ children }: { children: ReactNode }) {
  return (
    <Card className="overflow-hidden p-0 sm:p-0">
      <ul className="divide-y divide-slate-100">{children}</ul>
    </Card>
  );
}
