/** M8.6 enrolment, learning and progress (M8_6_PLAN, D-243). Types, labels and small helpers; safe in client code. */

import type { ItemKind } from "@/lib/courses";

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
};

export type LearnerModule = { id: string; title: string; summary: string | null; lessons: { id: string; title: string; summary: string | null; items: LearnerItem[] }[] };

export type Enrolment = EnrolmentSummary & {
  done_item_ids: string[];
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

export type CourseLearner = { id: string; first_name: string | null; version_no: number; status: EnrolmentStatus; percent: number; last_activity_at: string | null; completed_at: string | null };

export const API_ENROLMENTS = "/learning/enrolments";
export const enrolPath = (slug: string) => `/learning/courses/${encodeURIComponent(slug)}/enrol`;
export const courseEnrolmentPath = (slug: string) => `/learning/courses/${encodeURIComponent(slug)}/enrolment`;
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
