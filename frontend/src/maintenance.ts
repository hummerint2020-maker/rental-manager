import type { MessageKey } from './i18n';
import type { Money } from './contracts';
import type { Responsibility } from './expenses';

export const MAINTENANCE_STATUSES = ['open', 'assigned', 'in_progress', 'resolved', 'closed', 'cancelled'] as const;
export type MaintenanceStatus = (typeof MAINTENANCE_STATUSES)[number];

/** The most photos one request or one note takes. */
export const MAX_PHOTOS = 5;

export const maintenanceStatusLabels: Record<MaintenanceStatus, MessageKey> = {
  open: 'maintenanceOpen',
  assigned: 'maintenanceAssigned',
  in_progress: 'maintenanceInProgress',
  resolved: 'maintenanceResolved',
  closed: 'maintenanceClosed',
  cancelled: 'maintenanceCancelled',
};

export const maintenanceStatusTones: Record<MaintenanceStatus, string> = {
  open: 'bg-amber-100 text-amber-900',
  assigned: 'bg-sky-100 text-sky-900',
  in_progress: 'bg-indigo-100 text-indigo-900',
  resolved: 'bg-teal-100 text-teal-900',
  closed: 'bg-slate-100 text-slate-700',
  cancelled: 'bg-slate-100 text-slate-500',
};

/** A closed or cancelled request takes no more notes or steps. */
export function finished(status: MaintenanceStatus): boolean {
  return status === 'closed' || status === 'cancelled';
}

type Photo = { id: string; type: string };

/** A row of GET /maintenance. */
export type MaintenanceSummary = {
  id: string;
  unit: { id: string; name: string } | null;
  title: string;
  status: MaintenanceStatus;
  assignee: string | null;
  reporter_type: 'renter' | 'staff';
  created_at: string;
  updated_at: string;
  resolved_at: string | null;
  closed_at: string | null;
  cancelled_at: string | null;
};

/** One entry of a request's history: a note, photos, a status step or several. */
export type MaintenanceUpdate = {
  id: string;
  author_type: 'renter' | 'staff';
  mine: boolean;
  from: MaintenanceStatus | null;
  to: MaintenanceStatus | null;
  note: string | null;
  documents: Photo[];
  created_at: string;
};

/** GET /maintenance/{id}; the expense is shown to staff only. */
export type MaintenanceDetail = MaintenanceSummary & {
  description: string | null;
  documents: Photo[];
  updates: MaintenanceUpdate[];
  expense?: { id: string; amount: Money; responsibility: Responsibility } | null;
};

/** GET /maintenance-options: the units a renter may report on, and who can pay a repair. */
export type MaintenanceOptions = {
  statuses: MaintenanceStatus[];
  responsibilities: Responsibility[];
  units: { id: string; name: string }[];
};

/** A timestamp shown as a local date and time. */
export function formatMoment(value: string, locale: 'ar' | 'en'): string {
  return new Intl.DateTimeFormat(locale === 'ar' ? 'ar-EG' : 'en-GB', { dateStyle: 'medium', timeStyle: 'short' }).format(
    new Date(value),
  );
}
