import type { Money } from './contracts';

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

/** A month (YYYY-MM) as its short name and year in the reader's language. */
export function formatMonth(value: string, locale: 'ar' | 'en'): string {
  const [year, month] = value.split('-').map(Number);
  return new Intl.DateTimeFormat(locale === 'ar' ? 'ar-EG' : 'en-GB', {
    month: 'short',
    year: 'numeric',
    timeZone: 'UTC',
  }).format(new Date(Date.UTC(year, month - 1, 1)));
}
