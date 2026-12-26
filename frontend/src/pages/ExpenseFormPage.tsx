import { useRef, useState, type ChangeEvent, type FormEvent } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Link, useNavigate, useParams } from 'react-router-dom';
import { Paperclip, Save, X } from 'lucide-react';
import { api, apiOnce, ApiError, apiPage, apiUpload, newKey } from '../api';
import { Button } from '../components/ui/button';
import { Card } from '../components/ui/card';
import { Input, Textarea } from '../components/ui/input';
import { Label } from '../components/ui/label';
import { PageHeader } from '../components/ui/page';
import { Select } from '../components/ui/select';
import { toMajorText, toMinor } from '../contracts';
import {
  categoryLabels,
  EXPENSE_CATEGORIES,
  RESPONSIBILITIES,
  responsibilityLabels,
  type ExpenseCategory,
  type ExpenseDetail,
  type Responsibility,
} from '../expenses';
import { useI18n } from '../i18n';
import { messageOf } from '../lib/errors';
import { FieldError, fieldErrors } from '../lib/fields';
import { useMe } from '../me';
import { methodLabels, PAYMENT_METHODS, today, type PaymentMethod } from '../payments';
import type { Unit } from '../units';

const FIELDS = ['unit_id', 'spent_on', 'category', 'amount', 'supplier', 'method', 'note', 'responsibility', 'document_id'];

/** /expenses/new and /expenses/:id/edit: the same form, loaded with the expense when editing. */
export function ExpenseFormPage() {
  const { id } = useParams();
  const { t } = useI18n();
  const expense = useQuery({
    queryKey: ['expense', id],
    queryFn: () => api<ExpenseDetail>('GET', `expenses/${id}`),
    enabled: id !== undefined,
  });
  if (id !== undefined && !expense.data) {
    return <p className="text-sm text-slate-600">{expense.isError ? messageOf(expense.error, t('somethingWrong')) : t('loading')}</p>;
  }
  return <ExpenseForm existing={expense.data ?? null} />;
}

/**
 * Records or edits an expense (PLAN T7.2). When the renter is responsible the server bills them on the unit's active
 * contract; changing the amount, date, unit, category or who pays replaces an unpaid charge.
 */
