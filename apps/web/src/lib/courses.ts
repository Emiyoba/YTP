/** M8.3 course authoring (M8_3_PLAN, D-228) and M8.4 review (M8_4_PLAN, D-233). Types, labels and small helpers; safe in client code. */

import type { ProviderStatus } from "@/lib/learning";

export type CourseAccessLevel = "write" | "read";
export type ItemKind = "text" | "file" | "video" | "link" | "quiz";
export type QuestionKind = "one" | "several" | "true_false";
export type ScanStatus = "pending" | "clean" | "infected" | "failed" | "removed";

export type CourseProvider = { id: string; kind: "trainer" | "organisation"; public_name: string; organisation_id: string | null; status: ProviderStatus };

export type CourseSummary = {
  id: string;
  slug: string;
  status: string;
  access: CourseAccessLevel;
  title: string | null;
  version_status: string | null;
  provider: CourseProvider;
  modules: number;
  published_version_no: number | null;
  /** M8.6: people taking or having finished the course. */
  learners: number;
  updated_at: string;
};

export type AuthoringProvider = CourseProvider & { can_create: boolean };

export type CourseFile = { document_id: string; name: string | null; extension: string; size_bytes: number; scan_status: ScanStatus };

export type CourseItem = {
  id: string;
  position: number;
  kind: ItemKind;
  title: string;
  required: boolean;
  body: string | null;
  file: (CourseFile & { mode: "view" | "download" }) | null;
  url: string | null;
  source_url: string | null;
  video_host: { id: string; name: string } | null;
  summary: string | null;
  /** M8.7: a quiz's settings and questions. `is_correct` and `explanation` come only to the provider's authors and reviewers. */
  quiz: CourseQuiz | null;
  /** M8.10 (N8): YTP hid this item in this version; or it was copied from an item YTP hid in that earlier version. */
  hidden_by_ytp?: boolean;
  hidden_earlier_in?: number | null;
};

export type QuizOption = { id: string; text: string; is_correct?: boolean };
export type QuizQuestion = { id: string; position: number; kind: QuestionKind; text: string; explanation?: string | null; options: QuizOption[] };
export type CourseQuiz = { pass_mark: number; max_attempts: number | null; is_final: boolean; questions: QuizQuestion[] };

export type CourseLesson = { id: string; position: number; title: string; summary: string | null; items: CourseItem[] };
export type CourseModule = { id: string; position: number; title: string; summary: string | null; lessons: CourseLesson[] };

export type CourseVersion = {
  id: string;
  version_no: number;
  status: string;
  revision: number;
  submitted_at: string | null;
  decided_at: string | null;
  published_at: string | null;
  title: string;
  summary: string | null;
  objectives: string[];
  category_id: string | null;
  category: string | null;
  level: "beginner" | "intermediate" | "advanced" | null;
  language: string;
  language_other: string | null;
  estimated_hours: number | null;
  prerequisites: string | null;
  issues: "certificate" | "record" | "none";
  access: "open" | "invitation" | "cohort";
  image: CourseFile | null;
  rights: { confirmed: boolean; confirmed_at: string | null; third_party_material: string | null };
};

export type CourseInstructorRow = { member_id: string; name: string; assigned: boolean; show_name: boolean; is_me: boolean };

export type Readiness = { key: string; message: string };

export type CourseCan = { submit: boolean; withdraw: boolean; start_version: boolean; unpublish: boolean; republish: boolean; delete: boolean };

export type Course = CourseSummary & {
  read_only_reason: string | null;
  editable: boolean;
  readiness: Readiness[];
  can: CourseCan;
  published: { version_no: number; status: string; published_at: string | null } | null;
  version: CourseVersion;
  modules: CourseModule[];
  instructors: CourseInstructorRow[];
  is_organisation: boolean;
};

export type AuthoringOptions = {
  categories: { id: string; name: string }[];
  video_hosts: { id: string; name: string }[];
  languages: { code: string; name: string }[];
  levels: string[];
  issues: string[];
  access: string[];
  limits: { modules: number; lessons: number; items: number; files: number; questions: number; options: number };
};

export type VideoHost = { id: string; name: string; domains: string[]; active: boolean; seeded: boolean };

export const ITEM_KIND_LABEL: Record<ItemKind, string> = { text: "Text", file: "File", video: "Video link", link: "Website link", quiz: "Quiz" };

export const QUESTION_KIND_LABEL: Record<QuestionKind, string> = { one: "One answer", several: "Several answers", true_false: "True or false" };

