import type { MessageKey } from './i18n';

export const PARTY_TYPES = ['individual', 'company'] as const;
export type PartyType = (typeof PARTY_TYPES)[number];
export type PortalStatus = 'none' | 'invited' | 'active';

export type EmergencyContact = { name: string | null; mobile: string | null; relation: string | null };

export type Renter = {
  id: string;
  party_type: PartyType;
  full_name: string;
  mobile: string | null;
  email: string | null;
  employer: string | null;
  emergency_contact: EmergencyContact | null;
  id_number_last4: string | null;
  /** The four fields below come only to staff; a renter reading their own record gets none of them. */
  portal?: PortalStatus;
  archived_at?: string | null;
  created_at?: string;
  updated_at?: string;
};

export type RenterFields = Pick<Renter, 'party_type' | 'full_name' | 'mobile' | 'email' | 'employer' | 'emergency_contact'>;

export const partyLabels: Record<PartyType, MessageKey> = {
  individual: 'partyIndividual',
  company: 'partyCompany',
};

export const portalLabels: Record<PortalStatus, MessageKey> = {
  none: 'portalNone',
  invited: 'portalInvited',
  active: 'portalActive',
};

/** How a stored id number is shown: never the number, only its last four characters. */
export function maskedId(last4: string | null): string | null {
  return last4 === null ? null : `•••• ${last4}`;
}
