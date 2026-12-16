import { useQuery } from '@tanstack/react-query';
import { apiPage } from './api';
import type { Renter } from './renters';

/** The renter record of the signed-in renter: GET /renters lists only their own (or none when it is missing). */
export function useOwnRenter() {
  return useQuery({
    queryKey: ['own-renter'],
    queryFn: async () => (await apiPage<Renter>('renters?per_page=1')).data[0] ?? null,
    staleTime: 5 * 60_000,
    meta: { silent: true },
  });
}

export type DocumentItem = {
  id: string;
  type: string;
  status: string;
  name: string;
  mime: string;
  size_bytes: number;
  sensitive: boolean;
  internal: boolean;
  created_at: string;
  attached_at: string | null;
};
