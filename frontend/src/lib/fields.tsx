import { ApiError } from '../api';
import type { MessageKey } from '../i18n';

const fieldMessages: Record<string, MessageKey> = {
  required: 'fieldRequired',
  too_long: 'fieldTooLong',
  too_large: 'fieldOutOfRange',
  too_small: 'fieldOutOfRange',
  invalid: 'fieldInvalid',
  not_found: 'fieldNotFound',
  currency_mismatch: 'fieldCurrency',
  not_open: 'fieldNotOpen',
  duplicate: 'fieldDuplicate',
};

/** Field-level messages from a 400 validation_failed answer, or null when the error is not about fields. */
export function fieldErrors(error: unknown, t: (key: MessageKey) => string): Record<string, string> | null {
  const fields = error instanceof ApiError ? (error.details.fields as Record<string, string> | undefined) : undefined;
  if (!fields) return null;
  return Object.fromEntries(
    Object.entries(fields).map(([field, code]) => [field, t(fieldMessages[code] ?? 'fieldNotAllowed')]),
  );
}

export function FieldError({ id, message }: { id: string; message?: string }) {
  return message ? (
    <p id={id} className="mt-1 text-xs text-red-700">
      {message}
    </p>
  ) : null;
}
