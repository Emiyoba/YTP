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
  "mentorship.coordinator": "Invites mentors to be affiliated with the organisation, ends affiliations and matches programme participants with mentors.",
  "mentorship.programme_manager": "Creates and runs mentorship programmes: applications, participants, resources, sessions, suggested milestones, supporters and the programme dashboard.",
  "mentorship.content_manager": "Manages the organisation's mentorship library and modules, and reviews links offered by supporting organisations.",
  "mentorship.reporting": "Sees totals for the organisation's programmes on the programme dashboard, without names.",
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
  /** M7.7a: the programme the mentorship is part of, if any. */
  programme: { id: string; title: string | null; ends_on: string | null } | null;
  /** M7.5a: the next upcoming session's start, and milestones the mentor marked done that wait for the mentee. */
  next_session_at: string | null;
  milestones_waiting: number;
  open_actions: number;
  /** M7.8b: messages from the other person you have not read. */
  unread_messages: number;
};

export type ProfileView = { viewed_at: string; by: string; request_id: string | null; programme_application_id: string | null };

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

/* M7.5a (M7_5_PLAN, D-161): working together ---------------------------------------------------- */

export type AgreementView = {
  id: string;
  version: number;
  status: "proposed" | "changes_requested" | "accepted" | "superseded" | "withdrawn";
  frequency: Frequency;
  communication: string | null;
  expected_months: 1 | 3 | 6;
  ground_rules: string;
  goals: { id?: string; title: string; description: string | null }[];
  proposed_by_you: boolean;
  you_accepted: boolean;
  other_accepted: boolean;
  change_request: string | null;
  proposed_at: string;
  can_answer: boolean;
};

export type MilestoneStatus = "suggested" | "planned" | "in_progress" | "marked_done" | "achieved" | "dropped";

export type MilestoneAction = "accept-suggestion" | "start" | "mark-done" | "confirm" | "return" | "acknowledge" | "drop";

export type MilestoneView = {
  id: string;
  goal_id: string;
  title: string;
  done_means: string | null;
  due_on: string | null;
  status: MilestoneStatus;
  marked_done_by: "mentor" | "mentee" | null;
  done_note: string | null;
  confirmed_at: string | null;
  acknowledged: boolean;
  drop_reason: string | null;
  suggested_by_mentee: boolean;
  /** M7.7b: adopted from a suggested milestone of the programme. */
  from_programme?: boolean;
  can: MilestoneAction[];
  evidence: EvidenceView[];
  can_add_evidence: boolean;
};

export type GoalView = {
  id: string;
  title: string;
  description: string | null;
  status: "active" | "dropped";
  progress: { achieved: number; total: number };
  milestones: MilestoneView[];
  can_add: boolean;
};

export type SessionStatus = "proposed" | "scheduled" | "reschedule_requested" | "completed" | "missed" | "cancelled" | "disputed";

export type SessionAction = "accept" | "confirm" | "decline" | "reschedule" | "accept-reschedule" | "decline-reschedule" | "cancel" | "outcome" | "dispute" | "link";

export type SessionRow = {
  id: string;
  mentorship_id: string | null;
  kind: "one_to_one" | "group" | "programme";
  /** M7.7b: the programme a programme session belongs to. */
  programme_id?: string | null;
  title: string;
  starts_at: string;
  ends_at: string;
  duration_minutes: number;
  status: SessionStatus;
  booked: boolean;
  has_link: boolean;
  proposed_by_you: boolean;
  reschedule: { starts_at: string; duration_minutes: number; by_you: boolean } | null;
  cancellation: { kind: "cancelled" | "declined" | "not_confirmed" | "mentorship_ended"; by_you: boolean; reason: string | null; late: boolean } | null;
  outcome_by_you: boolean | null;
  dispute_note: string | null;
  your_response: ParticipantResponse | null;
  can: SessionAction[];
};

export type SessionDetail = SessionRow & {
  objectives: string | null;
  meeting_link: string | null;
  provider: string | null;
  organiser_is_you: boolean;
  participants: { name: string; role: "organiser" | "participant"; response: ParticipantResponse; you: boolean }[];
  mentorship: { id: string; status: MentorshipRow["status"]; other: string; role: "mentor" | "mentee" } | null;
  agenda: AgendaItem[];
  shared_notes: SharedNoteView[];
  tools: ("agenda" | "note")[];
  /** M7.7b: in a programme session, other participants' names are hidden from all but the organiser. */
  names_hidden?: boolean;
  /** M7.8a (Q6): the reminder email for this session could not be sent to the viewer. */
  reminder_failed?: boolean;
  attending?: number;
  programme?: { id: string; title: string | null } | null;
};

export type MentorshipWork = MentorshipRow & {
  agreement: AgreementView | null;
  proposal: AgreementView | null;
  agreement_history: { version: number; frequency: Frequency; expected_months: number; goals: AgreementView["goals"]; accepted_at: string | null }[];
  goals: GoalView[];
  upcoming: SessionRow[];
  past: SessionRow[];
  can: ("pause" | "resume" | "end" | "propose-agreement" | "book" | "propose-session")[];
  session_minutes: number;
  default_ground_rules: string;
  actions: ActionItemView[];
  reflections: ReflectionView[];
  tools: ("add-action" | "reflect" | "summary")[];
  materials: SharedMaterialView[];
  /** M7.6b: modules assigned in this mentorship. */
  modules: AssignedModuleView[];
  /** M7.7b: the programme's suggested milestones (shown to the mentor) and what the organisation sees. */
  suggested_milestones?: SuggestedMilestone[];
  programme_transparency?: string | null;
};

