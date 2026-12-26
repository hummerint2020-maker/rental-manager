import {
  BadgeCheck,
  BarChart3,
  Building2,
  FileText,
  HandCoins,
  LayoutDashboard,
  PiggyBank,
  ReceiptText,
  Settings,
  UserPlus,
  Users,
  Wallet,
  Wrench,
  type LucideIcon,
} from 'lucide-react';
import type { MessageKey } from '../i18n';
import { canOpenSettings } from '../me';

export type NavItem = { to: string; label: MessageKey; icon: LucideIcon; permission?: string; end?: boolean };
export type NavGroup = { label: MessageKey | null; items: NavItem[] };

/** The staff pages in the order the work happens: the property, then the money, then the account itself. */
const GROUPS: NavGroup[] = [
  { label: null, items: [{ to: '/', label: 'dashboard', icon: LayoutDashboard, end: true }] },
  {
    label: 'navProperty',
    items: [
      { to: '/units', label: 'units', icon: Building2, permission: 'units.view' },
      { to: '/renters', label: 'renters', icon: Users, permission: 'renters.view' },
      { to: '/contracts', label: 'contracts', icon: FileText, permission: 'contracts.view' },
      { to: '/maintenance', label: 'maintenance', icon: Wrench, permission: 'maintenance.view' },
    ],
  },
  {
    label: 'navMoney',
    items: [
      { to: '/approvals', label: 'approvals', icon: BadgeCheck, permission: 'payments.view' },
      { to: '/receipts', label: 'receipts', icon: ReceiptText, permission: 'receipts.view' },
      { to: '/expenses', label: 'expenses', icon: Wallet, permission: 'expenses.view' },
      { to: '/deposits', label: 'deposits', icon: PiggyBank, permission: 'deposits.view' },
      { to: '/reports', label: 'reports', icon: BarChart3, permission: 'reports.view' },
    ],
  },
];

/** The groups with only the pages this member may open; the server still checks every request. */
export function staffNavigation(permissions: string[]): NavGroup[] {
  const groups = GROUPS.map((group) => ({
    ...group,
    items: group.items.filter((item) => !item.permission || permissions.includes(item.permission)),
  })).filter((group) => group.items.length > 0);
  if (canOpenSettings(permissions)) {
    groups.push({ label: null, items: [{ to: '/settings', label: 'settings', icon: Settings }] });
  }
  return groups;
}

/** What staff add most, from the header or the phone's plus button. */
const ACTIONS: NavItem[] = [
  { to: '/payments/new', label: 'recordPayment', icon: HandCoins, permission: 'payments.approve' },
  { to: '/renters/new', label: 'addRenter', icon: UserPlus, permission: 'renters.manage' },
  { to: '/contracts/new', label: 'newContract', icon: FileText, permission: 'contracts.manage' },
  { to: '/units/new', label: 'addUnit', icon: Building2, permission: 'units.manage' },
  { to: '/expenses/new', label: 'newExpense', icon: Wallet, permission: 'expenses.manage' },
  { to: '/maintenance/new', label: 'newMaintenanceRequest', icon: Wrench, permission: 'maintenance.create' },
];

export function quickActions(permissions: string[]): NavItem[] {
  return ACTIONS.filter((item) => !item.permission || permissions.includes(item.permission));
}

