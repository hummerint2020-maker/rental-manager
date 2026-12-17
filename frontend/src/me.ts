import { useQuery } from '@tanstack/react-query';
import { api } from './api';

export type Role = 'owner' | 'manager' | 'renter';
export type Membership = { id: string; role: Role; account: { id: string; name: string } };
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

/** The settings page holds the account settings card and the users card; either permission opens it. */
export function canOpenSettings(permissions: string[] | undefined): boolean {
  return (permissions ?? []).some((permission) => permission === 'account.settings.manage' || permission === 'account.users.manage');
}