export type FreeTime = { starts_at: string; ends_at: string };

export const SESSION_DURATIONS = [30, 45, 60, 90] as const;

export const MILESTONE_STATUS_LABEL: Record<MilestoneStatus, string> = {
  suggested: "Suggested by the mentee",
  planned: "Planned",
  in_progress: "In progress",
  marked_done: "Waiting for the mentee to confirm",
  achieved: "Achieved",
  dropped: "Dropped",
};

export const MILESTONE_ACTION_LABEL: Record<MilestoneAction, string> = {
  "accept-suggestion": "Accept suggestion",
  start: "Start",
  "mark-done": "Mark done",
  confirm: "Confirm achieved",
  return: "Not yet",
  acknowledge: "Acknowledge",
  drop: "Drop",
};

export const SESSION_STATUS_LABEL: Record<SessionStatus, string> = {
  proposed: "Waiting for confirmation",
  scheduled: "Scheduled",
  reschedule_requested: "New time proposed",
  completed: "Took place",
  missed: "Missed",
  cancelled: "Cancelled",
  disputed: "Outcome disputed",
};

/** A session's state in a few words, from the viewer's side. */
export function sessionLabel(s: SessionRow): string {
  if (s.status === "proposed") return s.proposed_by_you ? "Waiting for the other person to confirm" : "Waiting for you to confirm";
  if (s.status === "reschedule_requested") return s.reschedule?.by_you ? "You asked for a new time" : "A new time is proposed to you";
  if (s.status === "cancelled" && s.cancellation) {
    if (s.cancellation.kind === "declined") return "Declined";
    if (s.cancellation.kind === "not_confirmed") return "Not confirmed in time";
    if (s.cancellation.kind === "mentorship_ended") return "Cancelled: the mentorship ended";
    return s.cancellation.by_you ? "Cancelled by you" : "Cancelled";
  }
  return SESSION_STATUS_LABEL[s.status];
}

/** A date and time in the viewer's own zone, naming the zone (H20). */
export function zonedTime(iso: string, timeZone: string): string {
  const text = new Intl.DateTimeFormat("en-GB", { weekday: "short", day: "numeric", month: "short", year: "numeric", hour: "2-digit", minute: "2-digit", timeZone }).format(new Date(iso));
  return `${text} (${timeZone.replace(/_/g, " ")})`;
}

/** The value for a datetime-local input, in the given zone. */
export function toLocalInput(iso: string, timeZone: string): string {
  const parts = Object.fromEntries(
    new Intl.DateTimeFormat("en-GB", { year: "numeric", month: "2-digit", day: "2-digit", hour: "2-digit", minute: "2-digit", hourCycle: "h23", timeZone })
      .formatToParts(new Date(iso))
      .map((p) => [p.type, p.value]),
  );
  return `${parts.year}-${parts.month}-${parts.day}T${parts.hour}:${parts.minute}`;
}

/** A datetime-local value read in the given zone, as UTC ISO 8601. Handles daylight saving by correcting once. */
export function fromLocalInput(value: string, timeZone: string): string {
  const guess = new Date(`${value}:00Z`);
  const offset = (d: Date) => new Date(`${toLocalInput(d.toISOString(), timeZone)}:00Z`).getTime() - d.getTime();
  let utc = new Date(guess.getTime() - offset(guess));
  utc = new Date(guess.getTime() - offset(utc));
  return utc.toISOString().replace(/\.\d{3}Z$/, "Z");
}

/** A date and time in Africa/Lusaka, for lists that have no viewer time zone to hand. */
export function shortDateTime(iso: string): string {
  return new Intl.DateTimeFormat("en-GB", { dateStyle: "medium", timeStyle: "short", timeZone: "Africa/Lusaka" }).format(new Date(iso)) + " (Lusaka time)";
}

/* M7.5b (M7_5_PLAN §4.5, D-161): between sessions. */

export type ParticipantResponse = "invited" | "accepted" | "declined" | "removed";

export type AgendaItem = { id: string; text: string; done: boolean; yours: boolean; author: string };

export type SharedNoteView = {
  id: string;
  body: string;
  yours: boolean;
  version: number;
  author: string;
  locked: boolean;
  editable_until: string;
  updated_at: string;
};

export type ActionItemView = {
  id: string;
  title: string;
  owner: "mentor" | "mentee";
  mine: boolean;
  due_on: string | null;
  done_at: string | null;
  session_id: string | null;
};

export type ReflectionView = { id: string; body: string; shared: boolean; session_id: string | null; created_at: string; yours: boolean };

export type PrivateNote = { id: string; body: string; mentorship_id: string | null; session_id: string | null; created_at: string; updated_at: string };

export type TimelineItem = { at: string; kind: string; text: string };

