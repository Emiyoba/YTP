import type { PostingStatus, PostingType } from "@/lib/auth/types";

/** Labels for postings (M3.3); keys match the API and the database constraints. */
export const POSTING_TYPES: { value: PostingType; label: string }[] = [
  { value: "job", label: "Job" },
  { value: "internship", label: "Internship" },
];

export const POSTING_STATUS: Record<PostingStatus, string> = {
  draft: "Draft",
  published: "Published",
  closed: "Closed",
  archived: "Archived",
};

export const EXPERIENCE_LEVELS = [
  { value: "entry", label: "Entry level" },
  { value: "junior", label: "Junior" },
  { value: "mid", label: "Mid-level" },
  { value: "senior", label: "Senior" },
];

export const WORK_ARRANGEMENTS = [
  { value: "on_site", label: "On-site" },
  { value: "hybrid", label: "Hybrid" },
  { value: "remote", label: "Remote" },
];

export const EMPLOYMENT_TYPES = [
  { value: "full_time", label: "Full-time" },
  { value: "part_time", label: "Part-time" },
  { value: "contract", label: "Contract" },
  { value: "temporary", label: "Temporary" },
];

export const PAY_PERIODS = [
  { value: "hour", label: "per hour" },
  { value: "month", label: "per month" },
  { value: "year", label: "per year" },
];

export const EDUCATION_LEVELS = [
  { value: "secondary", label: "Secondary school" },
  { value: "certificate", label: "Certificate" },
  { value: "diploma", label: "Diploma" },
  { value: "advanced_diploma", label: "Advanced diploma" },
  { value: "bachelors", label: "Bachelor's degree" },
  { value: "honours", label: "Honours degree" },
  { value: "postgraduate_diploma", label: "Postgraduate diploma" },
  { value: "masters", label: "Master's degree" },
  { value: "doctorate", label: "Doctorate" },
  { value: "other", label: "Other" },
];

/** Names of the core terms recorded when changed after publication. */
export const TERM_LABELS: Record<string, string> = {
  pay_min: "pay",
  pay_max: "pay",
  pay_period: "pay period",
  is_paid: "paid or unpaid",
  province_id: "province",
  town: "town",
  work_arrangement: "work arrangement",
  employment_type: "employment type",
  closes_at: "closing date",
};
