import { chargeTypeLabels, formatMoney, type Money } from './contracts';
import type { Locale, MessageKey } from './i18n';
import { formatDay } from './lib/format';
import type { OverdueReport } from './reports';

type Row = OverdueReport['rows'][number];

/** A longer list is folded into one line, so the message stays one screen on a phone. */
const MAX_LINES = 6;

export function sumOf(rows: Row[]): Money {
  return { currency: rows[0].remaining.currency, amount: rows.reduce((sum, row) => sum + row.remaining.amount, 0) };
}

/** The reminder an owner sends from their own WhatsApp: what is late, by charge, and from whom it comes. */
export function reminderText(
  rows: Row[],
  names: { renter: string; account: string },
  t: (key: MessageKey) => string,
  locale: Locale,
): string {
  // Plain text: the marks that keep an amount in order on the page are of no use in a message.
  const money = (value: Money) => formatMoney(value, locale).replace(/[\u2066\u2069]/g, '').replace(/\u00a0/g, ' ');
  // Functions, so a "$&" in a name stays as it was typed.
  const fill = (key: MessageKey, values: Record<string, string>) =>
    t(key).replace(/\{(\w+)\}/g, (whole, name: string) => values[name] ?? whole);
  const oldest = [...rows].sort((a, b) => a.charge.due_date.localeCompare(b.charge.due_date));
  const shown = oldest.length > MAX_LINES ? oldest.slice(0, MAX_LINES - 1) : oldest;
  const rest = oldest.slice(shown.length);
  const lines = shown.map(
    (row) =>
      `• ${fill(row.unit ? 'remindLine' : 'remindLineNoUnit', {
        charge: row.charge.description ?? t(chargeTypeLabels[row.charge.type] ?? 'chargeOther'),
        unit: row.unit?.name ?? '',
        date: formatDay(row.charge.due_date, locale),
        amount: money(row.remaining),
      })}`,
  );
  if (rest.length > 0) lines.push(`• ${fill('remindMore', { amount: money(sumOf(rest)) })}`);
  if (rows.length > 1) lines.push(fill('remindTotal', { amount: money(sumOf(rows)) }));
  return [
    `${fill('remindHello', { name: names.renter })}\n${t('remindIntro')}`,
    lines.join('\n'),
    `${t('remindPaid')}\n${names.account}`,
  ].join('\n\n');
}

/** Opens a chat with the number and the text filled in; the owner presses send. Null for a number it cannot use. */
export function whatsappLink(mobile: string | null, text: string): string | null {
  return mobile !== null && /^\+[1-9]\d{7,14}$/.test(mobile)
    ? `https://wa.me/${mobile.slice(1)}?text=${encodeURIComponent(text)}`
    : null;
}
