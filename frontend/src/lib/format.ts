import type { Locale } from '../i18n';

/**
 * One way to write numbers and dates on every screen: Latin digits in both languages, the same as the receipts,
 * receipt numbers and form fields, so an amount never shows as ٧٠٠٠ in one place and 7000 in another.
 */
export function intlLocale(locale: Locale | string): string {
  return locale === 'ar' ? 'ar-EG-u-nu-latn' : 'en-GB';
}

const DAY = { day: 'numeric', month: 'short', year: 'numeric' } as const;

/** A civil date (YYYY-MM-DD) with the month in words, so day and month are never mistaken for each other. */
export function formatDay(value: string, locale: Locale | string): string {
  const [year, month, day] = value.split('-').map(Number);
  return new Intl.DateTimeFormat(intlLocale(locale), { ...DAY, timeZone: 'UTC' }).format(new Date(Date.UTC(year, month - 1, day)));
}

/** The local day of an instant. */
export function formatInstantDay(value: string, locale: Locale | string): string {
  return new Intl.DateTimeFormat(intlLocale(locale), DAY).format(new Date(value));
}

/** The local day and time of an instant. */
export function formatInstantTime(value: string, locale: Locale | string): string {
  return new Intl.DateTimeFormat(intlLocale(locale), { ...DAY, hour: 'numeric', minute: '2-digit' }).format(new Date(value));
}

/** Whole days from one civil date to another; negative when the second comes first. */
export function daysBetween(from: string, to: string): number {
  return Math.round((Date.parse(`${to}T00:00:00Z`) - Date.parse(`${from}T00:00:00Z`)) / 86_400_000);
}
