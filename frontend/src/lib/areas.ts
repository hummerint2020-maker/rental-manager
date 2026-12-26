import { lazy } from 'react';
import { boot } from '../boot';

const KEY = 'rm.area';
const renter = () => import('../areas/RenterArea');
const staff = () => import('../areas/StaffArea');

export const RenterArea = lazy(renter);
export const StaffArea = lazy(staff);

/** Remembers which area this browser opens, so the next visit fetches its file beside the first request. */
export function rememberArea(role: string): void {
  try {
    localStorage.setItem(KEY, role === 'renter' ? 'renter' : 'staff');
  } catch {
    // Storage is off: the area is fetched once the role is known.
  }
}

export function fetchLastArea(): void {
  if (!boot.signedIn) return;
  let last: string | null = null;
  try {
    last = localStorage.getItem(KEY);
  } catch {
    return;
  }
  // A failed early fetch is not an error yet: opening the area tries again and reports it.
  if (last === 'renter') renter().catch(() => undefined);
  if (last === 'staff') staff().catch(() => undefined);
}
