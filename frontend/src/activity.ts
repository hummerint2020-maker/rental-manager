import { formatDate, formatMoney } from './contracts';
import { categoryLabels, type ExpenseCategory } from './expenses';
import type { Locale, MessageKey } from './i18n';
import { maintenanceStatusLabels, type MaintenanceStatus } from './maintenance';

/** A row of GET /activity (PLAN T8.4): one thing that happened on a unit, renter or contract. */
export type ActivityEntry = {
  id: string;
  type: string;
  data: Record<string, string | number | boolean>;
  occurred_at: string;
};

export const activityLabels: Record<string, MessageKey> = {
  contract_activated: 'activityContractActivated',
  contract_amended: 'activityContractAmended',
  contract_terminated: 'activityContractTerminated',
  contract_closed: 'activityContractClosed',
  contract_renewed: 'activityContractRenewed',
  charge_added: 'activityChargeAdded',
  payment_recorded: 'activityPaymentRecorded',
  payment_reversed: 'activityPaymentReversed',
  deposit_settled: 'activityDepositSettled',
  expense_recorded: 'activityExpenseRecorded',
  maintenance_reported: 'activityMaintenanceReported',
  maintenance_updated: 'activityMaintenanceUpdated',
};

const text = (value: unknown): string | null => (typeof value === 'string' && value !== '' ? value : null);

/** The staff page an entry opens, or null when it has none. */
export function activityLink(entry: ActivityEntry): string | null {
  const data = entry.data;
  switch (entry.type) {
    case 'contract_renewed':
      return text(data.renewal_id) ? `/contracts/${data.renewal_id}` : null;
    case 'payment_recorded':
    case 'payment_reversed':
      return text(data.transaction_id) ? `/payments/${data.transaction_id}` : null;
    case 'deposit_settled':
      return text(data.settlement_id) ? `/deposit-settlements/${data.settlement_id}` : null;
    case 'expense_recorded':
      return text(data.expense_id) ? `/expenses/${data.expense_id}` : null;
    case 'maintenance_reported':
    case 'maintenance_updated':
      return text(data.request_id) ? `/maintenance/${data.request_id}` : null;
    default:
      return text(data.contract_id) ? `/contracts/${data.contract_id}` : null;
  }
}

/** The second line of an entry: dates, an amount, a title or a status; empty when the data holds none. */
export function activityDetail(entry: ActivityEntry, t: (key: MessageKey) => string, locale: Locale): string {
  const data = entry.data;
  const currency = text(data.currency);
  const money = (value: unknown) =>
    typeof value === 'number' && currency ? formatMoney({ amount: value, currency }, locale) : null;
  const date = (value: unknown) => (text(value) ? formatDate(value as string, locale) : null);
  const parts: string[] = [];
  if (typeof data.title === 'string') parts.push(data.title);
  if (typeof data.status === 'string' && data.status in maintenanceStatusLabels) {
    parts.push(t(maintenanceStatusLabels[data.status as MaintenanceStatus]));
  }
  if (typeof data.category === 'string' && data.category in categoryLabels) {
    parts.push(t(categoryLabels[data.category as ExpenseCategory]));
  }
  const start = date(data.start_date);
  const end = date(data.end_date);
  if (start && end) parts.push(`${start} – ${end}`);
  else if (start) parts.push(t('activityFrom').replace('{date}', start));
  const effective = date(data.effective_date);
  if (effective) parts.push(t('activityFrom').replace('{date}', effective));
  const terminated = date(data.termination_date);
  if (terminated) parts.push(terminated);
  const amount = money(data.amount);
  if (amount) parts.push(amount);
  const refund = money(data.refund);
  if (refund) parts.push(t('activityRefund').replace('{amount}', refund));
  return parts.join(' · ');
}
