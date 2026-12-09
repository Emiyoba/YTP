/**
 * Allowances (M5a, D-139): what an organisation or person may use beyond the free default, partner
 * agreements and requests for more. Types match the API; helpers word values the same way everywhere.
 */

export type Period = "rolling_24h" | "day" | "month" | null;

export type GrantSource = "sponsored" | "complimentary" | "staff_correction";

export type GrantSummary = {
  id: string;
  source: GrantSource;
  value: number;
  starts_at: string;
  ends_at: string;
  agreement: { reference: string; partner_name: string } | null;
};

/** The service's explanation of one feature for one holder. */
export type Allowance = {
  feature: string;
  name: string;
  value: number;
  free_value: number;
  period: Period;
  unit: string | null;
  suspended: boolean;
  grant: GrantSummary | null;
  ended_recently: { ended_at: string; value: number; source: GrantSource; revoked: boolean } | null;
};

export type AllowanceRequestStatus = "open" | "granted" | "declined" | "withdrawn";

export type AllowanceRequest = {
  id: string;
  feature: string;
  feature_name: string | null;
  unit: string | null;
  status: AllowanceRequestStatus;
  reason: string;
  value_asked: number | null;
  asked_by: string | null;
  asked_by_id: string | null;
  message: string | null;
  decided_at: string | null;
  grant: GrantSummary | null;
  created_at: string;
};

export type Holding = GrantSummary & { feature: string; feature_name: string; unit: string | null; period: Period; started: boolean };

export type OrganisationAllowances = {
  organisation: { id: string; name: string; suspended: boolean };
  features: (Allowance & { description: string; open_request: string | null; requests_left: number; max_value: number })[];
  holdings: Holding[];
  requests: (AllowanceRequest & { yours: boolean })[];
  limits: { requests_per_window: number; window_days: number };
};

export type CatalogueEntry = {
  code: string;
  name: string;
  description: string;
  kind: "boolean" | "limit";
  subject: "person" | "organisation";
  free_value: number;
  period: Period;
  max_value: number;
  unit: string | null;
};

export type EntitlementsOverview = {
  catalogue: CatalogueEntry[];
  waiting: { requests: number; grants: number; agreements: number; cancellations: number };
  you: { id: string; can_manage: boolean; can_approve: boolean };
};

export type GrantState = "requested" | "rejected" | "cancelled" | "revoked" | "ended" | "not_started" | "current";

export type StaffGrant = {
  id: string;
  feature: string;
  feature_name: string | null;
  unit: string | null;
  period: Period;
  source: GrantSource;
  value: number;
  status: string;
  state: GrantState;
  holder: { kind: "organisation" | "person"; id: string | null; name: string | null };
  starts_at: string;
  ends_at: string;
  reason: string;
  agreement: { id: string; reference: string; partner_name: string } | null;
  request_id: string | null;
  requested_by: string | null;
  requested_by_id: string | null;
  decided_by: string | null;
  decided_at: string | null;
  decision_note: string | null;
  revoked_at: string | null;
  revoked_by: string | null;
  revoke_reason: string | null;
  created_at: string;
};

export type AgreementStatus = "requested" | "approved" | "rejected" | "withdrawn" | "cancelled";

export type StaffAgreement = {
  id: string;
  reference: string;
  partner_name: string;
  status: AgreementStatus;
  running: boolean;
  ended: boolean;
  starts_at: string;
  ends_at: string;
  max_organisations: number;
  organisations_covered: number;
  notes: string;
  terms: { feature: string; name: string | null; unit: string | null; period: Period; value: number }[];
  requested_by: string | null;
  requested_by_id: string | null;
  decided_by: string | null;
  decided_at: string | null;
  decision_note: string | null;
  cancellation: {
    requested_by: string | null;
    requested_by_id: string | null;
    requested_at: string | null;
    reason: string | null;
    cancelled_by: string | null;
    cancelled_at: string | null;
  } | null;
  created_at: string;
};

