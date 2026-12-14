import { useQuery } from '@tanstack/react-query';
import { api } from './api';

export type Role = 'owner' | 'manager' | 'renter';
export type Membership = { id: string; role: Role; account: { id: string; name: string } };
export type Me = {
  user: { display_name: string; email: string };
  memberships: Membership[];
  current: { account_id: string | null; role: Role; permissions: string[]; locale: string } | null;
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