export type MentorshipSummary = {
  mentee: string;
  mentor: string;
  organisation: string | null;
  started_at: string;
  ended_at: string | null;
  status: "completed" | "ended early";
  agreement: { frequency: Frequency; expected_months: number } | null;
  goals: { title: string; achieved: { title: string; on: string | null }[] }[];
  sessions_held: number;
  session_dates: string[];
  actions_done: number;
  disclaimer: string;
  can_download: boolean;
};

export const GROUP_MIN = 2;
export const GROUP_MAX = 20;

/** "2 open actions" for the mentorship lists. */
export function openActionsLabel(count: number): string | null {
  if (count <= 0) return null;
  return `${count} open ${count === 1 ? "action" : "actions"}`;
}

/** Who an action belongs to, from the viewer's side. */
export function actionOwnerLabel(a: Pick<ActionItemView, "owner" | "mine">): string {
  if (a.mine) return "Yours";
  return a.owner === "mentor" ? "The mentor's" : "The mentee's";
}

/* M7.6a "Personal library" (M7_6_PLAN §4.2, D-170) ------------------------------------------- */

export type MaterialUsage = "own" | "permission" | "open_licence";

export type FileStatus = "pending" | "clean" | "infected" | "failed" | "removed";

export type MaterialFile = { name: string | null; size_bytes: number; mime_type: string; status: FileStatus };

export type MaterialAction = "edit" | "replace" | "share" | "archive" | "restore" | "delete";

export type Material = {
  id: string;
  kind: "file" | "link";
  title: string;
  description: string | null;
  topic_id: string | null;
  topic: string | null;
  usage: MaterialUsage;
  licence: string | null;
  status: "active" | "archived";
  /** M7.9a (T7): hidden by YTP moderation, with the reason; only the owner can open it, and it cannot be shared. */
  hidden?: boolean;
  hidden_reason?: string | null;
  version: number;
  file: MaterialFile | null;
  url: string | null;
  /** Null in an organisation's library: content managers never see shares to mentees (M7.6b). */
  open_shares: number | null;
  /** M7.6b: who added an organisation's item (null in a mentor's own library, or once that account is gone). */
  added_by?: string | null;
  updated_at: string | null;
  can: MaterialAction[];
  versions?: { version: number; note: string | null; created_at: string | null; kind: "file" | "link"; file: MaterialFile | null }[];
  shares?: { id: string; mentorship_id: string; mentee_name: string | null; shared_at: string; first_opened_at: string | null; done_at: string | null }[];
};

export type LibraryMeta = {
  quota: { used_bytes: number; limit_bytes: number };
  max_items: number;
  mentorships: { id: string; mentee_name: string | null; status: "active" | "paused" }[];
};

export type SharedMaterialView = {
  id: string;
  /** M7.9a: the item itself, for reporting it. */
  material_id?: string;
  available: boolean;
  title: string;
  description: string | null;
  kind: "file" | "link" | null;
  /** M7.6b: shared from the organisation the mentorship came through. */
  from_organisation?: boolean;
  /** M7.7b: given by the programme; only its managers remove it. */
  from_programme?: boolean;
  version: number | null;
  updated_at: string | null;
  shared_at: string;
  withdrawn: boolean;
  first_opened_at: string | null;
  done_at: string | null;
  can: ("open" | "done" | "undone" | "withdraw")[];
};

export type EvidenceView = {
  id: string;
  label: string;
  kind: "file" | "link";
  file_status: FileStatus | null;
  added_by: "mentor" | "mentee";
  added_at: string | null;
  can: ("open" | "remove")[];
};

/* M7.6b: organisation libraries and modules --------------------------------------------------------- */

export type ModuleItemKind = "topic" | "resource" | "activity" | "reflection" | "discussion";
export type ModuleStatus = "draft" | "published" | "archived";

export type ModuleItem = {
  id: string;
  position: number;
  kind: ModuleItemKind;
  title: string;
  body: string | null;
  required: boolean;
  material: { id: string; title: string; kind: "file" | "link"; status: "active" | "archived" } | null;
};

export type MentorshipModule = {
  id: string;
  title: string;
  description: string | null;
  objectives: string | null;
  estimated_minutes: number | null;
  status: ModuleStatus;
  revision: number;
  published_at: string | null;
  updated_at: string | null;
  item_count: number;
  added_by: string | null;
  /** Null for an organisation's module: content managers never see assignments. */
  open_assignments: number | null;
  can: ("edit" | "publish" | "archive")[];
  items?: ModuleItem[];
};

export type ModulesMeta = {
  max_items: number;
  max_modules: number;
  disclaimer: string;
  materials: { id: string; title: string; kind: "file" | "link" }[];
};

export type AssignedModuleView = {
  id: string;
  available: boolean;
  title: string;
  description: string | null;
  objectives: string | null;
  estimated_minutes: number | null;
  from_organisation: boolean;
  from_programme?: boolean;
  assigned_at: string;
  withdrawn: boolean;
  progress: { done: number; required: number };
  complete: boolean;
  items: {
    id: string;
    kind: ModuleItemKind;
    title: string;
    body: string | null;
    required: boolean;
    archived: boolean;
    material: { title: string; kind: "file" | "link" } | null;
    done_at: string | null;
    answer: string | null;
    answer_shared: boolean;
    can: ("open" | "done" | "undone")[];
  }[];
  can: "withdraw"[];
};

