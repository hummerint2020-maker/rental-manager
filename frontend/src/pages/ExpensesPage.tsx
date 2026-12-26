import { keepPreviousData, useQuery } from '@tanstack/react-query';
import { Link } from 'react-router-dom';
import { Plus, Wallet } from 'lucide-react';
import { apiPage, type PageMeta } from '../api';
import { ListBody } from '../components/ListBody';
import { Button } from '../components/ui/button';
import { FilterCheck, Filters } from '../components/ui/filters';
import { Badge, ListRow, PageHeader } from '../components/ui/page';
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
import { useListParams } from '../lib/list';
import { useMe } from '../me';
import type { Unit } from '../units';

const FILTERS = ['unit_id', 'category', 'responsibility', 'from', 'to', 'archived'] as const;

type Board = { data: ExpenseSummary[]; meta: PageMeta & { sum: Money } };

/** The expense board (PLAN T7.2): newest first, filtered by unit, category, who pays and date, with the total. */
export function ExpensesPage() {
  const { t, locale } = useI18n();
  const canManage = (useMe().data?.current?.permissions ?? []).includes('expenses.manage');
  const list = useListParams(FILTERS);
  const units = useQuery({ queryKey: ['units', 'picker'], queryFn: () => apiPage<Unit>('units?per_page=100') });
  const expenses = useQuery({
    queryKey: ['expenses', list.query],
    queryFn: async (): Promise<Board> => {
      const { data, meta } = await apiPage<ExpenseSummary>(`expenses?${list.query}`);
      return { data, meta: meta as Board['meta'] };
    },
    placeholderData: keepPreviousData,
  });
  const add = canManage ? (
    <Button asChild>
      <Link to="/expenses/new">
        <Plus className="size-4" aria-hidden />
        {t('newExpense')}
      </Link>
    </Button>
  ) : null;
  const empty = expenses.data?.data.length === 0 && !list.filtered;

  return (
    <section className="flex flex-col gap-4">
      <PageHeader title={t('expenses')}>{empty ? null : add}</PageHeader>

      <Filters active={list.active}>
        <div>
          <Label htmlFor="expenses-unit">{t('unitLabel')}</Label>
          <Select id="expenses-unit" value={list.get('unit_id')} onChange={(event) => list.set('unit_id', event.target.value)}>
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
            value={list.get('category')}
            onChange={(event) => list.set('category', event.target.value)}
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
            value={list.get('responsibility')}
            onChange={(event) => list.set('responsibility', event.target.value)}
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
          <Input id="expenses-from" type="date" value={list.get('from')} onChange={(event) => list.set('from', event.target.value)} />
        </div>
        <div>
          <Label htmlFor="expenses-to">{t('toDate')}</Label>
          <Input id="expenses-to" type="date" value={list.get('to')} onChange={(event) => list.set('to', event.target.value)} />
        </div>
        <FilterCheck checked={list.get('archived') === '1'} onChange={(on) => list.set('archived', on ? '1' : '')}>
          {t('showArchivedExpenses')}
        </FilterCheck>
      </Filters>

      {expenses.data && expenses.data.data.length > 0 ? (
        <p className="text-sm text-slate-700">
          {t('expensesTotal')}: <strong>{formatMoney(expenses.data.meta.sum, locale)}</strong>
        </p>
      ) : null}

      <ListBody
        result={expenses.data}
        failed={expenses.isError}
        list={list}
        empty={{ icon: Wallet, title: t('noExpensesYet'), hint: t('noExpensesHint'), action: add }}
      >
        {(expense) => (
          <ListRow
            key={expense.id}
            to={`/expenses/${expense.id}`}
            title={`${t(categoryLabels[expense.category])} · ${expense.unit?.name ?? '—'}`}
            meta={`${formatDate(expense.spent_on, locale)}${expense.supplier ? ` · ${expense.supplier}` : ''}`}
            value={formatMoney(expense.amount, locale)}
            badge={<Badge>{t(responsibilityLabels[expense.responsibility])}</Badge>}
          />
        )}
      </ListBody>
    </section>
  );
}