/** K4, K5: a quiz's rules in words. */
export function quizRules(q: { pass_mark: number; max_attempts: number | null; is_final?: boolean }): string {
  const attempts = q.max_attempts === null ? "any number of attempts" : q.max_attempts === 1 ? "1 attempt" : `${q.max_attempts} attempts`;
  return `Pass mark ${q.pass_mark}% · ${attempts}${q.is_final ? " · Final quiz" : ""}`;
}

export const LEVEL_LABEL: Record<string, string> = { beginner: "Beginner", intermediate: "Intermediate", advanced: "Advanced" };

export const ISSUES_LABEL: Record<string, string> = {
  certificate: "Certificate of completion (needs a final quiz)",
  record: "Record of completion",
  none: "Nothing",
};

export const SCAN_LABEL: Record<ScanStatus, string> = {
  pending: "Being checked for security",
  clean: "Ready",
  infected: "Blocked: the security check found a problem",
  failed: "Could not be checked",
  removed: "No longer available",
};

/** Where a course's pages live: the trainer's workspace or the organisation's Learning section. */
export function courseBase(provider: Pick<CourseProvider, "organisation_id">): string {
  return provider.organisation_id ? `/app/employer/organisations/${provider.organisation_id}/learning/courses` : "/app/partner/courses";
}

export const API_COURSES = "/learning/authoring/courses";

/** The whole tree's order, as `PUT …/order` expects. */
export function orderOf(modules: CourseModule[]) {
  return { modules: modules.map((m) => ({ id: m.id, lessons: m.lessons.map((l) => ({ id: l.id, items: l.items.map((i) => i.id) })) })) };
}

/** Moves the entry at `index` one place up (-1) or down (+1); returns a new array. */
export function moved<T>(list: T[], index: number, by: -1 | 1): T[] {
  const to = index + by;
  if (to < 0 || to >= list.length) return list;
  const next = [...list];
  [next[index], next[to]] = [next[to], next[index]];
  return next;
}

/* M8.4 review ---------------------------------------------------------------------------------------- */

export type VersionStatus = "draft" | "submitted" | "in_review" | "changes_requested" | "rejected" | "approved" | "published" | "superseded" | "unpublished";

/** What authors read for each version status. */
export const STATUS_LABEL: Record<string, string> = {
  draft: "Draft",
  submitted: "Waiting for YTP review",
  in_review: "Being reviewed by YTP",
  changes_requested: "Changes asked for",
  rejected: "Not approved",
  approved: "Approved",
  published: "Published",
  superseded: "Replaced by a newer version",
  unpublished: "Not published",
};

export type HistoryEntry = { id: string; version_no: number; event: string; from: string | null; to: string | null; at: string; reason: string | null; by: string; message: string | null };

export const EVENT_LABEL: Record<string, string> = {
  created: "Course started",
  version_started: "New version started",
  submitted: "Sent for review",
  withdrawn: "Taken back from review",
  claimed: "Taken by a reviewer",
  released: "Given back to the queue",
  taken_over: "Taken over by another reviewer",
  changes_requested: "Changes asked for",
  rejected: "Not approved",
  approved: "Approved",
  published: "Published",
  superseded: "Replaced by a newer version",
  unpublished: "Unpublished",
  republished: "Published again",
  returned: "Returned to draft",
};

export const REASON_LABEL: Record<string, string> = { provider_withdrawn: "because the provider record was withdrawn" };

export type ReviewQueueRow = {
  id: string;
  course_id: string;
  title: string;
  version_no: number;
  status: VersionStatus;
  is_new: boolean;
  submitted_at: string | null;
  decided_at: string | null;
  provider: CourseProvider;
  paused: boolean;
  reviewer: string | null;
  mine: boolean;
  conflict: string | null;
};

export type ChecklistPoint = { key: string; label: string };

export type VersionChanges = { base_version_no: number; fields: string[]; parts: { part: "module" | "lesson" | "item"; title: string; change: "added" | "removed" | "changed" | "moved" }[] };

export type ReviewDetail = {
  id: string;
  course_id: string;
  slug: string;
  provider: CourseProvider & { about: string | null };
  version: CourseVersion;
  modules: CourseModule[];
  rights_confirmed_by: string | null;
  reviewer: string | null;
  mine: boolean;
  conflict: string | null;
  paused: boolean;
  changes: VersionChanges | null;
  history: HistoryEntry[];
  checklist: ChecklistPoint[];
};

export const API_REVIEWS = "/admin/learning/reviews";

/** "12 December 2026". */
export function longDate(iso: string | null): string {
  return iso ? new Date(iso).toLocaleDateString("en-GB", { day: "numeric", month: "long", year: "numeric" }) : "";
}

/** Whole days since `iso`, at least 0. */
export function daysSince(iso: string | null, now = Date.now()): number {
  return iso ? Math.max(0, Math.floor((now - new Date(iso).getTime()) / 86_400_000)) : 0;
}
