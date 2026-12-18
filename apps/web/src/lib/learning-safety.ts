/**
 * M8.10 (M8_10_PLAN, D-262): learning notices, reports, moderation and the staff dashboard. Shapes follow the API
 * (`/learning/notice-preferences`, `/learning/reports`, `/learning/moderation`, `/admin/learning/moderation/*`,
 * `/admin/learning/dashboard`).
 */

export type LearningNoticeGroup = "courses" | "progress" | "cohorts" | "providing";

export type LearningNoticePreferences = {
  groups: { group: LearningNoticeGroup; label: string; email: boolean }[];
  always_emailed: string;
};

export type LearningReportTarget = "course" | "item" | "provider";

export type LearningReportReason = "harmful" | "inappropriate" | "misleading" | "spam" | "copyright" | "other";

/** N7, in the API's order. Copyright and "something else" need details. */
export const LEARNING_REPORT_REASON_LABEL: Record<LearningReportReason, string> = {
  harmful: "Harmful or unsafe",
  inappropriate: "Inappropriate",
  misleading: "False or misleading",
  spam: "Spam or a scam",
  copyright: "Someone else's work used without permission",
  other: "Something else",
};

export const DETAILS_NEEDED: LearningReportReason[] = ["copyright", "other"];

/** N14: the one plain sentence for copyright reports; no legal text. */
export const COPYRIGHT_HINT = "Tell us which work is yours or who owns it, and where it appears in the course.";

export type LearningModerationActionName =
  | "warn_provider"
  | "suspend_provider"
  | "reinstate_provider"
  | "hide_item"
  | "restore_item"
  | "unpublish_course"
  | "republish_course"
  | "suspend_course"
  | "reinstate_course";

export const LEARNING_ACTION_LABEL: Record<LearningModerationActionName, string> = {
  warn_provider: "Warn the provider",
  suspend_provider: "Suspend the provider",
  reinstate_provider: "Reinstate the provider",
  hide_item: "Hide the item",
  restore_item: "Restore the item",
  unpublish_course: "Unpublish the course",
  republish_course: "Publish the course again",
  suspend_course: "Suspend the course",
  reinstate_course: "Reinstate the course",
};

/** What each action does, shown to the moderator before they confirm. */
export const LEARNING_ACTION_HELP: Record<LearningModerationActionName, string> = {
  warn_provider: "The provider is told, with your reason. Nothing is restricted.",
  suspend_provider: "All its courses pause for learners and can't be changed; its cohorts close.",
  reinstate_provider: "Its courses open again for learners.",
  hide_item: "Learners see that YTP hid it and can still mark it done.",
  restore_item: "Learners can open the item again.",
  unpublish_course: "Nobody new can enrol; enrolled learners carry on. The author must send a new version for review.",
  republish_course: "The version YTP unpublished is listed again.",
  suspend_course: "The course leaves the catalogue, its learners pause and are told, and it can't be changed.",
  reinstate_course: "The course is listed again and its learners can carry on.",
};

export type LearningModerationNotice = {
  id: string;
  action: LearningModerationActionName;
  what: string;
  reason: string;
  provider: string | null;
  created_at: string;
  reversed: boolean;
  appeal: { status: "pending" | "upheld" | "overturned"; message: string; decision_reason: string | null; decided_at: string | null } | null;
  can_appeal: boolean;
};

export type LearningReportRow = {
  id: string;
  target_type: LearningReportTarget;
  target_id: string;
  reason: LearningReportReason;
  reason_label: string;
  status: "open" | "actioned" | "dismissed";
  course: { id: string; title: string | null; slug: string | null; status: string | null } | null;
  provider_name: string | null;
  /** N12: about the moderator's own provider; they can't act on it. */
  own: boolean;
  created_at: string;
};

export type LearningActionRow = {
  id: string;
  action: LearningModerationActionName;
  label: string;
  what: string;
  reason: string;
  target_type: LearningReportTarget;
  target_id: string;
  moderator: string;
  created_at: string;
};

export type LearningReportDetail = LearningReportRow & {
  details: string | null;
  handled_by: string | null;
  handled_at: string | null;
  target:
    | {
        kind: "item";
        id: string;
        item_kind: "text" | "file" | "video" | "link" | "quiz";
        title: string;
        body: string | null;
        url: string | null;
        summary: string | null;
        document_id: string | null;
        file_mode: "view" | "download" | null;
        version_no: number | null;
        version_status: string | null;
        hidden: boolean;
      }
    | { kind: "course"; id: string; slug: string; status: string; title: string | null; published_version: number | null; unpublished_by_ytp: boolean }
    | null;
  provider: { id: string; public_name: string; status: string; kind: "trainer" | "organisation" } | null;
  other_open_reports: number;
  history: LearningActionRow[];
  actions: LearningModerationActionName[];
};

export type LearningStaffLists = {
  appeals: { id: string; message: string; submitted_by: string; created_at: string; action: LearningActionRow; can_decide: boolean }[];
  actions: LearningActionRow[];
};

/** A count, or "fewer than 5", or "hidden" when a total would give a small number away (Z3). */
export type SmallCount = number | string;

export type LearningDashboardData = {
  courses: { versions: Record<string, number>; listed: number; suspended: number };
  reviews: { waiting: number; oldest_wait_days: number | null; can_open: boolean };
  providers: Record<"requested" | "approved" | "refused" | "suspended" | "withdrawn", number> & { can_open: boolean };
  cohorts: Record<"draft" | "open" | "closed" | "archived", number>;
  safety: { open_reports: number; pending_appeals: number; can_open: boolean };
  certificate_appeals: { pending: number; can_open: boolean };
  learners: {
    enrolments: { active: SmallCount; completed: SmallCount; withdrawn: SmallCount; ended: SmallCount; total: SmallCount };
    last_30_days: { enrolled: SmallCount; completed: SmallCount; certificates_issued: SmallCount };
    certificates: { valid: SmallCount; revoked: SmallCount };
    suppression: string;
  };
};

/** "hidden" reads as words a person understands. */
export function countLabel(n: SmallCount): string {
  return n === "hidden" ? "Not shown" : String(n);
}

export const API_LEARNING_MODERATION = "/admin/learning/moderation";
