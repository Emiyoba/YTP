/** M8.6 enrolment, learning and progress (M8_6_PLAN, D-243). Types, labels and small helpers; safe in client code. */

import type { Certificate, CertificateKind } from "@/lib/certificates";
import type { ItemKind, QuestionKind } from "@/lib/courses";

export type EnrolmentStatus = "active" | "completed" | "withdrawn" | "expired";
export type EnrolmentAccess = "full" | "paused" | "ended" | "left";

export type EnrolmentSummary = {
  id: string;
  status: EnrolmentStatus;
  access: EnrolmentAccess;
  course: { slug: string; title: string; provider: string };
  version_no: number;
  newer_version_no: number | null;
  progress: { done: number; required: number; percent: number };
  continue_item_id: string | null;
  enrolled_at: string;
  completed_at: string | null;
  withdrawn_at: string | null;
  access_ends_at: string | null;
  last_activity_at: string | null;
  /** M8.8 (L1, L12): the current certificate or record, and what can still be asked for. */
  certificate: Certificate | null;
  can_get: CertificateKind | null;
};

export type LearnerItem = {
  id: string;
  kind: ItemKind;
  title: string;
  required: boolean;
  /** Present only while the learner has access (A9, A10). */
  body?: string | null;
  file?: { name: string | null; extension: string | null; size_bytes: number | null; mode: "view" | "download"; available: boolean } | null;
  url?: string | null;
  video_host?: string | null;
  summary?: string | null;
  /** M8.7: the learner's standing on a quiz item; null for other items. */
  quiz?: QuizState | null;
  /** M8.10 (N8): YTP hid this item; its content is withheld but it can still be marked done. */
  hidden_by_ytp?: boolean;
};

/** M8.7 (K5, K7): where a learner stands on one quiz. */
export type QuizState = {
  pass_mark: number;
  max_attempts: number | null;
  is_final: boolean;
  questions: number;
  attempts_used: number;
  best_score: number | null;
  passed: boolean;
  out_of_attempts: boolean;
  open_attempt_id: string | null;
  last_attempt_id: string | null;
};

/** M8.7: one attempt as the learner sees it. `right` and `explanation` come only once the quiz is passed or every attempt is used (K9). */
export type AttemptQuestion = { id: string; number: number; kind: QuestionKind; text: string; options: { id: string; text: string }[]; chosen: string[]; right?: boolean; explanation?: string | null };
export type QuizAttempt = {
  id: string;
  attempt_no: number;
  status: "started" | "submitted";
  started_at: string;
  submitted_at: string | null;
  score: number | null;
  passed: boolean | null;
  quiz: QuizState & { item_id: string; title: string };
  reveal: boolean;
  questions: AttemptQuestion[];
};

export type LearnerModule = { id: string; title: string; summary: string | null; lessons: { id: string; title: string; summary: string | null; items: LearnerItem[] }[] };

export type Enrolment = EnrolmentSummary & {
  done_item_ids: string[];
  /** M8.10 (N6): the course and provider a learner can report from the learning view. */
  report_targets?: { course_id: string; provider_id: string };
  /** M8.8 (L3): the name offered for printing. */
  default_name: string;
  version: {
    title: string;
    summary: string | null;
    objectives: string[];
    category: string | null;
    level: string | null;
    language: string;
    language_other: string | null;
    estimated_hours: number | null;
    prerequisites: string | null;
  };
  modules: LearnerModule[];
};

export type LearnerQuizResult = { item_id: string; title: string; passed: boolean; best_score: number | null; attempts_used: number };

export type CourseLearner = {
  id: string;
  first_name: string | null;
  version_no: number;
  status: EnrolmentStatus;
  percent: number;
  last_activity_at: string | null;
  completed_at: string | null;
  /** M8.7 (K13): results only, never answers. */
  quizzes?: LearnerQuizResult[];
  /** M8.8 (L13): whether a certificate or record was issued; never its reference. */
  certificate?: CertificateKind | null;
  /** M8.9 (S13): the name of the provider's cohort the learner came through, if any. */
  cohort?: string | null;
};

export const API_ENROLMENTS = "/learning/enrolments";
export const enrolPath = (slug: string) => `/learning/courses/${encodeURIComponent(slug)}/enrol`;
export const courseEnrolmentPath = (slug: string) => `/learning/courses/${encodeURIComponent(slug)}/enrolment`;
export const attemptHref = (enrolment: string, attempt: string) => `/app/learning/my/${enrolment}/quiz/${attempt}`;
export const learningViewHref = (id: string, item?: string | null) => `/app/learning/my/${id}${item ? `#item-${item}` : ""}`;

export const ENROLMENT_STATUS_LABEL: Record<EnrolmentStatus, string> = {
  active: "In progress",
  completed: "Completed",
  withdrawn: "Left",
  expired: "Access ended",
};

/** A1: what a learner agrees to by enrolling. */
export const ENROL_NOTE = "Enrolling is free. The provider will see your first name and your progress in this course, nothing else.";

/** The one line under a course that explains its state; null when nothing needs saying. */
export function accessNotice(e: Pick<EnrolmentSummary, "status" | "access" | "access_ends_at" | "newer_version_no">): string | null {
  if (e.access === "left") return "You left this course. Enrol again to carry on where you stopped.";
  if (e.access === "ended") return "Your access to this course has ended. Your record and progress are kept.";
  if (e.access === "paused") return "This course is paused while YTP checks it. Your progress is kept.";
  if (e.access_ends_at) return `The provider has left YTP. You can use this course until ${new Date(e.access_ends_at).toLocaleDateString("en-GB", { day: "numeric", month: "long", year: "numeric" })}.`;
  if (e.newer_version_no) return `A newer version (version ${e.newer_version_no}) of this course is out. You carry on with the version you started.`;
  return null;
}

/** Items in course order, as one list. */
export function allItems(modules: LearnerModule[]): LearnerItem[] {
  return modules.flatMap((m) => m.lessons.flatMap((l) => l.items));
}

/** M8.7 (K5, K7): the quiz's line in the learning view. */
export function quizStanding(q: QuizState): string {
  if (q.passed) return `Passed. Best score ${q.best_score}%.`;
  if (q.out_of_attempts) return `You've used all your attempts at this quiz. Best score ${q.best_score ?? 0}%.`;
  if (q.open_attempt_id) return "You have an attempt in progress.";
  if (q.attempts_used === 0) return "Not started yet.";
  const left = q.max_attempts === null ? "" : ` ${q.max_attempts - q.attempts_used} of ${q.max_attempts} attempts left.`;
  return `Not passed yet. Best score ${q.best_score ?? 0}%.${left}`;
}
