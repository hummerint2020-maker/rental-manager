import { keepPreviousData, useQuery } from '@tanstack/react-query';
import { Link, useSearchParams } from 'react-router-dom';
import { ChevronLeft, ChevronRight, Plus } from 'lucide-react';
import { apiPage, type PageMeta } from '../api';
import { Button } from '../components/ui/button';
import { Card } from '../components/ui/card';
import { Input } from '../components/ui/input';
import { Label } from '../components/ui/label';
import { Select } from '../components/ui/select';
import { formatDate, formatMoney, type Money } from '../contracts';
import {
  categoryLabels,
  EXPENSE_CATEGORIES,
  RESPONSIBILITIES,
  responsibilityLabels,
  type ExpenseSummary,
} from '../expenses';
import { useI18n } from '../i18n';
import { useMe } from '../me';
import type { Unit } from '../units';

const PER_PAGE = 25;
const FILTERS = ['unit_id', 'category', 'responsibility', 'from', 'to', 'archived'] as const;

type Board = { data: ExpenseSummary[]; meta: PageMeta & { sum: Money } };

/** The expense board (PLAN T7.2): newest first, filtered by unit, category, who pays and date, with the total. */
export function ExpensesPage() {
  const { t, locale } = useI18n();
  const canManage = (useMe().data?.current?.permissions ?? []).includes('expenses.manage');
  const [params, setParams] = useSearchParams();
  const page = Math.max(1, Number(params.get('page') ?? '1') || 1);
  const query = new URLSearchParams();
  for (const name of FILTERS) {
    const value = params.get(name);
    if (value) query.set(name, value);
  }
  query.set('page', String(page));
  query.set('per_page', String(PER_PAGE));
  const units = useQuery({ queryKey: ['units', 'picker'], queryFn: () => apiPage<Unit>('units?per_page=100') });
  const expenses = useQuery({
    queryKey: ['expenses', query.toString()],
    queryFn: async (): Promise<Board> => {
      const { data, meta } = await apiPage<ExpenseSummary>(`expenses?${query.toString()}`);
      return { data, meta: meta as Board['meta'] };
    },
    placeholderData: keepPreviousData,
  });
  const total = expenses.data?.meta.total ?? 0;
  const pages = Math.max(1, Math.ceil(total / PER_PAGE));
  const filter = (name: (typeof FILTERS)[number], value: string) => {
    const next = new URLSearchParams(params);
    next.delete('page');
    if (value) next.set(name, value);
    else next.delete(name);
    setParams(next);
  };
  const goTo = (target: number) => {
    const next = new URLSearchParams(params);
    next.set('page', String(target));
    setParams(next);
  };

  return (
    <section className="flex flex-col gap-4">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <h1 className="text-2xl font-bold">{t('expenses')}</h1>
        {canManage ? (
          <Button asChild>
            <Link to="/expenses/new">
              <Plus className="size-4" aria-hidden />
              {t('newExpense')}
            </Link>
          </Button>
        ) : null}
      </div>

      <Card className="grid gap-4 p-4 sm:grid-cols-3">
        <div>
          <Label htmlFor="expenses-unit">{t('unitLabel')}</Label>
          <Select id="expenses-unit" value={params.get('unit_id') ?? ''} onChange={(event) => filter('unit_id', event.target.value)}>
            <option value="">{t('allUnits')}</option>
            {(units.data?.data ?? []).map((unit) => (
              <option key={unit.id} value={unit.id}>
                {unit.name}
              </option>
            ))}
          </Select>
        </div>
        <div>
          <Label htmlFor="expenses-category">{t('expenseCategory')}</Label>
          <Select
            id="expenses-category"
            value={params.get('category') ?? ''}
            onChange={(event) => filter('category', event.target.value)}
          >
            <option value="">{t('allCategories')}</option>
            {EXPENSE_CATEGORIES.map((value) => (
              <option key={value} value={value}>
                {t(categoryLabels[value])}
              </option>
            ))}
          </Select>
        </div>
        <div>
          <Label htmlFor="expenses-who">{t('whoPays')}</Label>
          <Select
            id="expenses-who"
            value={params.get('responsibility') ?? ''}
            onChange={(event) => filter('responsibility', event.target.value)}
          >
            <option value="">{t('anyone')}</option>
            {RESPONSIBILITIES.map((value) => (
              <option key={value} value={value}>
                {t(responsibilityLabels[value])}
              </option>
            ))}
          </Select>
        </div>
        <div>
          <Label htmlFor="expenses-from">{t('fromDate')}</Label>
          <Input id="expenses-from" type="date" value={params.get('from') ?? ''} onChange={(event) => filter('from', event.target.value)} />
        </div>
        <div>
          <Label htmlFor="expenses-to">{t('toDate')}</Label>
          <Input id="expenses-to" type="date" value={params.get('to') ?? ''} onChange={(event) => filter('to', event.target.value)} />
        </div>
        <label className="flex items-center gap-2 self-end pb-2 text-sm">
          <input
            type="checkbox"
            checked={params.get('archived') === '1'}
            onChange={(event) => filter('archived', event.target.checked ? '1' : '')}
          />
          {t('showArchivedExpenses')}
        </label>
      </Card>

      {expenses.data ? (
        <p className="text-sm text-slate-700">
          {t('expensesTotal')}: <strong>{formatMoney(expenses.data.meta.sum, locale)}</strong>
        </p>
      ) : null}

      <Card className="p-0">
        {expenses.data && expenses.data.data.length === 0 ? (
          <p className="p-6 text-sm text-slate-600">{t('noExpenses')}</p>
        ) : (
          <ul className="divide-y divide-slate-100">
            {(expenses.data?.data ?? []).map((expense) => (
              <li key={expense.id}>
                <Link to={`/expenses/${expense.id}`} className="flex flex-wrap items-center justify-between gap-2 px-4 py-3 hover:bg-slate-50">
                  <span className="flex flex-col">
                    <span className="font-medium">
                      {t(categoryLabels[expense.category])} · {expense.unit?.name ?? '—'}
                    </span>
                    <span className="text-xs text-slate-500">
                      {formatDate(expense.spent_on, locale)}
                      {expense.supplier ? ` · ${expense.supplier}` : ''}
                    </span>
                  </span>
                  <span className="flex items-center gap-2">
                    <span className="rounded bg-slate-100 px-2 py-0.5 text-xs text-slate-700">
                      {t(responsibilityLabels[expense.responsibility])}
                    </span>
                    <span className="font-medium">{formatMoney(expense.amount, locale)}</span>
                  </span>
                </Link>
              </li>
            ))}
          </ul>
        )}
      </Card>

      {pages > 1 ? (
        <nav aria-label={t('pagination')} className="flex items-center justify-between text-sm">
          <Button variant="outline" disabled={page <= 1} onClick={() => goTo(page - 1)}>
            <ChevronLeft className="size-4 rtl:-scale-x-100" aria-hidden />
            {t('previous')}
          </Button>
          <span>
            {page} / {pages}
          </span>
          <Button variant="outline" disabled={page >= pages} onClick={() => goTo(page + 1)}>
            {t('next')}
            <ChevronRight className="size-4 rtl:-scale-x-100" aria-hidden />
          </Button>
        </nav>
      ) : null}
    </section>
  );
}
