import { useSearchParams } from 'react-router-dom';

type Parties = { unit?: string; renter?: string };

function query(parties: Parties, extra: Record<string, string> = {}): string {
  const params = new URLSearchParams(extra);
  if (parties.unit) params.set('unit', parties.unit);
  if (parties.renter) params.set('renter', parties.renter);
  const text = params.toString();
  return text ? `?${text}` : '';
}

/** Where the contract wizard sends staff to add a missing unit or renter, keeping what they already chose. */
export function addForContract(page: '/units/new' | '/renters/new', parties: Parties): string {
  return page + query(parties, { for: 'contract' });
}

/** On those pages: the way back to the wizard with the new record chosen, or null when they were opened normally. */
export function useContractReturn(): ((added?: Parties) => string) | null {
  const [params] = useSearchParams();
  if (params.get('for') !== 'contract') return null;
  const chosen = { unit: params.get('unit') ?? undefined, renter: params.get('renter') ?? undefined };
  return (added = {}) => `/contracts/new${query({ ...chosen, ...added })}`;
}
