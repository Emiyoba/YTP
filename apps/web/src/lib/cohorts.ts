/** M8.9 cohorts and sponsored learning (M8_9_PLAN, D-258). Types, labels and paths; safe in client code. */

export type CohortStatus = "draft" | "open" | "closed" | "archived";

/** S10: what an organisation sees per invitation. */
export type InvitationShown = "sent" | "joined" | "not_joined";

export type CohortBrief = {
  id: string;
  name: string;
  status: CohortStatus;
  places: number;
  starts_on: string;
  ends_on: string | null;
  sponsor: string | null;
  joined: number;
};

export type CohortMember = {
  first_name: string | null;
  joined_on: string;
  left: boolean;
  courses: { course_id: string; title: string; status: string; percent: number }[];
};

export type CohortInvitationRow = { id: string; email: string | null; status: InvitationShown; sent_at: string; expires_at: string | null };

export type CohortDetail = Omit<CohortBrief, "joined"> & {
  joined: number;
  note: string | null;
  agreement_id: string | null;
  agreement_cancelled: boolean;
  courses: { id: string }[];
  link: { enabled: boolean; code: string | null };
  members: CohortMember[];
  invitations: CohortInvitationRow[];
};

export type CohortCourseOption = { id: string; title: string; access: string };
export type AgreementOption = { id: string; partner_name: string; ends_at: string };

export type CohortList = { data: CohortBrief[]; courses: CohortCourseOption[]; agreements: AgreementOption[] };

/** S9: the cohort as a learner sees it. */
export type LearnerCohort = {
  id: string;
  name: string;
  note: string | null;
  organisation: string;
  status: CohortStatus;
  starts_on: string;
  ends_on: string | null;
  sponsor: string | null;
  courses: { slug: string; title: string }[];
  shared: string[];
};

export type CohortInvitation = { id: string; expires_at: string; cohort: LearnerCohort };
export type MyCohort = { joined_at: string; cohort: LearnerCohort };
export type CohortLink = { cohort: LearnerCohort; joined: boolean };

/** S12: a count, or "fewer than 5", or "hidden" for a total that would give one away. */
export type Count = number | "fewer than 5" | "hidden";
export type ReportCounts = { invited?: Count; joined: Count; started: Count; completed: Count; certificates: Count };
export type CohortReport = {
  cohorts: { id: string; name: string; status: CohortStatus; sponsored: boolean; organisation?: string; counts: ReportCounts }[];
  courses: { cohort: string; cohort_id: string; course_id: string; title: string; organisation?: string; counts: ReportCounts }[];
  totals: ReportCounts;
};
export type AgreementReport = CohortReport & { agreement: { id: string; reference: string; partner_name: string; status: string } };

export const STATUS_LABEL: Record<CohortStatus, string> = { draft: "Draft", open: "Open", closed: "Closed", archived: "Archived" };
export const STATUS_HELP: Record<CohortStatus, string> = {
  draft: "Not open yet: invitations and the link don't work.",
  open: "Learners can join by invitation or the cohort link.",
  closed: "No one new joins. Learners carry on until the end date.",
  archived: "Kept for the record.",
};
export const INVITATION_LABEL: Record<InvitationShown, string> = { sent: "Sent", joined: "Joined", not_joined: "Not joined" };

export const COUNT_LABEL: Record<keyof ReportCounts, string> = {
  invited: "Invited",
  joined: "Joined",
  started: "Started",
  completed: "Completed",
  certificates: "Certificates or records",
};

export function showCount(c: Count | undefined): string {
  if (c === undefined) return "—";
  if (c === "hidden") return "Not shown";
  return typeof c === "number" ? c.toLocaleString("en-GB") : "Fewer than 5";
}

export const cohortsApi = (organisationId: string) => `/employer/organisations/${encodeURIComponent(organisationId)}/learning/cohorts`;
export const reportsApi = (organisationId: string) => `/employer/organisations/${encodeURIComponent(organisationId)}/learning/reports`;
export const cohortsHref = (organisationId: string) => `/app/employer/organisations/${organisationId}/learning/cohorts`;
export const cohortHref = (organisationId: string, cohortId: string) => `${cohortsHref(organisationId)}/${cohortId}`;
export const reportsHref = (organisationId: string) => `/app/employer/organisations/${organisationId}/learning/reports`;
export const joinHref = (code: string) => `/app/learning/join/${code}`;
export const API_INVITATIONS = "/learning/invitations";
export const API_MY_COHORTS = "/learning/cohorts";

/** S4: addresses typed or pasted, separated by commas, semicolons, spaces or new lines. */
export function splitEmails(text: string): string[] {
  return Array.from(new Set(text.split(/[\s,;]+/).map((e) => e.trim().toLowerCase()).filter((e) => e !== "")));
}

export const EMAIL_PATTERN = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

const dayFormat = new Intl.DateTimeFormat("en-GB", { day: "numeric", month: "long", year: "numeric", timeZone: "UTC" });

export function formatDate(value: string | null): string {
  if (!value) return "";
  return dayFormat.format(new Date(value.length === 10 ? `${value}T00:00:00Z` : value));
}

export function cohortDates(c: { starts_on: string; ends_on: string | null }): string {
  return c.ends_on ? `${formatDate(c.starts_on)} to ${formatDate(c.ends_on)}` : `From ${formatDate(c.starts_on)}`;
}
