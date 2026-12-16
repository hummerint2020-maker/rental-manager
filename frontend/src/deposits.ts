import type { MessageKey } from './i18n';
import type { ContractStatus, Money } from './contracts';
import type { ChargeItem, PaymentMethod } from './payments';

export const SETTLEMENT_LINE_TYPES = ['unpaid_charge', 'damage', 'other'] as const;
export type SettlementLineType = (typeof SETTLEMENT_LINE_TYPES)[number];
export type SettlementStatus = 'draft' | 'finalized' | 'reversed';

export const lineTypeLabels: Record<SettlementLineType, MessageKey> = {
  unpaid_charge: 'lineUnpaidCharge',
  damage: 'lineDamage',
  other: 'lineOther',
};

export const settlementStatusLabels: Record<SettlementStatus, MessageKey> = {
  draft: 'settlementDraft',
  finalized: 'settlementFinalized',
  reversed: 'settlementReversed',
};

export type DepositContract = { id: string; unit_name: string | null; status: ContractStatus };

/** A row of GET /deposits: a deposit the account still holds. */
export type HeldDeposit = {
  contract: DepositContract | null;
  renter: { id: string; name: string } | null;
  held: Money;
  settlement: { id: string; status: SettlementStatus } | null;
};

/** GET /contracts/{id}/deposit. */
export type ContractDeposit = {
  contract: DepositContract | null;
  held: Money;
  moved_to: { id: string } | null;
  settlement: { id: string; status: SettlementStatus } | null;
  warnings: string[];
};

export type SettlementLine = {
  type: SettlementLineType;
  description: string | null;
  amount: Money;
  charge: ChargeItem | null;
  /** How much of the deposit goes to an unpaid charge; null for other lines. */
  applied: Money | null;
};

/** GET /deposit-settlements/{id} (DOMAIN §12). */
export type Settlement = {
  id: string;
  status: SettlementStatus;
  contract: DepositContract | null;
  renter: { id: string; name: string } | null;
  held: Money;
  settled_on: string | null;
  refund_method: PaymentMethod | null;
  refund_reference: string | null;
  note: string | null;
  lines: SettlementLine[];
  deductions: Money;
  refund: Money;
  shortfall: Money;
  refund_transaction: { id: string; status: 'posted' | 'reversed' } | null;
  open_charges: ChargeItem[];
  warnings: string[];
  finalized_at: string | null;
  finalized_by: string | null;
  reversed_at: string | null;
  reversed_by: string | null;
  reverse_reason: string | null;
  created_at: string | null;
};