/** What the mentor may still share or assign in one mentorship (own and, N9, the organisation's). */
export type LibraryOptions = {
  materials: { id: string; title: string; kind: "file" | "link"; from_organisation: boolean }[];
  modules: { id: string; title: string; estimated_minutes: number | null; from_organisation: boolean }[];
};

/** The same words as the API (Modules::DISCLAIMER). */
export const MODULE_DISCLAIMER = "Completing a module records that you took part. It is not a qualification or an assessment of your skills.";

export const MODULE_KIND_LABEL: Record<ModuleItemKind, string> = {
  topic: "Topic",
  resource: "Resource",
  activity: "Activity",
  reflection: "Reflection question",
  discussion: "Discussion point",
};

export const MODULE_STATUS_LABEL: Record<ModuleStatus, string> = {
  draft: "Draft",
  published: "Published",
  archived: "Archived",
};

/** "2 of 3 required items done": progress records taking part, never a score. */
export function moduleProgressLabel(p: { done: number; required: number }): string {
  if (p.required === 0) return "No required items";
  return `${p.done} of ${p.required} required ${p.required === 1 ? "item" : "items"} done`;
}

/** "45 minutes" or "2 hours 30 minutes". */
export function moduleDuration(minutes: number | null): string | null {
  if (minutes === null) return null;
  const h = Math.floor(minutes / 60);
  const m = minutes % 60;
  const parts = [h > 0 ? `${h} ${h === 1 ? "hour" : "hours"}` : null, m > 0 ? `${m} minutes` : null].filter(Boolean);
  return parts.join(" ");
}

export const USAGE_LABEL: Record<MaterialUsage, string> = {
  own: "I made this",
  permission: "I have permission to share it",
  open_licence: "It has an open licence",
};

export const FILE_STATUS_LABEL: Record<FileStatus, string> = {
  pending: "Being checked for security",
  clean: "Ready",
  infected: "Failed the security check",
  failed: "Could not be checked",
  removed: "Removed",
};

export const EVIDENCE_MAX = 3;

/** "1.2 MB" or "350 KB". */
export function fileSize(bytes: number): string {
  return bytes >= 1024 * 1024 ? `${(bytes / (1024 * 1024)).toFixed(1)} MB` : `${Math.max(1, Math.round(bytes / 1024))} KB`;
}

/** What the mentor sees of one share (N12). */
export function materialProgressLabel(m: Pick<SharedMaterialView, "first_opened_at" | "done_at">): string {
  if (m.done_at) return `Done ${shortDate(m.done_at)}`;
  if (m.first_opened_at) return `Opened ${shortDate(m.first_opened_at)}`;
  return "Not opened yet";
}

/* M7.7a: mentorship programmes (M7_7_PLAN, D-179) ---------------------------------------------- */

export type ProgrammeStatus = "draft" | "published" | "applications_open" | "applications_closed" | "active" | "completed" | "suspended" | "archived";

export type ProgrammeAdmission = "reviewed" | "first_come";

export type ProgrammeAction = "edit" | "publish" | "open" | "close" | "start" | "complete" | "suspend" | "resume" | "archive" | "delete";

export type ApplicationStatus = "submitted" | "accepted" | "declined" | "withdrawn" | "confirmed" | "lapsed" | "cancelled";

export type ParticipantStatus = "waiting_for_mentor" | "offered" | "matched" | "left" | "removed" | "completed";

export type ProgrammeFields = {
  title: string;
  summary: string;
  description: string;
  objectives: string | null;
  eligibility: string[];
  admission: ProgrammeAdmission;
  places: number;
  per_mentor_limit: number | null;
  applications_open_on: string;
  applications_close_on: string;
  starts_on: string;
  ends_on: string;
};

export type ProgrammeRow = ProgrammeFields & {
  id: string;
  topics: NamedRef[];
  status: ProgrammeStatus;
  suspended_from: ProgrammeStatus | null;
  status_note: string | null;
  places_taken: number;
  applications_waiting: number;
  waiting_for_mentor: number;
  matched: number;
  you_manage: boolean;
};

export type ProgrammeApplicationRow = {
  id: string;
  applicant: string | null;
  statement: string;
  status: ApplicationStatus;
  share_talent_profile: boolean;
  applied_at: string;
  decided_at: string | null;
  decision_message: string | null;
  confirm_by: string | null;
};

export type ProgrammeMemberRow = {
  id: string;
  mentee: string | null;
  status: ParticipantStatus;
  offered_to: string | null;
  offer_expires_at: string | null;
  mentor: string | null;
  joined_at: string;
  ended_at: string | null;
  removal_reason: string | null;
};

export type ProgrammeFull = ProgrammeRow & {
  can: ProgrammeAction[];
  you_coordinate: boolean;
  you_administer: boolean;
  managers: { id: string; member_id: string; name: string | null }[];
  mentors: { id: string; user_id: string; name: string | null; status: "invited" | "active" }[];
  members: ProgrammeMemberRow[];
  applications?: ProgrammeApplicationRow[];
  invitable_mentors?: { user_id: string; name: string }[];
};

