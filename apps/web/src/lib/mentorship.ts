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
