import { useState, type FormEvent, type ReactNode } from 'react';
import { ListFilter, Search } from 'lucide-react';
import { useI18n } from '../../i18n';
import { cn } from '../../lib/utils';
import { Button } from './button';
import { Input } from './input';

type Props = {
  /** How many filters are set; shown on the phone button so a short list is never a surprise. */
  active: number;
  search?: { id: string; label: string; value: string; onSearch: (value: string) => void; ltr?: boolean };
  children?: ReactNode;
};

/** Search and filters above a list. On a phone the filters stay behind a button, so the list itself comes first. */
export function Filters({ active, search, children }: Props) {
  const { t } = useI18n();
  const [open, setOpen] = useState(false);
  const [text, setText] = useState(search?.value ?? '');
  const submit = (event: FormEvent) => {
    event.preventDefault();
    search?.onSearch(text.trim());
  };
  return (
    <div className="flex flex-col gap-3 lg:flex-row lg:items-end">
      <div className="flex gap-2 lg:min-w-72 lg:grow">
        {search ? (
          <form onSubmit={submit} role="search" className="relative grow">
            <label htmlFor={search.id} className="sr-only">
              {search.label}
            </label>
            <Input
              id={search.id}
              type="search"
              enterKeyHint="search"
              placeholder={search.label}
              dir={search.ltr && text ? 'ltr' : undefined}
              className="pe-12"
              value={text}
              onChange={(event) => {
                setText(event.target.value);
                if (event.target.value === '' && search.value !== '') search.onSearch('');
              }}
            />
            <button
              type="submit"
              aria-label={t('search')}
              className="absolute inset-y-0 end-0 grid w-11 place-items-center rounded-e-lg text-slate-500 hover:text-brand-800"
            >
              <Search className="size-5" aria-hidden />
            </button>
          </form>
        ) : null}
        {children ? (
          <Button
            type="button"
            variant="outline"
            className={cn('lg:hidden', !search && 'grow justify-start')}
            aria-expanded={open}
            onClick={() => setOpen(!open)}
          >
            <ListFilter className="size-4" aria-hidden />
            {t('filters')}
            {active > 0 ? (
              <span className="grid size-5 place-items-center rounded-full bg-brand-700 text-xs text-white">{active}</span>
            ) : null}
          </Button>
        ) : null}
      </div>
      {children ? (
        <div
          className={cn(
            'grid-cols-1 items-end gap-3 sm:grid-cols-2 lg:flex lg:flex-wrap [&>div]:lg:min-w-40',
            open ? 'grid rounded-2xl border border-slate-200 bg-white p-4 lg:rounded-none lg:border-0 lg:bg-transparent lg:p-0' : 'hidden',
          )}
        >
          {children}
        </div>
      ) : null}
    </div>
  );
}

/** A yes-or-no filter, the same height as the fields beside it. */
export function FilterCheck({ checked, onChange, children }: { checked: boolean; onChange: (on: boolean) => void; children: ReactNode }) {
  return (
    <label className="flex min-h-11 items-center gap-2 text-sm text-slate-700">
      <input
        type="checkbox"
        checked={checked}
        onChange={(event) => onChange(event.target.checked)}
        className="size-5 accent-brand-700"
      />
      {children}
    </label>
  );
}
