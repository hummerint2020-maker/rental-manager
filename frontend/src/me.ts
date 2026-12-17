import { useQuery } from '@tanstack/react-query';
import { api } from './api';

export type Role = 'owner' | 'manager' | 'accountant' | 'renter';
/** A System Admin's live support grant shows as a `support` entry (DOMAIN §17). */
export type MembershipRole = Role | 'support';
export type Membership = { id: string; role: MembershipRole; account: { id: string; name: string } };
export type Support = { scope: 'read_only' | 'read_write'; expires_at: string | null };
export type AccessMode = 'full' | 'read_only' | 'blocked';
export type AccessBanner = { kind: 'trial' | 'past_due' | 'read_only' | 'blocked'; ends_at: string | null; message: string };
export type Access = { mode: AccessMode; banner: AccessBanner | null };
export type Me = {
  user: { display_name: string; email: string };
  memberships: Membership[];
  current: {
    account_id: string | null;
    role: Role;
    permissions: string[];
    locale: string;
    currency?: string;
    access?: Access;
    support?: Support | null;
  } | null;
};

export const ME_KEY = ['me'] as const;

export function useMe() {
  return useQuery({
    queryKey: ME_KEY,
    queryFn: () => api<Me>('GET', 'me'),
    retry: false,
    staleTime: 60_000,
    meta: { silent: true },
  });
}

const SETTINGS = ['account.settings.manage', 'account.users.manage', 'account.support.approve', 'account.export'];

/** The settings page holds the account settings, users and support access cards; any of their permissions opens it. */
export function canOpenSettings(permissions: string[] | undefined): boolean {
  return (permissions ?? []).some((permission) => SETTINGS.includes(permission));
}

/** A UTC `Y-m-d H:i:s` time as a local date and time. */
export function formatInstant(value: string, locale: string): string {
  const instant = new Date(value.includes('T') ? value : `${value.replace(' ', 'T')}Z`);
  return new Intl.DateTimeFormat(locale === 'ar' ? 'ar-EG' : 'en-GB', { dateStyle: 'medium', timeStyle: 'short' }).format(instant);
}
