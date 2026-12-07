/**
 * Payments and credits (M4.6, D-122): the shapes returned by the YTP API and the wording the screens use.
 * Amounts always come from the API already formatted in the payment's currency (for example K50.00 or
 * US$3.00); the screens never convert or calculate prices.
 */
import type { SessionUser } from "@/lib/auth/types";

export type PaymentStatus = "pending" | "succeeded" | "failed" | "cancelled" | "expired";

export type PaymentSummary = {
  id: string;
  reference: string;
  purpose: string;
  amount: number;
  currency: string;
  display_amount: string;
  status: PaymentStatus;
  being_checked: boolean;
  message: string;
  details: { package_name?: string; credits?: number; billing_country?: string } & Record<string, unknown>;
  created_at: string;
  expires_at: string;
  settled_at: string | null;
};

export type PaymentDetail = PaymentSummary & { history: { what: "started" | PaymentStatus; at: string }[] };

export type CreditEntry = { id: string; type: CreditType; reason: string; amount: number; balance_after: number; at: string };

export type CreditType = "purchase" | "award" | "use" | "refund" | "reversal" | "adjustment";

export type Wallet = {
  /** GET me/credits returns this as `data`, with paging in `meta` beside it. */
  balance: number;
  about: string;
  history: CreditEntry[];
};

export type CreditPackage = {
  code: string;
  name: string;
  credits: number;
  price: { amount: number; currency: string; display: string } | null;
};

export type PackageList = {
  suggested_country: string | null;
  country: string | null;
  currency: string | null;
  currency_rule: string;
  about: string;
  packages: CreditPackage[];
};

/** Whether the person's payment and wallet screens are switched on (F10). The API enforces it too. */
export function paymentsEnabled(user: SessionUser): boolean {
  return user.features?.payments === true;
}

export const CREDIT_TYPE_LABELS: Record<CreditType, string> = {
  purchase: "Purchase",
  award: "Award",
  use: "Used",
  refund: "Given back",
  reversal: "Reversal",
  adjustment: "Adjustment",
};

/** Plain wording for each status. A success is only ever shown after the API confirms it. */
export const STATUS_LABELS: Record<PaymentStatus, string> = {
  pending: "Being verified",
  succeeded: "Successful",
  failed: "Failed",
  cancelled: "Cancelled",
  expired: "Expired",
};

export function statusTone(status: PaymentStatus): "success" | "error" | "info" {
  if (status === "succeeded") return "success";
  if (status === "pending") return "info";
  return "error";
}

/** "+50" for credits added, "−10" for credits taken (a real minus sign for screen readers and print). */
export function signedCredits(amount: number): string {
  return amount > 0 ? `+${amount}` : `−${Math.abs(amount)}`;
}

/** A fresh idempotency key for one purchase attempt (the same key makes a retried request safe). */
export function newIdempotencyKey(): string {
  return `buy-${crypto.randomUUID().replaceAll("-", "")}`;
}

/** Base path of the wallet in each workspace that has one. */
export function walletPath(workspace: "talent" | "employer"): string {
  return `/app/${workspace}/wallet`;
}

export type Page = { current_page: number; last_page: number; total: number };
