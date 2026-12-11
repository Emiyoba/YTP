/**
 * Mentorship (M7, M7_1_DESIGN, D-145, D-146). M7.2: mentor profiles, the account time zone and the adult
 * declaration. Types match the API.
 */

export type MentorProfileStatus = "draft" | "published" | "paused" | "hidden" | "archived";

export type ExperienceBand = "under_2" | "2_to_5" | "5_to_10" | "over_10";

export type NamedRef = { id: string; name: string };

export type AvailabilityRule = { weekday: number; starts_at: string; ends_at: string };

export type MentorProfile = {
  id: string;
  status: MentorProfileStatus;
  paused_reason: "by_mentor" | "role_removed" | null;
  headline: string | null;
  bio: string | null;
  experience_band: ExperienceBand | null;
  max_active_mentees: number;
  accepting_mentees: boolean;
  discoverable: boolean;
  published_at: string | null;
  skills: NamedRef[];
  industries: NamedRef[];
  languages: NamedRef[];
  topics: NamedRef[];
  availability: AvailabilityRule[];
};

export type MentorProfileState = {
  profile: MentorProfile | null;
  time_zone: string;
  adult_declared: boolean;
  missing: string[];
};

export type MentorPreview = {
  id: string;
  display_name: string;
  headline: string | null;
  bio: string | null;
  experience_band: ExperienceBand | null;
  skills: string[];
  industries: string[];
  languages: string[];
  topics: string[];
  accepting_mentees: boolean;
  available_days: number[];
  organisations: string[];
};

export type Topic = { id: string; slug: string; name: string; description: string };

export const STATUS_LABEL: Record<MentorProfileStatus, string> = {
  draft: "Draft (not visible to anyone)",
  published: "Published",
  paused: "Paused (not visible)",
  hidden: "Hidden by YTP while under review",
  archived: "Archived",
};

export const EXPERIENCE_LABEL: Record<ExperienceBand, string> = {
  under_2: "Under 2 years",
  "2_to_5": "2 to 5 years",
  "5_to_10": "5 to 10 years",
  over_10: "Over 10 years",
};

/** ISO weekdays: 1 is Monday. */
export const WEEKDAYS = ["Monday", "Tuesday", "Wednesday", "Thursday", "Friday", "Saturday", "Sunday"] as const;

export function weekdayName(day: number): string {
  return WEEKDAYS[day - 1] ?? "";
}

/* M7.3 (M7_3_PLAN, D-151): organisational participation. */

export type MentorshipMode = "none" | "offers" | "supports";

export type OrgKey = "mentorship.admin" | "mentorship.coordinator" | "mentorship.programme_manager" | "mentorship.content_manager" | "mentorship.reporting";

export type OrgMentorshipState = {
  organisation: { id: string; name: string; mode: MentorshipMode; verified: boolean; suspended: boolean };
  blocked_reason: string | null;
  visible: boolean;
  your_keys: OrgKey[];
  you_are_owner: boolean;
  profile: { status: "draft" | "published" | "hidden"; summary: string | null; how_we_mentor: string | null; published_at: string | null; topics: NamedRef[]; languages: NamedRef[] } | null;
  missing: string[];
};

export type OrgMemberKeys = { member_id: string; name: string; email: string; role: "owner" | "recruiter"; keys: OrgKey[] };

export type AffiliationStatus = "invited" | "active" | "declined" | "ended" | "expired" | "revoked";

export type OrgAffiliation = {
  id: string;
  mentor: string;
  email: string;
  status: AffiliationStatus;
  invited_at: string;
  expires_at: string;
  responded_at: string | null;
  ended_at: string | null;
  end_reason: "by_mentor" | "by_organisation" | "role_removed" | null;
};

export type MyAffiliation = {
  id: string;
  organisation: { id: string; name: string; type: string };
  status: AffiliationStatus;
  show_on_profile: boolean;
  invited_at: string;
  expires_at: string;
  ended_at: string | null;
  end_reason: OrgAffiliation["end_reason"];
};

export type OrgPreview = {
  name: string;
  type: string;
  mode: MentorshipMode;
  summary: string | null;
  how_we_mentor: string | null;
  topics: string[];
  languages: string[];
  mentors: { name: string; headline: string | null }[];
  visible: boolean;
};

export const MODE_LABEL: Record<MentorshipMode, string> = {
  none: "Not taking part in mentorship",
  offers: "Offers mentorship (our mentors mentor young people)",
  supports: "Supports mentorship (we support programmes without mentoring ourselves)",
};

export const KEY_HELP: Record<OrgKey, string> = {
  "mentorship.admin": "Turns mentorship on or off, edits the mentorship profile and gives the other mentorship permissions. Only owners can give this one.",
  "mentorship.coordinator": "Invites mentors to be affiliated with the organisation and ends affiliations.",
  "mentorship.programme_manager": "Will run mentorship programmes (coming in a later stage).",
  "mentorship.content_manager": "Will manage mentorship materials (coming in a later stage).",
  "mentorship.reporting": "Will see counts for the organisation's own programmes (coming in a later stage).",
};

