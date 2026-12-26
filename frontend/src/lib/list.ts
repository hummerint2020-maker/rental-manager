import { useSearchParams } from 'react-router-dom';

export const PER_PAGE = 25;

/** A list page whose filters and page number live in the address, so Back returns to the same list. */
export function useListParams(names: readonly string[], defaults: Record<string, string> = {}) {
  const [params, setParams] = useSearchParams();
  const page = Math.max(1, Number(params.get('page') ?? '1') || 1);
  const get = (name: string) => params.get(name) ?? defaults[name] ?? '';
  const query = new URLSearchParams();
  for (const name of names) {
    const value = get(name);
    if (value && value !== 'all') query.set(name, value);
  }
  query.set('page', String(page));
  query.set('per_page', String(PER_PAGE));
  return {
    page,
    get,
    query: query.toString(),
    /** How many filters differ from what the page opens with (the search box counts itself). */
    active: names.filter((name) => name !== 'q' && name !== 'number' && params.get(name) !== null && params.get(name) !== defaults[name]).length,
    filtered: names.some((name) => params.get(name) !== null),
    set: (name: string, value: string) => {
      const next = new URLSearchParams(params);
      next.delete('page');
      if (value) next.set(name, value);
      else next.delete(name);
      setParams(next);
    },
    goTo: (target: number) => {
      const next = new URLSearchParams(params);
      next.set('page', String(target));
      setParams(next);
    },
    clear: () => setParams(new URLSearchParams()),
  };
}

export function pagesOf(total: number | undefined): number {
  return Math.max(1, Math.ceil((total ?? 0) / PER_PAGE));
}
