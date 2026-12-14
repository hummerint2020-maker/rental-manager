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
  created_at: string | null;
};

/** Today as YYYY-MM-DD on this device; the server refuses a later date in the account's time zone. */
export function today(): string {
  const now = new Date();
  const pad = (value: number) => String(value).padStart(2, '0');
  return `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}`;
}
