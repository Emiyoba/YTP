/**
 * Finance administration (M4.6, D-122): shapes returned by `admin/finance` (M4.5, D-121) and labels.
 * Every action is checked again by the API: two people for refunds, awards and adjustments.
 */
import { hasPermission } from "@/lib/auth/routing";
import type { SessionUser } from "@/lib/auth/types";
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

/* M4.8 packages and prices (D-124; P1–P6). */

export type PackagePrice = { id: string; amount: number; display: string; per_credit_display: string; since: string };

export type StaffPackage = {
  id: string;
  code: string;
  name: string;
  credits: number;
  on_sale: boolean;
  prices: { ZMW: PackagePrice | null; USD: PackagePrice | null };
  open_requests: number;
  history: { id: string; currency: "ZMW" | "USD"; amount: number; display: string; valid_from: string; valid_until: string | null; set_by: string | null }[];
};

export type PriceLimits = Record<"ZMW" | "USD", { min: number; max: number; display: string }>;

export type StaffPackageList = { data: StaffPackage[]; limits: PriceLimits; you_can_request: boolean };

type Amount = { amount: number; display: string } | null;

export type PriceRequest = {
  id: string;
  kind: "new_package" | "change";
  status: "requested" | "approved" | "rejected" | "cancelled";
  package: { id: string; code: string; name: string; credits: number; on_sale: boolean } | null;
  code: string | null;
  credits: number | null;
  name: string | null;
  put_on_sale: boolean;
  zmw: Amount;
  usd: Amount;
  was: { zmw: Amount; usd: Amount } | null;
  note: string;
  requested_by: string | null;
  decided_by: string | null;
  decided_at: string | null;
  decision_note: string | null;
  created_at: string;
  you_can_decide?: boolean;
  you_requested?: boolean;
};

export const CURRENCY_NAMES: Record<"ZMW" | "USD", string> = { ZMW: "Kwacha (ZMW)", USD: "US dollars (USD)" };

/**
 * Reads an amount typed by staff ("60", "60.5", "1,250.00") into minor units (ngwee or cents), without
 * floating point. Returns null for anything else, including more than two decimals.
 */
export function toMinor(input: string): number | null {
  const text = input.trim().replace(/,/g, "");
  const match = /^(\d{1,9})(?:\.(\d{1,2}))?$/.exec(text);
  if (!match) return null;
  return Number(match[1]) * 100 + Number((match[2] ?? "").padEnd(2, "0"));
}

/** An amount in minor units as staff see it: K60.00 or US$3.00 (thousands separated). */
export function formatMinor(amount: number, currency: "ZMW" | "USD"): string {
  const whole = Math.floor(amount / 100).toLocaleString("en-US");
  const cents = String(amount % 100).padStart(2, "0");
  return `${currency === "ZMW" ? "K" : "US$"}${whole}.${cents}`;
}

/** Whether a new price is outside the everyday limits (P4); the API checks again. */
export function outsideLimits(amount: number, currency: "ZMW" | "USD", limits: PriceLimits): boolean {
  return amount < limits[currency].min || amount > limits[currency].max;
}

/** A warning when a price goes up or down by more than half, shown before the request is sent. */
export function bigChangeWarning(oldAmount: number | null, newAmount: number): string | null {
  if (oldAmount === null || oldAmount <= 0) return null;
  if (newAmount > oldAmount * 1.5) return `This is more than half again the current price (${Math.round((newAmount / oldAmount - 1) * 100)}% higher).`;
  if (newAmount < oldAmount * 0.5) return `This is less than half the current price (${Math.round((1 - newAmount / oldAmount) * 100)}% lower).`;
  return null;
}

/** "Change", "New package" and what a change request asks for, in plain words. */
export function describePriceRequest(r: PriceRequest): string[] {
  const lines: string[] = [];
  if (r.kind === "new_package") {
    lines.push(`New package ${r.code}: ${r.name}, ${r.credits} credits`);
    if (r.zmw) lines.push(`Kwacha price ${r.zmw.display}`);
    if (r.usd) lines.push(`Dollar price ${r.usd.display}`);
    lines.push(r.put_on_sale ? "Goes on sale when approved" : "Starts off sale");
    return lines;
  }
  if (r.name) lines.push(`Name: ${r.package?.name ?? "?"} → ${r.name}`);
  if (r.zmw) lines.push(`Kwacha price: ${r.was?.zmw?.display ?? "none"} → ${r.zmw.display}`);
  if (r.usd) lines.push(`Dollar price: ${r.was?.usd?.display ?? "none"} → ${r.usd.display}`);
  if (r.put_on_sale) lines.push("Put back on sale");
  return lines;
}

/** May the staff member see packages and prices? The API checks again (credits.prices.manage or credits.view_all). */
export function maySeePrices(user: SessionUser): boolean {
  return hasPermission(user, "credits.prices.manage") || hasPermission(user, "credits.view_all");
}