function ExpenseForm({ existing }: { existing: ExpenseDetail | null }) {
  const { t } = useI18n();
  const navigate = useNavigate();
  const client = useQueryClient();
  const currency = useMe().data?.current?.currency ?? 'EGP';
  const units = useQuery({ queryKey: ['units', 'picker'], queryFn: () => apiPage<Unit>('units?per_page=100') });
  const [unit, setUnit] = useState(existing?.unit?.id ?? '');
  const [spentOn, setSpentOn] = useState(existing?.spent_on ?? today());
  const [category, setCategory] = useState<ExpenseCategory | ''>(existing?.category ?? '');
  const [amount, setAmount] = useState(existing ? toMajorText(existing.amount.amount) : '');
  const [responsibility, setResponsibility] = useState<Responsibility>(existing?.responsibility ?? 'owner');
  const [supplier, setSupplier] = useState(existing?.supplier ?? '');
  const [method, setMethod] = useState<PaymentMethod | ''>(existing?.method ?? '');
  const [note, setNote] = useState(existing?.note ?? '');
  const [invoice, setInvoice] = useState<{ id: string; name: string } | null>(null);
  const [uploading, setUploading] = useState(false);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [problem, setProblem] = useState<string | null>(null);
  const [key, setKey] = useState(newKey);
  const files = useRef<HTMLInputElement>(null);
  const changed = () => setKey(newKey());
  const describe = (field: string) => (errors[field] ? `expense-${field}-error` : undefined);
  const pickable = (units.data?.data ?? []).filter((item) => item.archived_at === null || item.id === existing?.unit?.id);

  const upload = async (event: ChangeEvent<HTMLInputElement>) => {
    const file = event.target.files?.[0];
    event.target.value = '';
    if (!file) return;
    setProblem(null);
    setUploading(true);
    try {
      const document = await apiUpload<{ id: string }>('documents', file, { type: 'expense_invoice' });
      changed();
      setInvoice({ id: document.id, name: file.name });
      setErrors(({ document_id: _dropped, ...rest }) => rest);
    } catch (error) {
      const fields = fieldErrors(error, t);
      setErrors((current) => ({ ...current, document_id: fields?.file ?? messageOf(error, t('uploadFailed')) }));
    } finally {
      setUploading(false);
    }
  };

  const save = useMutation({
    mutationFn: () => {
      const body = {
        unit_id: unit,
        spent_on: spentOn,
        category,
        amount: { amount: toMinor(amount) ?? -1, currency },
        responsibility,
        supplier: supplier.trim() === '' ? null : supplier.trim(),
        method: method === '' ? null : method,
        note: note.trim() === '' ? null : note.trim(),
        document_id: invoice?.id ?? null,
      };
      return existing
        ? apiOnce<ExpenseDetail>('PUT', `expenses/${existing.id}`, body, key)
        : apiOnce<ExpenseDetail>('POST', 'expenses', body, key);
    },
    onSuccess: (saved) => {
      client.setQueryData(['expense', saved.id], saved);
      void client.invalidateQueries({ queryKey: ['expenses'] });
      void client.invalidateQueries({ queryKey: ['charges'] });
      void client.invalidateQueries({ queryKey: ['contract'] });
      void client.invalidateQueries({ queryKey: ['statement'] });
      navigate(`/expenses/${saved.id}`);
    },
    onError: (error) => {
      const fields = fieldErrors(error, t);
      if (fields) {
        const raw = error instanceof ApiError ? (error.details.fields as Record<string, string>) : {};
        if (raw.spent_on === 'too_large') fields.spent_on = t('spentOnFuture');
        if (raw.responsibility === 'no_active_contract') fields.responsibility = t('noActiveContract');
        if (raw.unit_id === 'not_allowed') fields.unit_id = t('unitArchivedChoose');
        if (fields.category && category === '') fields.category = t('fieldRequired');
        if (fields.amount && amount.trim() === '') fields.amount = t('fieldRequired');
        const other = Object.keys(fields).find((field) => !FIELDS.includes(field));
        setProblem(other ? fields[other] : t('fixFields'));
        setErrors(fields);
        return;
      }
      setProblem(messageOf(error, t('somethingWrong')));
    },
    meta: { silent: true },
  });

  const submit = (event: FormEvent) => {
    event.preventDefault();
    setErrors({});
    setProblem(null);
    save.mutate();
  };
  const edit = <T,>(set: (value: T) => void) => (value: T) => {
    changed();
    set(value);
  };

  return (
    <section className="flex max-w-2xl flex-col gap-4">
      <PageHeader
        title={existing ? t('editExpense') : t('newExpense')}
        back={existing ? { to: `/expenses/${existing.id}`, label: t('back') } : { to: '/expenses', label: t('expenses') }}
      />
      <Card className="p-4">
        <form onSubmit={submit} noValidate className="grid gap-4 sm:grid-cols-2">
          <div>
            <Label htmlFor="expense-unit">{t('unitLabel')}</Label>
            <Select
              id="expense-unit"
              value={unit}
              onChange={(event) => edit(setUnit)(event.target.value)}
              aria-invalid={errors.unit_id ? true : undefined}
              aria-describedby={describe('unit_id')}
            >
              <option value="">{t('chooseUnit')}</option>
              {pickable.map((item) => (
                <option key={item.id} value={item.id}>
                  {item.name}
                </option>
              ))}
            </Select>
            <FieldError id="expense-unit_id-error" message={errors.unit_id} />
          </div>
          <div>
            <Label htmlFor="expense-spent-on">{t('spentOn')}</Label>
            <Input
              id="expense-spent-on"
              type="date"
              max={today()}
              value={spentOn}
              onChange={(event) => edit(setSpentOn)(event.target.value)}
              aria-invalid={errors.spent_on ? true : undefined}
              aria-describedby={describe('spent_on')}
            />
            <FieldError id="expense-spent_on-error" message={errors.spent_on} />
          </div>
          <div>
            <Label htmlFor="expense-category">{t('expenseCategory')}</Label>
            <Select
              id="expense-category"
              value={category}
              onChange={(event) => edit(setCategory)(event.target.value as ExpenseCategory | '')}
              aria-invalid={errors.category ? true : undefined}
              aria-describedby={describe('category')}
            >
              <option value="">{t('chooseCategory')}</option>
              {EXPENSE_CATEGORIES.map((value) => (
                <option key={value} value={value}>
                  {t(categoryLabels[value])}
                </option>
              ))}
            </Select>
            <FieldError id="expense-category-error" message={errors.category} />
          </div>
          <div>
            <Label htmlFor="expense-amount">{t('amount')}</Label>
            <Input
              id="expense-amount"
              inputMode="decimal"
              dir="ltr"
              value={amount}
              onChange={(event) => edit(setAmount)(event.target.value)}
              aria-invalid={errors.amount ? true : undefined}
              aria-describedby={describe('amount')}
            />
            <FieldError id="expense-amount-error" message={errors.amount} />
          </div>
          <fieldset className="sm:col-span-2" aria-describedby={describe('responsibility') ?? 'expense-who-hint'}>
            <legend className="mb-1 text-sm font-medium">{t('whoPays')}</legend>
            <div className="flex flex-wrap gap-4">
              {RESPONSIBILITIES.map((value) => (
                <label key={value} className="flex items-center gap-2 text-sm">
                  <input
                    type="radio"
                    name="expense-responsibility"
                    value={value}
                    checked={responsibility === value}
                    onChange={() => edit(setResponsibility)(value)}
                  />
                  {t(responsibilityLabels[value])}
                </label>
              ))}
            </div>
            <p id="expense-who-hint" className="mt-1 text-xs text-slate-500">
              {responsibility === 'renter' ? t('billedToRenterHint') : responsibility === 'shared' ? t('sharedHint') : t('paidByOwnerHint')}
            </p>
            <FieldError id="expense-responsibility-error" message={errors.responsibility} />
          </fieldset>
          <div>
            <Label htmlFor="expense-supplier" optional>{t('supplier')}</Label>
            <Input
              id="expense-supplier"
              maxLength={190}
              value={supplier}
              onChange={(event) => edit(setSupplier)(event.target.value)}
              aria-invalid={errors.supplier ? true : undefined}
              aria-describedby={describe('supplier')}
            />
            <FieldError id="expense-supplier-error" message={errors.supplier} />
          </div>
          <div>
            <Label htmlFor="expense-method">{t('paymentMethod')}</Label>
            <Select id="expense-method" value={method} onChange={(event) => edit(setMethod)(event.target.value as PaymentMethod | '')}>
              <option value="">{t('notSpecified')}</option>
              {PAYMENT_METHODS.map((value) => (
                <option key={value} value={value}>
                  {t(methodLabels[value])}
                </option>
              ))}
            </Select>
          </div>
          <div className="sm:col-span-2">
            <Label htmlFor="expense-note" optional>{t('expenseNote')}</Label>
            <Textarea
              id="expense-note"
              rows={3}
              maxLength={1000}
              value={note}
              onChange={(event) => edit(setNote)(event.target.value)}
              aria-invalid={errors.note ? true : undefined}
              aria-describedby={describe('note')}
            />
            <FieldError id="expense-note-error" message={errors.note} />
          </div>
          <div className="sm:col-span-2">
            <span className="mb-1 block text-sm font-medium">{t('invoice')}</span>
            {existing && existing.documents.length > 0 ? (
              <p className="mb-2 text-xs text-slate-500">{t('invoicesAttached')} {existing.documents.length}</p>
            ) : null}
            {invoice ? (
              <p className="flex items-center gap-2 text-sm">
                <Paperclip className="size-4" aria-hidden />
                <span className="truncate">{invoice.name}</span>
                <Button
                  type="button"
                  variant="ghost"
                  aria-label={`${t('removeFile')} ${invoice.name}`}
                  onClick={() => {
                    changed();
                    setInvoice(null);
                  }}
                >
                  <X className="size-4" aria-hidden />
                </Button>
              </p>
            ) : (
              <Button type="button" variant="outline" disabled={uploading} onClick={() => files.current?.click()}>
                <Paperclip className="size-4" aria-hidden />
                {uploading ? t('uploading') : t('attachInvoice')}
              </Button>
            )}
            <input
              ref={files}
              type="file"
              className="hidden"
              accept="application/pdf,image/jpeg,image/png,image/webp"
              aria-label={t('attachInvoice')}
              onChange={upload}
            />
            <FieldError id="expense-document_id-error" message={errors.document_id} />
          </div>
          {problem ? (
            <p role="alert" className="text-sm text-red-700 sm:col-span-2">
              {problem}
            </p>
          ) : null}
          <div className="flex gap-2 sm:col-span-2">
            <Button type="submit" disabled={save.isPending || uploading}>
              <Save className="size-4" aria-hidden />
              {t('save')}
            </Button>
            <Button type="button" variant="outline" asChild>
              <Link to={existing ? `/expenses/${existing.id}` : '/expenses'}>{t('cancel')}</Link>
            </Button>
          </div>
        </form>
      </Card>
    </section>
  );
}