export type ProgrammesMeta = {
  can_create: boolean;
  max_programmes: number;
  max_places: number;
  max_eligibility: number;
  max_topics: number;
  max_months: number;
  today: string;
  managers_available: { member_id: string; name: string }[];
};

export type ProgrammeCard = {
  id: string;
  title: string;
  summary: string;
  status: ProgrammeStatus;
  admission: ProgrammeAdmission;
  organisation: { id: string; name: string | null };
  topics: string[];
  applications_open_on: string;
  applications_close_on: string;
  starts_on: string;
  ends_on: string;
  places_left: number | null;
};

export type MyProgrammeApplication = {
  id: string;
  status: ApplicationStatus;
  statement: string;
  share_talent_profile: boolean;
  programme: { id: string; title: string; organisation: string | null; status: ProgrammeStatus; starts_on: string; ends_on: string } | null;
  applied_at: string;
  decision_message: string | null;
  confirm_by: string | null;
  participation: { status: ParticipantStatus; mentor: string | null; mentorship_id: string | null; removal_reason: string | null } | null;
  /** M7.8b: the programme's announcements to participants (empty after leaving). */
  announcements?: ProgrammeAnnouncement[];
};

export type ProgrammeDetail = ProgrammeCard & {
  description: string;
  objectives: string | null;
  eligibility: string[];
  your_application: MyProgrammeApplication | null;
  has_talent_profile: boolean;
  /** M7.7b: supporting organisations and what the organisation sees of participants. */
  supporters?: { name: string | null; statement: string | null; sponsored_places: number | null }[];
  transparency?: string;
};

export type ProgrammeInvitation = {
  id: string;
  status: "invited" | "active";
  invited_at: string;
  programme: { id: string; title: string; summary: string; organisation: string | null; status: ProgrammeStatus; starts_on: string; ends_on: string; per_mentor_limit: number | null };
  /** M7.8b: the programme's announcements to mentors (for an active place). */
  announcements?: ProgrammeAnnouncement[];
};

export type ProgrammeOffer = {
  id: string;
  mentee: string | null;
  statement: string | null;
  programme: { id: string; title: string | null; organisation: string | null };
  offer_expires_at: string | null;
};

export const PROGRAMME_STATUS_LABEL: Record<ProgrammeStatus, string> = {
  draft: "Draft (not visible)",
  published: "Published · applications not open yet",
  applications_open: "Taking applications",
  applications_closed: "Applications closed",
  active: "Running",
  completed: "Completed",
  suspended: "Suspended",
  archived: "Archived",
};

export const PROGRAMME_ACTION_LABEL: Record<Exclude<ProgrammeAction, "edit">, string> = {
  publish: "Publish",
  open: "Open applications",
  close: "Close applications",
  start: "Start the programme",
  complete: "Complete the programme",
  suspend: "Suspend",
  resume: "Resume",
  archive: "Archive",
  delete: "Delete draft",
};

export const ADMISSION_LABEL: Record<ProgrammeAdmission, string> = {
  reviewed: "Reviewed: a manager accepts or declines each application",
  first_come: "First come: applications are accepted while places remain",
};

export const APPLICATION_STATUS_LABEL: Record<ApplicationStatus, string> = {
  submitted: "Waiting for an answer",
  accepted: "Place offered · confirm it",
  declined: "Declined",
  withdrawn: "Withdrawn",
  confirmed: "Place confirmed",
  lapsed: "Place not confirmed in time",
  cancelled: "Cancelled (the programme ended)",
};

export const PARTICIPANT_STATUS_LABEL: Record<ParticipantStatus, string> = {
  waiting_for_mentor: "Waiting for a mentor",
  offered: "Offered to a mentor",
  matched: "Matched with a mentor",
  left: "Left the programme",
  removed: "Removed from the programme",
  completed: "Completed",
};

/** "3 of 10 places taken". */
export function placesLabel(p: Pick<ProgrammeRow, "places" | "places_taken">): string {
  return `${p.places_taken} of ${p.places} ${p.places === 1 ? "place" : "places"} taken`;
}

/** "Applications 11 Jan to 21 Jan 2027 · runs 25 Jan to 25 Jul 2027" from calendar dates (no time zone shift). */
export function programmeDates(p: Pick<ProgrammeFields, "applications_open_on" | "applications_close_on" | "starts_on" | "ends_on">): string {
  return `Applications ${calendarDate(p.applications_open_on)} to ${calendarDate(p.applications_close_on)} · runs ${calendarDate(p.starts_on)} to ${calendarDate(p.ends_on)}`;
}

/** A calendar date ("2027-01-25") as "25 Jan 2027", without converting through a time zone. */
export function calendarDate(day: string): string {
  const [y, m, d] = day.split("-").map(Number);
  const month = ["Jan", "Feb", "Mar", "Apr", "May", "Jun", "Jul", "Aug", "Sep", "Oct", "Nov", "Dec"][(m ?? 1) - 1];
  return `${d} ${month} ${y}`;
}

