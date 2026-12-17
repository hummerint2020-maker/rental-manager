import type { MessageKey } from './i18n';
import type { Money } from './contracts';

export const PAYMENT_METHODS = ['instapay', 'bank_transfer', 'wallet', 'cash', 'other'] as const;
export type PaymentMethod = (typeof PAYMENT_METHODS)[number];

export const methodLabels: Record<PaymentMethod, MessageKey> = {
  instapay: 'methodInstapay',
  bank_transfer: 'methodBankTransfer',
  wallet: 'methodWallet',
  cash: 'methodCash',
  other: 'methodOther',
};

/** A charge as GET /charges lists it. */
export type ChargeItem = {
  id: string;
  type: string;
  status: string;
  state: string;
  period_start: string | null;
  period_end: string | null;
  due_date: string;
  amount: Money;
  paid: Money;
  remaining: Money;
  partially_paid: boolean;
  description: string | null;
};

export type Payment = {
  id: string;
  status: 'posted' | 'reversed';
  renter: { id: string; name: string } | null;
  amount: Money;
  received_on: string;
  method: PaymentMethod | null;
  reference: string | null;
  allocated: Money;
  unallocated: Money;
  allocations: {
    charge: Pick<ChargeItem, 'id' | 'type' | 'period_start' | 'period_end' | 'due_date' | 'description'> | null;
    amount: Money;
    reversed: boolean;
  }[];
  receipt: { id: string; number: string; status: 'issued' | 'voided' } | null;
  created_at: string | null;
};

/** Today as YYYY-MM-DD on this device; the server refuses a later date in the account's time zone. */
export function today(): string {
  const now = new Date();
  const pad = (value: number) => String(value).padStart(2, '0');
  return `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}`;
}

export const RECEIPT_STATUSES = ['issued', 'voided'] as const;
export type ReceiptStatus = (typeof RECEIPT_STATUSES)[number];
export const receiptStatusLabels: Record<ReceiptStatus, MessageKey> = { issued: 'receiptIssued', voided: 'receiptVoided' };

export type ReceiptSummary = {
  id: string;
  number: string;
  status: ReceiptStatus;
  renter: { id: string | null; name: string | null };
  payment_id: string | null;
  received_on: string;
  amount: Money;
  issued_at: string;
  voided_at: string | null;
};

/** What the receipt prints, frozen when it was issued; amounts are minor units of `currency`. */
export type ReceiptSnapshot = {
  version: number;
  number: string;
  issued_on: string;
  issuer: { name: string | null; locale: string };
  renter: { id: string; name: string };
  contracts: { id: string; unit: string | null }[];
  payment: { id: string; received_on: string; method: PaymentMethod | null; reference: string | null };
  currency: string;
  amount: number;
  lines: {
    charge_id: string;
    type: string;
    description: string | null;
    period_start: string | null;
    period_end: string | null;
    due_date: string;
    contract_id: string | null;
    unit: string | null;
    amount: number;
  }[];
  unallocated: number;
  approved_at: string;
  approved_by: string | null;
  replaces: string | null;
};

export type Receipt = ReceiptSummary & {
  void_reason: string | null;
  snapshot: ReceiptSnapshot;
  /** The receipt issued when the voided one's payment was recorded again. */
  replaced_by: { id: string; number: string } | null;
  /** The public check link (PLAN T12.1); null unless the plan has `receipts.qr`. */
  verify_url?: string | null;
};

export type StatementCharge = {
  id: string;
  type: string;
  description: string | null;
  period_start: string | null;
  period_end: string | null;
  due_date: string;
};

/** One line of a renter statement (PLAN T5.8); `balance` is what the renter owes after it. */
export type StatementLine = {
  date: string;
  kind: string;
  debit: Money | null;
  credit: Money | null;
  balance: Money;
  charge: StatementCharge | null;
  transaction: { id: string; kind: string; method: PaymentMethod | null; reference: string | null } | null;
  charges: (StatementCharge & { amount: Money })[];
  reason: string | null;
};

export type Statement = {
  renter: { id: string; name: string };
  currency: string;
  from: string | null;
  to: string;
  opening_balance: Money;
  total_debit: Money;
  total_credit: Money;
  closing_balance: Money;
  lines: StatementLine[];
};
