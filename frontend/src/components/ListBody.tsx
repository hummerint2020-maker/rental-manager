import type { ReactNode } from 'react';
import { SearchX, type LucideIcon } from 'lucide-react';
import { useI18n } from '../i18n';
import { pagesOf } from '../lib/list';
import { Button } from './ui/button';
import { Card } from './ui/card';
import { EmptyState, List, ListSkeleton, Pagination } from './ui/page';

type Props<T> = {
  /** The page of rows, or undefined while it loads. */
  result: { data: T[]; meta: { total: number } } | undefined;
  failed?: boolean;
  list: { page: number; goTo: (page: number) => void; filtered?: boolean; clear?: () => void };
  empty: { icon: LucideIcon; title: string; hint?: string; action?: ReactNode };
  children: (row: T) => ReactNode;
};

/** The rows of a list page: loading, nothing yet, nothing matching, or the rows with paging. */
export function ListBody<T>({ result, failed = false, list, empty, children }: Props<T>) {
  const { t } = useI18n();
  if (!result) {
    return <Card className="p-0 sm:p-0">{failed ? <p className="p-6 text-sm text-slate-600">{t('somethingWrong')}</p> : <ListSkeleton />}</Card>;
  }
  if (result.data.length === 0) {
    return (
      <Card className="p-0 sm:p-0">
        {list.filtered && list.clear ? (
          <EmptyState icon={SearchX} title={t('noMatches')}>
            <Button variant="outline" onClick={list.clear}>
              {t('clearFilters')}
            </Button>
          </EmptyState>
        ) : (
          <EmptyState icon={empty.icon} title={empty.title} hint={empty.hint}>
            {empty.action}
          </EmptyState>
        )}
      </Card>
    );
  }
  return (
    <>
      <List>{result.data.map(children)}</List>
      <Pagination page={list.page} pages={pagesOf(result.meta.total)} onGo={list.goTo} />
    </>
  );
}