export type StaffAgreementDetail = StaffAgreement & {
  contact_name: string | null;
  contact_email: string | null;
  organisations: { id: string; name: string | null; added_at: string; current: boolean; removed_at: string | null; removed_reason: string | null }[];
};

export type StaffRequest = AllowanceRequest & {
  organisation: { id: string; name: string | null };
  current: Allowance | null;
  grant_proposed: string | null;
};

export type OrganisationChoice = { id: string; name: string; verification_status: string; suspended: boolean; invitations: number };

export type UsageReport = {
  from: string;
  to: string;
  limits_reached: { feature: string; feature_name: string; organisation: { id: string; name: string }; hours_refused: number; limit: string; last_at: string }[];
  requests: { made: number; open: number; granted: number; declined: number; withdrawn: number; median_hours_to_decide: number | null };
  agreements: {
    id: string;
    reference: string;
    partner_name: string;
    status: AgreementStatus;
    starts_at: string;
    ends_at: string;
    organisations_covered: number;
    max_organisations: number;
    invitations: { sent: number; beyond_free: number; applied: number };
  }[];
};

export const SOURCE_LABEL: Record<GrantSource, string> = {
  sponsored: "Partner programme",
  complimentary: "Complimentary",
  staff_correction: "Staff correction",
};

export const REQUEST_STATUS_LABEL: Record<AllowanceRequestStatus, string> = {
  open: "Waiting for YTP",
  granted: "Granted",
  declined: "Not granted",
  withdrawn: "Withdrawn",
};

export const GRANT_STATE_LABEL: Record<GrantState, string> = {
  requested: "Waiting for approval",
  rejected: "Rejected",
  cancelled: "Cancelled",
  revoked: "Revoked",
  ended: "Ended",
  not_started: "Not started yet",
  current: "Current",
};

export const AGREEMENT_STATUS_LABEL: Record<AgreementStatus, string> = {
  requested: "Waiting for approval",
  approved: "Approved",
  rejected: "Rejected",
  withdrawn: "Withdrawn",
  cancelled: "Cancelled",
};

export function periodText(period: Period): string {
  return period === "rolling_24h" ? "in any 24 hours" : period === "day" ? "a day" : period === "month" ? "a month" : "";
}

/** "50 invitations in any 24 hours", or "On" for a feature that is on or off. */
export function valueText(value: number, unit: string | null, period: Period): string {
  if (period === null) return value > 0 ? "On" : "Off";
  return [String(value), unit, periodText(period)].filter(Boolean).join(" ");
}

/** A grant's end is the start of the day after its last day: show the last day (Lusaka). */
export function lastDay(endsAt: string): string {
  return lusakaDate(new Date(new Date(endsAt).getTime() - 1000).toISOString());
}

export function lusakaDate(iso: string): string {
  return new Date(iso).toLocaleDateString("en-GB", { day: "numeric", month: "long", year: "numeric", timeZone: "Africa/Lusaka" });
}

/** Today's date in Lusaka as YYYY-MM-DD, plus a number of days. */
export function lusakaDay(addDays = 0): string {
  const now = new Date(Date.now() + addDays * 86_400_000);
  return new Intl.DateTimeFormat("en-CA", { timeZone: "Africa/Lusaka", year: "numeric", month: "2-digit", day: "2-digit" }).format(now);
}

/** Why the value is what it is, in a sentence for the organisation. */
export function allowanceReason(a: Allowance): string {
  if (a.suspended) return "Your organisation is suspended, so only the free limit applies.";
  if (a.grant) {
    const from = a.grant.agreement ? `through the partner programme of ${a.grant.agreement.partner_name}` : "given by YTP";
    return `Raised from the free ${a.free_value} ${from}, until ${lastDay(a.grant.ends_at)}.`;
  }
  if (a.ended_recently) return `The free limit. A higher limit ended on ${lastDay(a.ended_recently.ended_at)}.`;
  return "The free limit for every organisation.";
}