/** What the applicant sees as the state of their application and participation. */
export function myProgrammeLabel(a: Pick<MyProgrammeApplication, "status" | "participation">): string {
  if (a.participation) {
    return a.participation.status === "matched" && a.participation.mentor ? `Matched with ${a.participation.mentor}` : PARTICIPANT_STATUS_LABEL[a.participation.status];
  }
  return APPLICATION_STATUS_LABEL[a.status];
}

/* M7.7b: running a programme (M7_7_PLAN §4.3 to §4.7, D-179, P10 to P14) ------------------------------ */

export type SuggestedMilestone = { id: string; title: string; done_means: string | null; suggested_week: number | null; adopted: boolean };

export type ProgrammeResource = { id: string; kind: "module" | "material"; title: string; item_status: string | null; added_at: string };

export type MilestoneTemplate = { id: string; title: string; done_means: string | null; suggested_week: number | null; position: number };

export type ProgrammeSessionRow = {
  id: string;
  title: string;
  starts_at: string;
  ends_at: string;
  duration_minutes: number;
  status: SessionStatus;
  organiser: string | null;
  organised_by_you: boolean;
  invited: number;
  attending: number;
  you_take_part: boolean;
};

export type SessionInvitees = { participants: { member_id: string; name: string | null }[]; mentors: number };

export type SupporterStatus = "invited" | "active" | "declined" | "ended";

export type ProgrammeSupporterRow = {
  id: string;
  organisation: { id: string; name: string | null };
  status: SupporterStatus;
  statement: string | null;
  sponsored_places: number | null;
  invited_at: string;
  responded_at: string | null;
  ended_at: string | null;
  ended_side: "programme" | "supporter" | null;
};

export type ProgrammeDelivery = {
  you_manage: boolean;
  resources: ProgrammeResource[];
  resource_options: { modules: { id: string; title: string }[]; materials: { id: string; title: string; kind: "file" | "link" }[] } | null;
  templates: MilestoneTemplate[];
  sessions: ProgrammeSessionRow[];
  session_invitees: SessionInvitees | null;
  supporters: ProgrammeSupporterRow[];
  /** M7.8b: announcements with their audience and author; only managers post. */
  announcements: ProgrammeAnnouncement[];
  can_announce: boolean;
  limits: {
    resources: number;
    templates: number;
    session_people: number;
    upcoming_sessions: number;
    supporters: number;
    durations: number[];
    announcements_per_day: number;
    announcement_length: number;
  };
};

export type MentorProgrammeSessions = {
  programme: { id: string; title: string; status: ProgrammeStatus };
  sessions: ProgrammeSessionRow[];
  session_invitees: SessionInvitees;
  limits: { session_people: number; durations: number[] };
};

export type ContributionStatus = "submitted" | "accepted" | "declined";

export type ProgrammeContribution = {
  id: string;
  title: string;
  description: string | null;
  url: string;
  usage: string;
  licence: string | null;
  status: ContributionStatus;
  review_message: string | null;
  submitted_at: string;
  reviewed_at: string | null;
};

export type ContributionForReview = ProgrammeContribution & { programme: { id: string; title: string | null }; supporter: string | null };

export type SupportedProgramme = ProgrammeSupporterRow & {
  programme: (ProgrammeCard & { description: string; objectives: string | null }) | null;
  contributions: ProgrammeContribution[];
};

export type SupportedMeta = { usages: string[]; max_waiting: number };

export type DashboardTotals = {
  applications_waiting: number;
  participants: number;
  waiting_for_mentor: number;
  participants_completed: number;
  mentorships_active: number;
  mentorships_paused: number;
  mentorships_completed: number;
  mentorships_quiet: number;
  mentorships_flagged: number;
  sessions_held: number;
  sessions_missed: number;
  milestones_achieved: number;
  milestones_overdue: number;
  milestones_awaiting_confirmation: number;
  modules_completed: number;
};

export type DashboardMentorship = {
  mentor: string;
  mentee: string;
  status: MentorshipRow["status"];
  started_at: string;
  ended_at: string | null;
  sessions_held: number;
  sessions_missed: number;
  milestones_achieved: number;
  milestones_overdue: number;
  milestones_awaiting_confirmation: number;
  modules_completed: number;
  days_since_activity: number | null;
  quiet: boolean;
  flagged: boolean;
};

export type ProgrammeDashboardView = DashboardTotals & {
  programme: { id: string; title: string; status: ProgrammeStatus; places: number };
  quiet_days: number;
  mentorships: DashboardMentorship[];
};

export type OrganisationDashboardView = {
  managed: ({ id: string; title: string; status: ProgrammeStatus; places: number } & DashboardTotals)[];
  totals: (DashboardTotals & { programmes: number; programmes_running: number }) | null;
};

export const SUPPORTER_STATUS_LABEL: Record<SupporterStatus, string> = {
  invited: "Invited",
  active: "Supporting",
  declined: "Declined",
  ended: "Ended",
};

export const CONTRIBUTION_STATUS_LABEL: Record<ContributionStatus, string> = {
  submitted: "Waiting for review",
  accepted: "Accepted into the library",
  declined: "Declined",
};

