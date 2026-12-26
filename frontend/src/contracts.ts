import type { Tone } from './components/ui/page';
import type { Locale, MessageKey } from './i18n';
import { formatDay, intlLocale } from './lib/format';

export type Money = { amount: number; currency: string };

export const CONTRACT_STATUSES = ['draft', 'active', 'terminated', 'ended', 'discarded'] as const;
export type ContractStatus = (typeof CONTRACT_STATUSES)[number];
export type ContractState = ContractStatus | 'upcoming' | 'current' | 'expiring' | 'expired';
export const FREQUENCIES = [1, 3, 12] as const;
export const LATE_FEE_TYPES = ['none', 'fixed', 'percent'] as const;
export const INCREASE_TYPES = ['none', 'percent', 'fixed'] as const;
export type LateFeeType = (typeof LATE_FEE_TYPES)[number];
export type IncreaseType = (typeof INCREASE_TYPES)[number];

export type ChargeLine = {
  type: string;
  period_start: string | null;
  period_end: string | null;
  due_date: string;
  amount: Money;
  description: string | null;
};

export type Charge = ChargeLine & { id: string; status: string; paid: Money };

export type OpeningBalance = {
  arrears: { description: string; due_date: string; amount: Money }[];
  deposit_held: Money | null;
  credit: Money | null;
};

export type Amendment = {
  id: string;
  effective_date: string;
  rent: Money;
  charges_replaced: number;
  created_at: string;
};

export type Contract = {
  id: string;
  status: ContractStatus;
  state: ContractState;
  unit: { id: string; name: string } | null;
  renter: { id: string; name: string } | null;
  start_date: string;
  end_date: string;
  tracking_start_date: string | null;
  termination_date: string | null;
  rent: Money;
  frequency: number;
  due_day: number | null;
  grace_days: number;
  late_fee_type: LateFeeType;
  late_fee_value: number;
  increase_type: IncreaseType;
  increase_value: number;
  deposit: Money;
  deposit_carried_over: boolean;
  terms: string | null;
  renews_contract_id: string | null;
  renewed: boolean;
  activated_at: string | null;
  closed_at: string | null;
};

export type ContractDetail = Contract & {
  opening_balance: OpeningBalance | null;
  amendments: Amendment[];
  charges: Charge[];
};

export const stateLabels: Record<ContractState, MessageKey> = {
  draft: 'contractDraft',
  active: 'contractActive',
  terminated: 'contractTerminated',
  ended: 'contractEnded',
  discarded: 'contractDiscarded',
  upcoming: 'contractUpcoming',
  current: 'contractCurrent',
  expiring: 'contractExpiring',
  expired: 'contractExpired',
};

export const stateTones: Record<ContractState, Tone> = {
  draft: 'neutral',
  active: 'good',
  upcoming: 'info',
  current: 'good',
  expiring: 'warn',
  expired: 'bad',
  terminated: 'neutral',
  ended: 'neutral',
  discarded: 'neutral',
};

export const frequencyLabels: Record<number, MessageKey> = {
  1: 'frequencyMonthly',
  3: 'frequencyQuarterly',
  12: 'frequencyYearly',
};

export const chargeTypeLabels: Record<string, MessageKey> = {
  rent: 'chargeRent',
  deposit: 'chargeDeposit',
  opening_balance: 'chargeOpeningBalance',
  late_fee: 'chargeLateFee',
  utility: 'chargeUtility',
  maintenance: 'chargeMaintenance',
  other: 'chargeOther',
};

export const lateFeeLabels: Record<LateFeeType, MessageKey> = {
  none: 'feeNone',
  fixed: 'feeFixed',
  percent: 'feePercent',
};

/** Every supported account currency has two minor digits (AUTHORIZATION.md, account settings). */
const DIGITS = 2;

/** Text typed by a person (Arabic or Latin digits, optional decimals) to minor units, or null when it is not a number. */
export function toMinor(text: string): number | null {
  const clean = text
    .trim()
    .replace(/[٠-٩]/g, (digit) => String(digit.charCodeAt(0) - 0x0660))
    .replace(/[٫]/g, '.')
    .replace(/[,٬\s]/g, '');
  if (!/^\d+(\.\d{1,2})?$/.test(clean)) return null;
  const [whole, fraction = ''] = clean.split('.');
  return Number(whole) * 10 ** DIGITS + Number(fraction.padEnd(DIGITS, '0'));
}

/** Minor units to the text a form field shows. */
export function toMajorText(minor: number): string {
  const whole = Math.trunc(minor / 10 ** DIGITS);
  const fraction = Math.abs(minor % 10 ** DIGITS);
  return fraction === 0 ? String(whole) : `${whole}.${String(fraction).padStart(DIGITS, '0')}`;
}

/** What a money field asks for beside its name: ج.م. in Arabic, the code in English, the same as the amounts shown. */
export function currencyName(currency: string, locale: Locale): string {
  if (locale !== 'ar') return currency;
  return formatMoney({ amount: 0, currency }, locale).split('\u00a0')[1] || currency;
}

export function formatMoney(money: Money, locale: Locale): string {
  const whole = money.amount % 10 ** DIGITS === 0;
  const parts = new Intl.NumberFormat(intlLocale(locale), {
    style: 'currency',
    currency: money.currency,
    minimumFractionDigits: whole ? 0 : DIGITS,
    maximumFractionDigits: DIGITS,
  }).formatToParts(money.amount / 10 ** DIGITS);
  if (locale !== 'ar') return parts.map((part) => part.value).join('');
  const symbol = parts.find((part) => part.type === 'currency')?.value.replace(/[\u200e\u200f]/g, '') ?? '';
  const figure = parts.filter((part) => ['integer', 'group', 'decimal', 'fraction'].includes(part.type)).map((part) => part.value).join('');
  // Isolated left to right, so a minus stays in front of its number inside Arabic text.
  return `\u2066${money.amount < 0 ? '-' : ''}${figure}\u2069\u00a0${symbol}`;
}

export function formatDate(value: string, locale: Locale): string {
  return formatDay(value, locale);
}
