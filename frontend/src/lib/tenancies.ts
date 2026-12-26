import { useQuery } from '@tanstack/react-query';
import { apiPage } from '../api';
import type { Contract } from '../contracts';

/** Active contracts of the account, so a unit can say who lives there and a renter where, without opening either. */
export function useTenancies(enabled: boolean) {
  const contracts = useQuery({
    queryKey: ['contracts', 'tenancies'],
    queryFn: async () => {
      const rows: Contract[] = [];
      for (let page = 1; ; page++) {
        const { data, meta } = await apiPage<Contract>(`contracts?status=active&page=${page}&per_page=100`);
        rows.push(...data);
        if (data.length === 0 || rows.length >= meta.total) return rows;
      }
    },
    enabled,
    staleTime: 60_000,
    retry: false,
    meta: { silent: true },
  });
  const rows = contracts.data ?? [];
  // A renewal can sit beside the contract still running; the one running now speaks for the unit.
  const current = (match: (contract: Contract) => boolean) => {
    const found = rows.filter(match);
    return found.find((contract) => contract.state !== 'upcoming') ?? found[0];
  };
  return {
    ofUnit: (id: string) => current((contract) => contract.unit?.id === id),
    ofRenter: (id: string) => rows.filter((contract) => contract.renter?.id === id),
  };
}