/** M7.8a (Q3, D-189): "Emails about mentorship". The mentorship list keeps every notice whatever is chosen. */
export type NoticeGroup = "requests" | "sessions" | "work" | "materials" | "programmes" | "messages";
export type NoticePreferences = {
  groups: { group: NoticeGroup; label: string; email: boolean }[];
  always_emailed: string;
};

/* M7.8b: messages and announcements (M7_8_PLAN §4.4, D-189) ------------------------------------- */

export type MentorshipMessage = {
  id: string;
  from_you: boolean;
  sender: string;
  /** Null once withdrawn: the text is kept for safeguarding but shown to nobody. */
  body: string | null;
  withdrawn: boolean;
  sent_at: string;
  /** Until when you may still withdraw your own message; null otherwise. */
  withdraw_until: string | null;
};

export type MessageThread = {
  mentorship_id: string;
  can_write: boolean;
  max_length: number;
  withdraw_minutes: number;
  messages: MentorshipMessage[];
};

export type AnnouncementAudience = "participants" | "mentors" | "both";

export type ProgrammeAnnouncement = {
  id: string;
  body: string;
  posted_at: string;
  /** Only for the programme's own staff. */
  audience?: AnnouncementAudience;
  author?: string;
};

export const AUDIENCE_LABEL: Record<AnnouncementAudience, string> = {
  participants: "Participants",
  mentors: "Mentors",
  both: "Participants and mentors",
};

/* M7.9a (M7_9_PLAN T2 to T8): reports, moderation notices and the staff safeguarding and moderation screens. */

export type ReportTarget = "mentor_profile" | "mentorship" | "message" | "material" | "session" | "programme" | "announcement";

export type ReportReason = "unsafe" | "harassment" | "inappropriate" | "in_person" | "spam" | "copyright" | "other";

export const REPORT_REASON_LABEL: Record<ReportReason, string> = {
  unsafe: "Unsafe or harmful",
  harassment: "Harassment or bullying",
  inappropriate: "Inappropriate content",
  in_person: "Asked to meet in person or move off YTP",
  spam: "Spam or a scam",
  copyright: "Copyright: this is someone else's work",
  other: "Something else",
};

export const STAFF_REASON_LABEL: Record<ReportReason | "repeated_concerns", string> = {
  ...REPORT_REASON_LABEL,
  repeated_concerns: "Repeated concerns from feedback (automatic)",
};

export const REPORT_TARGET_LABEL: Record<ReportTarget, string> = {
  mentor_profile: "Mentor profile",
  mentorship: "Mentorship",
  message: "Message",
  material: "Material",
  session: "Session",
  programme: "Programme",
  announcement: "Programme announcement",
};

export type ModerationActionName =
  | "warn_person"
  | "hide_profile"
  | "restore_profile"
  | "suspend_mentorship"
  | "reinstate_mentorship"
  | "end_mentorship"
  | "hide_material"
  | "restore_material"
  | "hide_programme"
  | "restore_programme";

export const MODERATION_ACTION_LABEL: Record<ModerationActionName, string> = {
  warn_person: "Warning",
  hide_profile: "Mentor profile hidden",
  restore_profile: "Mentor profile restored",
  suspend_mentorship: "Mentorship suspended",
  reinstate_mentorship: "Mentorship reinstated",
  end_mentorship: "Mentorship ended",
  hide_material: "Material hidden",
  restore_material: "Material restored",
  hide_programme: "Programme hidden",
  restore_programme: "Programme restored",
};

export type ModerationNotice = {
  id: string;
  action: ModerationActionName;
  what: string;
  reason: string;
  created_at: string;
  reversed: boolean;
  appeal: { status: "pending" | "upheld" | "overturned"; message: string; decision_reason: string | null; decided_at: string | null } | null;
  can_appeal: boolean;
};

export type SafeguardingSection = "messages" | "agreement" | "milestones" | "sessions" | "shared_notes" | "action_items" | "reflections";

export const SECTION_LABEL: Record<SafeguardingSection, string> = {
  messages: "Messages",
  agreement: "Agreement and goals",
  milestones: "Milestones",
  sessions: "Sessions and agendas",
  shared_notes: "Shared notes",
  action_items: "Action items",
  reflections: "Shared reflections",
};

export type StaffReportRow = {
  id: string;
  status: "open" | "actioned" | "dismissed";
  automatic: boolean;
  target_type: ReportTarget;
  target_id: string;
  reason: ReportReason | "repeated_concerns";
  reporter: string;
  subject: string | null;
  subject_id: string | null;
  mentorship_id: string | null;
  programme_id: string | null;
  organisation_id: string | null;
  created_at: string;
  handled_at: string | null;
};

export type StaffReportDetail = StaffReportRow & {
  details: string | null;
  target: Record<string, string | boolean | null> & { label: string };
  mentorship: { id: string; status: string; mentor: string; mentee: string; organisation: string | null; programme: string | null; started_at: string; ended_at: string | null } | null;
  sections: SafeguardingSection[];
  actions: { id: string; action: ModerationActionName; reason: string; moderator: string; created_at: string }[];
  other_reports: number;
  views?: { section: SafeguardingSection; viewer: string; viewed_at: string }[];
};

