import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Link, useNavigate, useParams } from 'react-router-dom';
import { Archive, ArchiveRestore, Pencil, Trash2 } from 'lucide-react';
import { api, apiOnce, ApiError, newKey } from '../api';
import { ProofViewer } from '../components/ProofViewer';
import { ConfirmDialog } from '../components/ui/alert-dialog';
import { Button } from '../components/ui/button';
import { Card } from '../components/ui/card';
import { chargeTypeLabels, formatDate, formatMoney } from '../contracts';
import { categoryLabels, responsibilityLabels, type ExpenseDetail } from '../expenses';
import { useI18n, type MessageKey } from '../i18n';
import { messageOf } from '../lib/errors';
import { useMe } from '../me';
import { methodLabels } from '../payments';

const chargeStatusLabels: Record<string, MessageKey> = {
  open: 'chargeOpenStatus',
  settled: 'chargeSettledStatus',
  cancelled: 'chargeCancelledStatus',
  waived: 'chargeWaived',
};

/** One expense (PLAN T7.2): what was spent, the renter's charge if any, the invoices, and archive or delete. */
export function ExpenseDetailPage() {
  const { id = '' } = useParams();
  const { t, locale } = useI18n();
  const navigate = useNavigate();
  const client = useQueryClient();
  const permissions = useMe().data?.current?.permissions ?? [];
  const canManage = permissions.includes('expenses.manage');
  const canSeeFiles = permissions.includes('documents.view');
  const [problem, setProblem] = useState<string | null>(null);
  const expense = useQuery({ queryKey: ['expense', id], queryFn: () => api<ExpenseDetail>('GET', `expenses/${id}`) });
  const refresh = () => {
    void client.invalidateQueries({ queryKey: ['expenses'] });
    void client.invalidateQueries({ queryKey: ['charges'] });
    void client.invalidateQueries({ queryKey: ['contract'] });
    void client.invalidateQueries({ queryKey: ['statement'] });
  };
  const failed = (error: unknown) =>
    setProblem(
      error instanceof ApiError && error.code === 'expense_charge_paid' ? t('expenseChargePaid') : messageOf(error, t('somethingWrong')),
    );
  const toggle = useMutation({
    mutationFn: (action: 'archive' | 'restore') => apiOnce<ExpenseDetail>('POST', `expenses/${id}/${action}`, {}, newKey()),
    onSuccess: (saved) => {
      client.setQueryData(['expense', id], saved);
      setProblem(null);
      refresh();
    },
    onError: failed,
    meta: { silent: true },
  });
  const remove = useMutation({
    mutationFn: () => apiOnce<null>('DELETE', `expenses/${id}`, undefined, newKey()),
    onSuccess: () => {
      client.removeQueries({ queryKey: ['expense', id] });
      refresh();
      navigate('/expenses');
    },
    onError: failed,
    meta: { silent: true },
  });

  if (!expense.data) {
    return <p className="text-sm text-slate-600">{expense.isError ? messageOf(expense.error, t('somethingWrong')) : t('loading')}</p>;
  }
  const item = expense.data;
  const facts: [string, string][] = [
    [t('unitLabel'), item.unit?.name ?? '—'],
    [t('spentOn'), formatDate(item.spent_on, locale)],
    [t('amount'), formatMoney(item.amount, locale)],
    [t('whoPays'), t(responsibilityLabels[item.responsibility])],
    [t('supplier'), item.supplier ?? '—'],
    [t('paymentMethod'), item.method ? t(methodLabels[item.method]) : '—'],
  ];

  return (
    <section className="flex max-w-3xl flex-col gap-4">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <h1 className="text-2xl font-bold">
          {t(categoryLabels[item.category])}
          {item.archived_at ? (
            <span className="ms-2 rounded bg-slate-100 px-2 py-0.5 align-middle text-xs font-medium text-slate-600">{t('archived')}</span>
          ) : null}
        </h1>
        {canManage ? (
          <div className="flex flex-wrap gap-2">
            <Button variant="outline" asChild>
              <Link to={`/expenses/${item.id}/edit`}>
                <Pencil className="size-4" aria-hidden />
                {t('edit')}
              </Link>
            </Button>
            {item.archived_at ? (
              <Button variant="outline" disabled={toggle.isPending} onClick={() => toggle.mutate('restore')}>
                <ArchiveRestore className="size-4" aria-hidden />
                {t('restore')}
              </Button>
            ) : (
              <Button variant="outline" disabled={toggle.isPending} onClick={() => toggle.mutate('archive')}>
                <Archive className="size-4" aria-hidden />
                {t('archive')}
              </Button>
            )}
            <ConfirmDialog
              trigger={
                <Button variant="outline" disabled={remove.isPending}>
                  <Trash2 className="size-4" aria-hidden />
                  {t('deleteExpense')}
                </Button>
              }
              title={t('deleteExpenseTitle')}
              description={item.charge ? t('deleteExpenseChargeHint') : t('deleteExpenseHint')}
              confirm={t('deleteExpense')}
              cancel={t('cancel')}
              onConfirm={() => remove.mutate()}
            />
          </div>
        ) : null}
      </div>

      {problem ? (
        <p role="alert" className="rounded-md bg-red-50 p-3 text-sm text-red-800">
          {problem}
        </p>
      ) : null}

      <Card className="p-4">
        <dl className="grid gap-3 sm:grid-cols-2">
          {facts.map(([label, value]) => (
            <div key={label}>
              <dt className="text-xs text-slate-500">{label}</dt>
              <dd className="font-medium">{value}</dd>
            </div>
          ))}
        </dl>
        {item.note ? <p className="mt-4 whitespace-pre-line text-sm text-slate-700">{item.note}</p> : null}
      </Card>

      {item.charge ? (
        <Card className="p-4">
          <h2 className="mb-2 font-semibold">{t('renterCharge')}</h2>
          <p className="text-sm">
            {t(chargeTypeLabels[item.charge.type] ?? 'chargeMaintenance')} · {formatMoney(item.charge.amount, locale)} ·{' '}
            {t('dueDate')} {formatDate(item.charge.due_date, locale)}
          </p>
          <p className="mt-1 text-xs text-slate-500">
            {t(chargeStatusLabels[item.charge.status] ?? 'chargeOpenStatus')} · {t('paid')} {formatMoney(item.charge.paid, locale)}
          </p>
        </Card>
      ) : null}

      {item.documents.length > 0 ? (
        <Card className="flex flex-col gap-3 p-4">
          <h2 className="font-semibold">{t('invoice')}</h2>
          {canSeeFiles ? (
            item.documents.map((document, index) => (
              <ProofViewer key={document.id} documentId={document.id} index={index} name={t('invoice')} />
            ))
          ) : (
            <p className="text-sm text-slate-600">{t('filesNotForRole')}</p>
          )}
        </Card>
      ) : null}
    </section>
  );
}
