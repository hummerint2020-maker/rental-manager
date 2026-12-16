import type { MessageKey } from './i18n';
import { formatMoney } from './contracts';
import type { Locale } from './i18n';
import { maintenanceStatusLabels, type MaintenanceStatus } from './maintenance';
import { rejectReasonLabels, type RejectReason } from './submissions';

/** A row of GET /notifications. */
export type AppNotification = {
  id: string;
  type: string;
  entity: { type: string; id: string };
  data: Record<string, string | number | boolean | null>;
  read_at: string | null;
  created_at: string;
};

export type NotificationPreferences = { email: Record<string, boolean> };

export const notificationLabels: Record<string, MessageKey> = {
  submission_created: 'notifSubmissionCreated',
  submission_resubmitted: 'notifSubmissionResubmitted',
  submission_approved: 'notifSubmissionApproved',
  submission_rejected: 'notifSubmissionRejected',
  submission_clarification_requested: 'notifSubmissionClarification',
  maintenance_created: 'notifMaintenanceCreated',
  maintenance_updated: 'notifMaintenanceUpdated',
  deposit_settled: 'notifDepositSettled',
};

export const emailKindLabels: Record<string, MessageKey> = {
  overdue_digest: 'emailOverdueDigest',
  payment_updates: 'emailPaymentUpdates',
};

/** Where a notification leads; renters and staff see the same thing on different pages. */
export function notificationLink(notification: AppNotification, renter: boolean): string | null {
  const { type, id } = notification.entity;
  switch (type) {
    case 'payment_submission':
      return renter ? `/payments/${id}` : `/approvals/${id}`;
    case 'maintenance_request':
      return `/maintenance/${id}`;
    case 'deposit_settlement':
      return renter ? '/statement' : `/deposit-settlements/${id}`;
    default:
      return null;
  }
}

/** The second line of a notification: an amount, a title, a reason; empty when the data holds none. */
export function notificationDetail(
  notification: AppNotification,
  t: (key: MessageKey) => string,
  locale: Locale,
): string {
  const data = notification.data;
  const currency = typeof data.currency === 'string' ? data.currency : null;
  const money = (value: unknown) =>
    typeof value === 'number' && currency ? formatMoney({ amount: value, currency }, locale) : null;
  const parts: string[] = [];
  if (typeof data.title === 'string') parts.push(data.title);
  if (typeof data.status === 'string' && data.status in maintenanceStatusLabels) {
    parts.push(t(maintenanceStatusLabels[data.status as MaintenanceStatus]));
  }
  if (typeof data.reason_code === 'string' && data.reason_code in rejectReasonLabels) {
    parts.push(t(rejectReasonLabels[data.reason_code as RejectReason]));
  }
  const amount = money(data.amount);
  if (amount) parts.push(amount);
  const refund = money(data.refund);
  if (refund && data.refund !== 0) parts.push(`${t('refundAmountLabel')} ${refund}`);
  return parts.join(' · ');
}