export type StaffModeration = {
  appeals: {
    id: string;
    message: string;
    submitted_by: string;
    created_at: string;
    action: { id: string; action: ModerationActionName; what: string; reason: string; moderator: string; created_at: string };
    can_decide: boolean;
  }[];
  actions: { id: string; action: ModerationActionName; what: string; reason: string; target_type: string; target_id: string; moderator: string; created_at: string }[];
};

/* M7.9b (M7_9_PLAN T10 to T16, D-202): feedback, check-ins, monitoring and settings. */

export type FeedbackScore = "useful" | "respectful" | "relevant" | "reliable";

export const FEEDBACK_SCORE_LABEL: Record<FeedbackScore, string> = {
  useful: "Useful",
  respectful: "Respectful",
  relevant: "Relevant to my goals",
  reliable: "Reliable (on time, kept promises)",
};

export type PendingFeedback = { sessions: { id: string; title: string; starts_at: string }[]; end: boolean };

export type FeedbackSummary = {
  shown: boolean;
  needs: { answers: number; people: number };
  answers: number | null;
  averages: Record<FeedbackScore, number> | null;
};

export type CheckinAnswer = "well" | "okay" | "not_well";

export const CHECKIN_LABEL: Record<CheckinAnswer, string> = { well: "Going well", okay: "Okay", not_well: "Not going well" };

export type OpenCheckin = { id: string; mentorship_id: string; mentor: string; due_at: string };

export type CheckinAlert = { id: string; mentorship_id: string; mentee: string; mentor: string; comment: string | null; answered_at: string | null };

export type MonitoringOverview = {
  counts: Record<
    | "active"
    | "paused"
    | "suspended"
    | "ended"
    | "flagged"
    | "nudged"
    | "milestones_overdue"
    | "requests_waiting"
    | "early_endings"
    | "checkin_alerts"
    | "open_reports"
    | "failed_emails"
    | "low_respectful",
    number
  >;
  flagged: { id: string; mentor: string; mentee: string; started_at: string | null; last_activity_at: string | null; flagged_at: string | null }[];
  checkin_alerts: CheckinAlert[];
};

export const MONITORING_COUNT_LABEL: Record<keyof MonitoringOverview["counts"], string> = {
  active: "Active mentorships",
  paused: "Paused",
  suspended: "Suspended",
  ended: "Ended",
  flagged: "Flagged as quiet",
  nudged: "Nudged",
  milestones_overdue: "Overdue milestones",
  requests_waiting: "Requests waiting over 3 days",
  early_endings: "Early endings (last 30 days)",
  checkin_alerts: "Check-in alerts",
  open_reports: "Open reports",
  failed_emails: "Failed emails (last 30 days)",
  low_respectful: "Low \"respectful\" feedback (last 90 days)",
};

export type MonitoringSettings = { nudge_days: number; flag_days: number; checkin_days: number };

/* M7.10 (D-205): the mentor's and the mentee's dashboard. */

export type DashboardRelationship = {
  id: string;
  other: string;
  status: "active" | "paused";
  programme: string | null;
  sessions_held: number;
  sessions_missed: number;
  milestones: { achieved: number; total: number; waiting: number; overdue: number };
  goals: { id: string; title: string; achieved: number; total: number }[];
  actions: { open: number; overdue: number };
  last_activity_at: string | null;
};

export type DashboardMilestone = { id: string; mentorship_id: string; other: string; title: string; status: MilestoneStatus; due_on: string | null; marked_done_at: string | null };

export type DashboardAction = { id: string; mentorship_id: string; other: string; title: string; due_on: string | null; overdue: boolean };

export type DashboardSession = {
  id: string;
  title: string;
  kind: "one_to_one" | "group" | "programme";
  status: SessionStatus;
  starts_at: string;
  duration_minutes: number;
  mentorship_id: string | null;
  other: string | null;
  agenda_items: number;
  my_agenda_items: number;
};

export type DashboardMaterial = { id: string; mentorship_id: string; other: string; title: string; kind: "file" | "link"; shared_at: string };

export type MentorshipDashboardData = {
  as: "mentor" | "mentee";
  relationships: DashboardRelationship[];
  milestones_waiting: DashboardMilestone[];
  milestones_overdue: DashboardMilestone[];
  actions: { total: number; items: DashboardAction[] };
  upcoming: DashboardSession[];
  requests_waiting?: number;
  materials?: DashboardMaterial[];
};

/** "3 of 5 milestones achieved", for a progress bar's text and accessible name. */
export function milestoneProgressLabel(achieved: number, total: number): string {
  if (total === 0) return "No milestones yet";
  return `${achieved} of ${total} milestones achieved`;
}

/** "2 held, 1 missed". */
export function sessionsHeldLabel(held: number, missed: number): string {
  const h = `${held} ${held === 1 ? "session" : "sessions"} held`;
  return missed > 0 ? `${h}, ${missed} missed` : h;
}

/** A date with no time (YYYY-MM-DD), shown as written, never shifted by a time zone. */
export function plainDate(day: string): string {
  const [y, m, d] = day.split("-").map(Number);
  return new Intl.DateTimeFormat("en-GB", { dateStyle: "medium", timeZone: "UTC" }).format(new Date(Date.UTC(y, m - 1, d)));
}
