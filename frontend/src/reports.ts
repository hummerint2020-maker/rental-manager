import type { Money } from './contracts';
import { intlLocale } from './lib/format';

/** GET /dashboard (PLAN T10.1). */
export interface DashboardData {
  today: string;
  currency: string;
  kpis: {
    units_total: number;
    units_rented: number;
    units_vacant: number;
    collected_this_month: Money;
    expected_this_month: Money;
    overdue: Money;
    held_deposits: Money;
    pending_approvals: number;
  };
  attention: {
    kind: 'approvals' | 'overdue' | 'expired' | 'expiring' | 'maintenance';
    count: number;
    amount?: Money;
  }[];
  overdue: {
    charge: { id: string; type: string; description: string | null; due_date: string };
    remaining: Money;
    days_overdue: number;
    renter: { id: string; name: string };
    unit: { id: string; name: string } | null;
  }[];
  expiring: {
    contract: { id: string; end_date: string };
    days_left: number;
    renter: { id: string; name: string };
    unit: { id: string; name: string };
  }[];
  maintenance: {
    id: string;
    title: string;
    status: 'open' | 'assigned' | 'in_progress';
    created_at: string;
    unit: { id: string; name: string };
  }[];
  months: { month: string; expected: Money; collected: Money }[];
}

/** A month (YYYY-MM) as its name, with its year unless the rows around it make that plain. */
export function formatMonth(value: string, locale: 'ar' | 'en', withYear = true): string {
  const [year, month] = value.split('-').map(Number);
  return new Intl.DateTimeFormat(intlLocale(locale), {
    month: 'short',
    ...(withYear ? { year: 'numeric' } : {}),
    timeZone: 'UTC',
  }).format(new Date(Date.UTC(year, month - 1, 1)));
}

export const REPORTS = ['overdue', 'income', 'statement', 'receipts', 'deposits'] as const;
export type ReportName = (typeof REPORTS)[number];

export const OVERDUE_BUCKETS = ['1_30', '31_60', '61_90', '91_plus'] as const;
export type OverdueBucket = (typeof OVERDUE_BUCKETS)[number];

type Party = { id: string; name: string };

/** GET /reports/overdue (PLAN T10.2). */
export interface OverdueReport {
  as_of: string;
  currency: string;
  rows: {
    charge: { id: string; type: string; description: string | null; due_date: string; amount: Money };
    renter: Party;
    unit: Party | null;
    days_overdue: number;
    bucket: OverdueBucket;
    remaining: Money;
  }[];
  buckets: Record<OverdueBucket, Money>;
  total: Money;
}

/** GET /reports/income. */
export interface IncomeReport {
  currency: string;
  filters: { from: string; to: string };
  rows: { month: string; expected: Money; collected: Money; difference: Money }[];
  total: { expected: Money; collected: Money; difference: Money };
}

/** GET /reports/receipts. */
export interface ReceiptsReport {
  currency: string;
  filters: { from: string; to: string };
  rows: {
    id: string;
    number: string;
    status: 'issued' | 'voided';
    received_on: string;
    amount: Money;
    voided_at: string | null;
    void_reason: string | null;
    renter: Party;
  }[];
  issued: { count: number; amount: Money };
  voided: { count: number; amount: Money };
}

/** GET /reports/deposits. */
export interface DepositsReport {
  as_of: string;
  currency: string;
  rows: {
    contract: { id: string; status: string; start_date: string; end_date: string };
    renter: Party;
    unit: Party;
    held: Money;
    settlement: { id: string; status: 'draft' | 'finalized' | 'reversed' } | null;
  }[];
  total: Money;
}

/** GET /units/{id}/statement (PLAN T10.3). */
export interface UnitStatementData {
  unit: { id: string; name: string };
  year: number;
  as_of: string;
  currency: string;
  rows: {
    month: string;
    expected: Money;
    collected: Money;
    expenses: Money;
    net: Money;
    days: number;
    occupied_days: number;
  }[];
  total: {
    expected: Money;
    collected: Money;
    expenses: Money;
    net: Money;
    days: number;
    occupied_days: number;
    occupancy_percent: number | null;
  };
}
