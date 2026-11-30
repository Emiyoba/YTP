/** Labels for skills and languages (Stage 4.1), shared by server and client components. */
import type { TalentLanguageEntry } from "@/lib/auth/types";

export const proficiencyLevels = [
  { value: "beginner", label: "Beginner", definition: "I am learning this. I have used it in training or with guidance." },
  { value: "intermediate", label: "Intermediate", definition: "I can use this on my own for everyday tasks." },
  { value: "advanced", label: "Advanced", definition: "I can handle complex tasks without help and can guide others." },
  { value: "expert", label: "Expert", definition: "I have deep, proven experience and can teach or lead others in it." },
] as const;

export const experienceBands = [
  { value: "lt_1", label: "Less than 1 year" },
  { value: "1_2", label: "1–2 years" },
  { value: "3_5", label: "3–5 years" },
  { value: "gt_5", label: "More than 5 years" },
] as const;

export const languageLevels = [
  { value: "basic", label: "Basic", definition: "Simple everyday phrases" },
  { value: "intermediate", label: "Intermediate", definition: "Everyday conversations and routine work topics" },
  { value: "fluent", label: "Fluent", definition: "Easily, including complex or formal topics" },
] as const;

export const writtenLevels = [
  { value: "none", label: "None", definition: "I do not read or write this language" },
  { value: "basic", label: "Basic", definition: "Short, simple texts" },
  { value: "intermediate", label: "Intermediate", definition: "Everyday messages and documents" },
  { value: "fluent", label: "Fluent", definition: "Complex and formal documents" },
] as const;

export const proficiencyLabel = (v: string) => proficiencyLevels.find((p) => p.value === v)?.label ?? v;
export const experienceLabel = (v: string | null) => experienceBands.find((b) => b.value === v)?.label ?? null;

/** "Fluent signing · Written: none" */
export function describeLanguage(entry: Pick<TalentLanguageEntry, "mode" | "level" | "written">): string {
  const verb = entry.mode === "signed" ? "signing" : "speaking";
  const level = languageLevels.find((l) => l.value === entry.level)?.label ?? entry.level;
  const written = writtenLevels.find((l) => l.value === entry.written)?.label ?? entry.written;
  return `${level} ${verb} · Written: ${written.toLowerCase()}`;
}

/** Catalogue status labels (Stage 4.2 admin screens). */
export const statusLabels: Record<string, string> = { active: "Active", inactive: "Inactive (hidden)", retired: "Retired" };

/**
 * Custom-entry moderation, owner screens (checkpoint 4.3 P6, D-082). The
 * notice texts follow M2_PLAN §1c rules 4 and 7, worded neutrally for the
 * screens (no organisation named). Never show a restriction reason here.
 */
export const REVIEW_DAILY_LIMIT = 10;

export const moderationText = {
  hidden: (kind: "skill" | "language") =>
    `This ${kind} is hidden from other users because it may not comply with YTP's content guidelines. You can edit it or request a review.`,
  reviewRequested: "Review requested.",
  exception:
    "This entry was reviewed and approved for visibility. This exception applies only to this entry and its current wording. Editing the entry ends the exception.",
  limit: `You can request up to ${REVIEW_DAILY_LIMIT} reviews in any 24 hours.`,
} as const;

/** Owner-facing appeal status labels (D-082 item 7): exactly the five statuses the database allows. */
export const appealStatusLabels: Readonly<Record<string, string>> = {
  pending: "Review requested",
  upheld: "Reviewed — remains hidden",
  exception_granted: "Approved for visibility",
  withdrawn: "Withdrawn",
  superseded: "Closed — wording changed",
};

/** Any other value is never mapped to one of the five labels, and the raw value is never shown. */
export function appealStatusLabel(status: string): string {
  return Object.prototype.hasOwnProperty.call(appealStatusLabels, status) ? appealStatusLabels[status] : "Status unavailable";
}

/** en-GB date and time in the browser's time zone (D-082 item 8), for example "29 Nov 2026, 14:05". */
export function formatDateTime(iso: string): string {
  const date = new Date(iso);
  if (Number.isNaN(date.getTime())) return "";
  return new Intl.DateTimeFormat("en-GB", { day: "numeric", month: "short", year: "numeric", hour: "2-digit", minute: "2-digit" }).format(date);
}

/**
 * en-GB date, for example "29 Nov 2026". Timestamps are shown in the browser's
 * time zone; a date-only value ("2026-11-29") is a calendar date and is shown
 * as is, never shifted by the time zone.
 */
export function formatDate(iso: string): string {
  const dateOnly = /^\d{4}-\d{2}-\d{2}$/.test(iso);
  const date = new Date(dateOnly ? `${iso}T00:00:00Z` : iso);
  if (Number.isNaN(date.getTime())) return "";
  return new Intl.DateTimeFormat("en-GB", { day: "numeric", month: "short", year: "numeric", ...(dateOnly ? { timeZone: "UTC" } : {}) }).format(date);
}

// Stage 5 (D-084): shared by client managers and the server-rendered Summary.
/** The nine experience types (D-084), including informal work. */
export const experienceTypes = [
  { value: "employment", label: "Employment" },
  { value: "internship", label: "Internship" },
  { value: "attachment", label: "Attachment" },
  { value: "volunteering", label: "Volunteering" },
  { value: "freelancing", label: "Freelancing" },
  { value: "entrepreneurship", label: "Own business" },
  { value: "leadership", label: "Leadership role" },
  { value: "community", label: "Community work" },
  { value: "informal", label: "Informal work" },
] as const;

/** The five project types (D-084). */
export const projectTypes = [
  { value: "academic", label: "Academic project" },
  { value: "practical", label: "Practical project" },
  { value: "research", label: "Research" },
  { value: "achievement", label: "Achievement or award" },
  { value: "other", label: "Other" },
] as const;

/** The five link kinds (D-084). */
export const linkKinds = [
  { value: "portfolio", label: "Portfolio" },
  { value: "linkedin", label: "LinkedIn" },
  { value: "github", label: "GitHub" },
  { value: "website", label: "Website" },
  { value: "other", label: "Other" },
] as const;

/** The host name of a URL for display, or the URL itself if it cannot be parsed. */
export function displayHost(url: string): string {
  try {
    return new URL(url).host;
  } catch {
    return url;
  }
}
