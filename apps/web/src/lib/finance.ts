/**
 * Finance administration (M4.6, D-122): shapes returned by `admin/finance` (M4.5, D-121) and labels.
 * Every action is checked again by the API: two people for refunds, awards and adjustments.
 */
import type { PaymentStatus, PaymentSummary } from "@/lib/payments";

export type StaffPayment = PaymentSummary & {
  person: { id: string; name: string; email: string } | null;
  provider: string;
  provider_reference: string | null;
  error_code: string | null;
  flag_reason: string | null;
  flagged_at: string | null;
};

export type Refund = {
  id: string;
  payment_id: string;
  payment_reference: string | null;
  kind: "error_refund" | "provider_reversal";
  reason: "double_charge" | "not_delivered" | "unauthorised" | "chargeback";
  note: string;
  amount: number;
  currency: string;
  display_amount: string;
  status: "requested" | "rejected" | "pending" | "succeeded" | "failed";
  requested_by: string | null;
  decided_by: string | null;
  decided_at: string | null;
  decision_note: string | null;
  error_code: string | null;
  credits_reversed: number;
  credits_shortfall: number;
  created_at: string;
  settled_at: string | null;
  you_can_decide?: boolean;
  you_requested?: boolean;
};

export type StaffPaymentDetail = StaffPayment & {
  events: { type: string; to_status: PaymentStatus | null; data: Record<string, unknown>; by: string | null; at: string }[];
  refunds: Refund[];
};

export type CreditRequest = {
  id: string;
  kind: "award" | "adjustment";
  person: string | null;
  person_id: string | null;
  credits: number;
  note: string;
  related_reference: string | null;
  status: "requested" | "approved" | "rejected" | "cancelled";
  requested_by: string | null;
  decided_by: string | null;
  decided_at: string | null;
  decision_note: string | null;
  created_at: string;
  you_can_decide?: boolean;
  you_requested?: boolean;
};

export type PersonCredits = {
  person: { id: string; name: string; email: string };
  balance: number;
  history: { journal_id: string; type: string; reason: string; amount: number; balance_after: number; at: string }[];
  requests: CreditRequest[];
};

export type Finding = {
  id: string;
  check: string;
  description: string;
  subject_type: string;
  subject_id: string;
  subject_reference: string | null;
  details: Record<string, unknown>;
  status: "open" | "cleared" | "resolved";
  first_seen_at: string;
  last_seen_at: string;
  closed_at: string | null;
  resolution_note: string | null;
};

export const REFUND_REASONS: Record<"double_charge" | "not_delivered" | "unauthorised", string> = {
  double_charge: "Charged twice",
  not_delivered: "Credits not delivered",
  unauthorised: "Payment not authorised by the account holder",
};

export const REFUND_LABELS: Record<Refund["reason"], string> = { ...REFUND_REASONS, chargeback: "Bank or provider reversal" };

export const REFUND_STATUS: Record<Refund["status"], string> = {
  requested: "Waiting for approval",
  rejected: "Rejected",
  pending: "Sent to the provider",
  succeeded: "Refunded",
  failed: "Refund failed",
};

export const REQUEST_STATUS: Record<CreditRequest["status"], string> = {
  requested: "Waiting for approval",
  approved: "Approved",
  rejected: "Rejected",
  cancelled: "Cancelled",
};

/** Payment event types in plain words, for staff. */
export const EVENT_LABELS: Record<string, string> = {
  initiated: "Started",
  gateway_response: "Provider answered",
  gateway_error: "Provider error",
  verification: "Checked with the provider",
  callback: "Provider notification",
  status_changed: "Status changed",
  flagged: "Flagged for checking",
  ignored: "Provider message ignored (payment already final)",
  fulfilled: "Credits delivered",
  refund_requested: "Refund requested",
  refund_decided: "Refund decided",
  refund_settled: "Refund settled",
  provider_reversal: "Reversal recorded",
};
