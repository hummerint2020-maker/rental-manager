import type { MessageKey } from './i18n';
import type { Money } from './contracts';
import type { PaymentMethod } from './payments';

export const EXPENSE_CATEGORIES = [
  'maintenance',
  'electricity',
  'water',
  'gas',
  'internet',
  'cleaning',
  'building_fees',
  'taxes',
  'insurance',
  'furnishing',
  'commission',
  'other',
] as const;
export type ExpenseCategory = (typeof EXPENSE_CATEGORIES)[number];

export const RESPONSIBILITIES = ['owner', 'renter', 'shared'] as const;
export type Responsibility = (typeof RESPONSIBILITIES)[number];

export const categoryLabels: Record<ExpenseCategory, MessageKey> = {
  maintenance: 'expenseMaintenance',
  electricity: 'expenseElectricity',
  water: 'expenseWater',
  gas: 'expenseGas',
  internet: 'expenseInternet',
  cleaning: 'expenseCleaning',
  building_fees: 'expenseBuildingFees',
  taxes: 'expenseTaxes',
  insurance: 'expenseInsurance',
  furnishing: 'expenseFurnishing',
  commission: 'expenseCommission',
  other: 'expenseOther',
};

export const responsibilityLabels: Record<Responsibility, MessageKey> = {
  owner: 'paidByOwner',
  renter: 'billedToRenter',
  shared: 'sharedExpense',
};

/** The renter's charge an expense created when they are responsible for it. */
export type ExpenseCharge = {
  id: string;
  type: string;
  status: string;
  amount: Money;
  paid: Money;
  due_date: string;
};

/** A row of GET /expenses. */
export type ExpenseSummary = {
  id: string;
  unit: { id: string; name: string } | null;
  spent_on: string;
  category: ExpenseCategory;
  amount: Money;
  supplier: string | null;
  method: PaymentMethod | null;
  responsibility: Responsibility;
  charge: ExpenseCharge | null;
  archived_at: string | null;
};

/** GET /expenses/{id}. */
export type ExpenseDetail = ExpenseSummary & {
  note: string | null;
  documents: { id: string; type: string }[];
  created_at: string;
  updated_at: string;
};
