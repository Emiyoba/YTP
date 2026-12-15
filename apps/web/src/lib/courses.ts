/** M8.3 course authoring (M8_3_PLAN, D-228). Types, labels and small helpers; safe in client code. */

import type { ProviderStatus } from "@/lib/learning";

export type CourseAccessLevel = "write" | "read";
export type ItemKind = "text" | "file" | "video" | "link";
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
};

export type CourseLesson = { id: string; position: number; title: string; summary: string | null; items: CourseItem[] };
export type CourseModule = { id: string; position: number; title: string; summary: string | null; lessons: CourseLesson[] };

export type CourseVersion = {
  id: string;
  version_no: number;
  status: string;
  revision: number;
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

export type Course = CourseSummary & {
  read_only_reason: string | null;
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
  limits: { modules: number; lessons: number; items: number; files: number };
};

export type VideoHost = { id: string; name: string; domains: string[]; active: boolean; seeded: boolean };

export const ITEM_KIND_LABEL: Record<ItemKind, string> = { text: "Text", file: "File", video: "Video link", link: "Website link" };

export const LEVEL_LABEL: Record<string, string> = { beginner: "Beginner", intermediate: "Intermediate", advanced: "Advanced" };

export const ISSUES_LABEL: Record<string, string> = {
  certificate: "Certificate of completion (needs a final quiz; comes with quizzes)",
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
