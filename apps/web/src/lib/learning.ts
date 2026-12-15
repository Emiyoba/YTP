/** M8.2 learning providers, keys and categories (M8_1_DESIGN §11, D-214). Types and labels; safe in client code. */

export type ProviderStatus = "requested" | "approved" | "refused" | "suspended" | "withdrawn";

export type LearningProvider = {
  id: string;
  kind: "trainer" | "organisation";
  public_name: string;
  about: string | null;
  status: ProviderStatus;
  reason: string | null;
  decided_at: string | null;
  created_at: string;
  updated_at: string;
};

export type StaffProvider = LearningProvider & {
  organisation: { id: string; name: string; verified: boolean; suspended: boolean } | null;
  trainer: { id: string; name: string; email: string } | null;
};

export type ProviderHistory = { event: string; from_status: string | null; to_status: string | null; reason: string | null; created_at: string };

export type LearningKey = "learning.manager" | "learning.instructor" | "learning.reporting";

export type OrgLearningState = {
  organisation: { id: string; name: string; verified: boolean; suspended: boolean };
  blocked_reason: string | null;
  provider: LearningProvider | null;
  your_keys: LearningKey[];
  you_are_owner: boolean;
  you_can_manage: boolean;
};

export type LearningMemberKeys = { member_id: string; name: string; email: string; role: "owner" | "recruiter"; keys: LearningKey[] };

export type LearningCategory = { id: string; slug: string; name: string; sort_order: number; active: boolean };

export const PROVIDER_STATUS_LABEL: Record<ProviderStatus, string> = {
  requested: "Waiting for YTP",
  approved: "Approved",
  refused: "Not approved",
  suspended: "Suspended by YTP",
  withdrawn: "Withdrawn",
};

export const LEARNING_KEY_HELP: Record<LearningKey, string> = {
  "learning.manager": "Ask YTP to make the organisation a learning provider, and later create courses and give the two permissions below. Owners give it.",
  "learning.instructor": "For courses they are assigned to: learners' first names and progress. Learning managers give it.",
  "learning.reporting": "Counts-only reports for the organisation's courses. Learning managers give it.",
};

/** Tailwind classes for a status label (text stays dark enough for contrast). */
export function providerStatusTone(status: ProviderStatus): string {
  return {
    requested: "border-amber-600 text-amber-800",
    approved: "border-emerald-700 text-emerald-800",
    refused: "border-red-700 text-red-800",
    suspended: "border-red-700 text-red-800",
    withdrawn: "border-slate-500 text-slate-700",
  }[status];
}