export const AFFILIATION_STATUS_LABEL: Record<AffiliationStatus, string> = {
  invited: "Invitation waiting",
  active: "Affiliated",
  declined: "Declined",
  ended: "Ended",
  expired: "Invitation expired",
  revoked: "Invitation withdrawn",
};

/* M7.4 (M7_4_PLAN, D-156): discovery and requests. */

export type Availability = "accepting" | "full" | "not_accepting";

export type MentorCard = MentorPreview & { availability: Availability };

export type MentorDetail = MentorCard & { your_request: string | null; your_mentor: boolean };

export type OrgCard = { id: string; name: string; type: string; mode: Exclude<MentorshipMode, "none"> };

export type OrgDetail = OrgPreview & { id: string; your_request: string | null };

export type Page<T> = { data: T[]; meta: { current_page: number; last_page: number; total: number } };

export type RequestStatus = "pending" | "offered" | "accepted" | "declined" | "withdrawn" | "expired" | "cancelled";

export type Frequency = "weekly" | "fortnightly" | "monthly";

type RequestCommon = {
  id: string;
  status: RequestStatus;
  objectives: string;
  message: string | null;
  background: string | null;
  frequency: Frequency;
  duration_months: 1 | 3 | 6;
  share_talent_profile: boolean;
  topics: string[];
  sent_at: string;
  expires_at: string;
  responded_at: string | null;
};

export type MenteeRequest = RequestCommon & {
  to: { kind: "mentor" | "organisation"; name: string | null };
  stage: "pending" | "offered" | null;
  decline_message: string | null;
};

export type MenteeRequestsPayload = {
  data: MenteeRequest[];
  limits: { waiting: number; max_waiting: number; month_left: number; month_limit: number };
  has_talent_profile: boolean;
  adult_declared: boolean;
};

export type MentorRequest = RequestCommon & { mentee: string | null; organisation: string | null; offered: boolean; can_answer: boolean };

export type SharedTalentProfile = {
  name: string;
  self_declared: true;
  category: string | null;
  headline: string | null;
  bio: string | null;
  career_interests: string[];
  industries: string[];
  sections: Record<string, Record<string, unknown>[]>;
};

export type OrgRequest = RequestCommon & { mentee: string | null; offered_to: string | null; decline_message: string | null; can_offer: boolean };

export type OrgRequestDetail = OrgRequest & {
  talent_profile: SharedTalentProfile | null;
  offerable_mentors: { mentor_profile_id: string; name: string; headline: string | null }[];
};

export type MentorshipRow = {
  id: string;
  role: "mentor" | "mentee";
  other: string;
  organisation: string | null;
  status: "active" | "paused" | "completed" | "cancelled" | "terminated" | "suspended";
  topics: string[];
  started_at: string;
  ended_at: string | null;
  ended_by_you: boolean | null;
  end_note: string | null;
  request_id: string | null;
};

export type ProfileView = { viewed_at: string; by: string; request_id: string };

export type BlockRow = { id: string; name: string | null; blocked_at: string };

export const AVAILABILITY_LABEL: Record<Availability, string> = {
  accepting: "Accepting requests",
  full: "Full at the moment",
  not_accepting: "Not accepting requests",
};

export const REQUEST_STATUS_LABEL: Record<RequestStatus, string> = {
  pending: "Waiting for an answer",
  offered: "A mentor is considering it",
  accepted: "Accepted",
  declined: "Declined",
  withdrawn: "Withdrawn",
  expired: "Expired",
  cancelled: "Cancelled",
};

export const FREQUENCY_LABEL: Record<Frequency, string> = { weekly: "Every week", fortnightly: "Every two weeks", monthly: "Every month" };

export const MENTORSHIP_STATUS_LABEL: Record<MentorshipRow["status"], string> = {
  active: "Active",
  paused: "Paused",
  completed: "Ended",
  cancelled: "Ended",
  terminated: "Ended",
  suspended: "Under review",
};

/** What the mentee sees for one of their requests; an organisation request never names the mentor before acceptance. */
export function menteeRequestLabel(r: MenteeRequest): string {
  if (r.to.kind === "organisation" && r.stage === "pending") return "With the organisation";
  return REQUEST_STATUS_LABEL[r.status];
}

/** A day in Africa/Lusaka, for dates shown in lists. */
export function shortDate(iso: string | null): string {
  if (!iso) return "";
  return new Intl.DateTimeFormat("en-GB", { dateStyle: "medium", timeZone: "Africa/Lusaka" }).format(new Date(iso));
}
