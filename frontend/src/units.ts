import type { Tone } from './components/ui/page';
import type { MessageKey } from './i18n';

export const UNIT_TYPES = ['apartment', 'villa', 'chalet', 'shop', 'office', 'other'] as const;
export const UNIT_FLAGS = ['available', 'maintenance', 'inactive'] as const;
export const UNIT_STATUSES = ['available', 'rented', 'reserved', 'maintenance', 'inactive'] as const;

export type UnitType = (typeof UNIT_TYPES)[number];
export type UnitFlag = (typeof UNIT_FLAGS)[number];
export type UnitStatus = (typeof UNIT_STATUSES)[number];

export type Unit = {
  id: string;
  name: string;
  type: UnitType;
  status: UnitStatus;
  availability_flag: UnitFlag;
  address: string | null;
  notes: string | null;
  archived_at: string | null;
  created_at: string;
  updated_at: string;
};

export type UnitFields = Pick<Unit, 'name' | 'type' | 'availability_flag' | 'address' | 'notes'>;

export const typeLabels: Record<UnitType, MessageKey> = {
  apartment: 'unitTypeApartment',
  villa: 'unitTypeVilla',
  chalet: 'unitTypeChalet',
  shop: 'unitTypeShop',
  office: 'unitTypeOffice',
  other: 'unitTypeOther',
};

export const statusLabels: Record<UnitStatus, MessageKey> = {
  available: 'unitStatusAvailable',
  rented: 'unitStatusRented',
  reserved: 'unitStatusReserved',
  maintenance: 'unitStatusMaintenance',
  inactive: 'unitStatusInactive',
};

export const statusTones: Record<UnitStatus, Tone> = {
  available: 'info',
  rented: 'good',
  reserved: 'info',
  maintenance: 'warn',
  inactive: 'neutral',
};
