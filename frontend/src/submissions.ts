import type { Money } from './contracts';
import type { MessageKey } from './i18n';
import type { PaymentMethod } from './payments';

export const SUBMISSION_STATUSES = ['pending', 'clarification_requested', 'approved', 'rejected', 'withdrawn'] as const;
export type SubmissionStatus = (typeof SUBMISSION_STATUSES)[number];

export const submissionStatusLabels: Record<SubmissionStatus, MessageKey> = {
  pending: 'submissionPending',
  clarification_requested: 'submissionClarification',
  approved: 'submissionApproved',
  rejected: 'submissionRejected',
  withdrawn: 'submissionWithdrawn',
};

export const submissionStatusTones: Record<SubmissionStatus, string> = {
  pending: 'bg-amber-50 text-amber-900',
  clarification_requested: 'bg-sky-50 text-sky-900',
  approved: 'bg-teal-50 text-teal-800',
  rejected: 'bg-red-50 text-red-800',
  withdrawn: 'bg-slate-100 text-slate-700',
};

export const REJECT_REASONS = ['amount_mismatch', 'not_received', 'invalid_proof', 'wrong_period', 'duplicate', 'other'] as const;
export type RejectReason = (typeof REJECT_REASONS)[number];

export const rejectReasonLabels: Record<RejectReason, MessageKey> = {
  amount_mismatch: 'reasonAmountMismatch',
  not_received: 'reasonNotReceived',
  invalid_proof: 'reasonInvalidProof',
  wrong_period: 'reasonWrongPeriod',
  duplicate: 'reasonDuplicate',
  other: 'reasonOther',
};

export const eventLabels: Record<string, MessageKey> = {
  submitted: 'eventSubmitted',
  resubmitted: 'eventResubmitted',
  withdrawn: 'eventWithdrawn',
  approved: 'eventApproved',
  rejected: 'eventRejected',
  clarification_requested: 'eventClarification',
};

/** A charge a submission names, as the server shows it. */
export type SubmissionCharge = {
  id: string;
  type: string;
  status: string;
  period_start: string | null;
  period_end: string | null;
  due_date: string;
  description: string | null;
  amount: Money;
  remaining: Money;
};

/** A payment a renter reported (PLAN T6.1), as GET /submissions lists it. */
export type Submission = {
  id: string;
  status: SubmissionStatus;
  renter: { id: string; name: string } | null;
  amount: Money;
  paid_on: string;
  method: PaymentMethod;
  reference: string | null;
  note: string | null;
  /** The same reference, amount and method was already approved or is claimed by another open report. */
  duplicate: boolean;
  charges: SubmissionCharge[];
  payment: {
    id: string;
    status: 'posted' | 'reversed';
    amount: Money;
    received_on: string;
    receipt: { id: string; number: string } | null;
  } | null;
  decided_at: string | null;
  created_at: string;
  updated_at: string;
};

export type SubmissionEvent = {
  action: string;
  actor: { role: string; name: string | null };
  reason_code: string | null;
  note: string | null;
  changes: Record<string, unknown>;
  at: string;
};

/** One submission with its proof files and history (GET /submissions/{id}). */
export type SubmissionDetail = Submission & {
  documents: { id: string; type: string }[];
  events: SubmissionEvent[];
};
