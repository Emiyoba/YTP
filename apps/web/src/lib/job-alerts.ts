/** M3.9 helpers (D-128): saved searches, interviews and the Google job-listing data. */
import type { Interview, InterviewMode, InterviewStatus, Opportunity, SavedSearchFilters } from "@/lib/auth/types";
import { EXPERIENCE_LEVELS, WORK_ARRANGEMENTS } from "@/lib/postings";

const SAVED_KEYS = ["q", "type", "province", "arrangement", "experience", "industry", "paid"] as const;

/** The public page's search values as saved-search filters ("remote" is a province choice on the form). */
export function filtersFromValues(values: Record<string, string | undefined>): SavedSearchFilters {
  const filters: SavedSearchFilters = {};
  for (const key of SAVED_KEYS) {
    const value = values[key]?.trim();
    if (!value) continue;
    if (key === "province" && value === "remote") filters.remote = true;
    else filters[key] = value;
  }
  return filters;
}

/** The public page link for a saved search. */
export function searchHref(filters: SavedSearchFilters): string {
  const q = new URLSearchParams();
  for (const key of SAVED_KEYS) {
    const value = filters[key];
    if (value) q.set(key, value);
  }
  if (filters.remote) q.set("province", "remote");
  const s = q.toString();
  return s ? `/opportunities?${s}` : "/opportunities";
}

const label = (list: { value: string; label: string }[], value: string | undefined) => list.find((o) => o.value === value)?.label ?? value;

/** "“solar” · Jobs · Copperbelt · Paid", or "All opportunities". */
export function describeFilters(filters: SavedSearchFilters, names: { provinces?: { id: string; name: string }[]; industries?: { id: string; name: string }[] } = {}): string {
  const parts: string[] = [];
  if (filters.q) parts.push(`“${filters.q}”`);
  if (filters.type) parts.push(filters.type === "internship" ? "Internships" : "Jobs");
  if (filters.remote) parts.push("Remote");
  else if (filters.province) parts.push(names.provinces?.find((p) => p.id === filters.province)?.name ?? "One province");
  if (filters.arrangement) parts.push(label(WORK_ARRANGEMENTS, filters.arrangement) ?? "");
  if (filters.experience) parts.push(`${label(EXPERIENCE_LEVELS, filters.experience)} level`);
  if (filters.industry) parts.push(names.industries?.find((i) => i.id === filters.industry)?.name ?? "One industry");
  if (filters.paid) parts.push(filters.paid === "paid" ? "Paid" : "Unpaid internships");
  return parts.filter(Boolean).join(" · ") || "All opportunities";
}

/** A short default name for a new saved search. */
export function suggestName(filters: SavedSearchFilters): string {
  const text = describeFilters(filters).replace(/[“”]/g, "");
  return text.length > 80 ? `${text.slice(0, 77)}…` : text;
}

export const INTERVIEW_MODES: { value: InterviewMode; label: string }[] = [
  { value: "video", label: "Video call" },
  { value: "in_person", label: "In person" },
  { value: "phone", label: "Phone call" },
];

export const INTERVIEW_STATUS: Record<InterviewStatus, string> = {
  proposed: "Waiting for the applicant",
  accepted: "Accepted",
  change_requested: "Another time asked",
  cancelled: "Cancelled",
  replaced: "Replaced by a new time",
};

/** The applicant's wording for the same statuses. */
export const MY_INTERVIEW_STATUS: Record<InterviewStatus, string> = {
  proposed: "Please answer",
  accepted: "You accepted",
  change_requested: "You asked for another time",
  cancelled: "Cancelled",
  replaced: "Replaced by a new time",
};

const TZ = "Africa/Lusaka";

/** "Tuesday, 15 December 2026, 10:30 to 11:15 (Lusaka time)". */
export function interviewTime(i: Pick<Interview, "starts_at" | "duration_minutes">): string {
  const start = new Date(i.starts_at);
  const end = new Date(start.getTime() + i.duration_minutes * 60_000);
  const day = new Intl.DateTimeFormat("en-GB", { weekday: "long", day: "numeric", month: "long", year: "numeric", timeZone: TZ }).format(start);
  const time = (d: Date) => new Intl.DateTimeFormat("en-GB", { hour: "2-digit", minute: "2-digit", hourCycle: "h23", timeZone: TZ }).format(d);
  return `${day}, ${time(start)} to ${time(end)} (Lusaka time)`;
}

export const isOpenInterview = (i: Pick<Interview, "status">) => i.status === "proposed" || i.status === "accepted" || i.status === "change_requested";

const EMPLOYMENT: Record<string, string> = { full_time: "FULL_TIME", part_time: "PART_TIME", contract: "CONTRACTOR", temporary: "TEMPORARY" };
const PERIOD: Record<string, string> = { hour: "HOUR", month: "MONTH", year: "YEAR" };

/**
 * Google job-listing structured data (M3.9.4, D-128 J8) for an open opportunity; null when closed
 * (Google asks for expired postings to carry none).
 */
export function jobPostingJsonLd(o: Opportunity, siteUrl: string): Record<string, unknown> | null {
  if (o.status !== "open" || !o.published_at || !o.closes_at) return null;
  const description = [o.description, o.responsibilities && `Responsibilities:\n${o.responsibilities}`, o.requirements && `Requirements:\n${o.requirements}`]
    .filter(Boolean)
    .join("\n\n");
  const types = [o.type === "internship" ? "INTERN" : null, o.employment_type ? EMPLOYMENT[o.employment_type] : null].filter(Boolean);
  const data: Record<string, unknown> = {
    "@context": "https://schema.org/",
    "@type": "JobPosting",
    title: o.title,
    description: description || o.title,
    datePosted: o.published_at,
    validThrough: o.closes_at,
    employmentType: types.length === 1 ? types[0] : types,
    identifier: { "@type": "PropertyValue", name: o.organisation.name, value: o.id },
    url: `${siteUrl.replace(/\/$/, "")}/opportunities/${o.id}`,
    hiringOrganization: {
      "@type": "Organization",
      name: o.organisation.name,
      sameAs: `${siteUrl.replace(/\/$/, "")}/organisations/${o.organisation.id}`,
      ...(o.organisation.logo_url ? { logo: o.organisation.logo_url } : {}),
    },
  };
  if (o.work_arrangement === "remote") {
    data.jobLocationType = "TELECOMMUTE";
    data.applicantLocationRequirements = { "@type": "Country", name: "Zambia" };
  } else {
    data.jobLocation = {
      "@type": "Place",
      address: {
        "@type": "PostalAddress",
        ...(o.town ? { addressLocality: o.town } : {}),
        ...(o.province ? { addressRegion: o.province } : {}),
        addressCountry: "ZM",
      },
    };
  }
  if (o.pay) {
    data.baseSalary = {
      "@type": "MonetaryAmount",
      currency: "ZMW",
      value: {
        "@type": "QuantitativeValue",
        ...(o.pay.max ? { minValue: o.pay.min, maxValue: o.pay.max } : { value: o.pay.min }),
        unitText: PERIOD[o.pay.period] ?? "MONTH",
      },
    };
  }
  return data;
}

/** JSON for a <script type="application/ld+json"> element, safe against closing the script early. */
export const jsonLdText = (data: unknown) => JSON.stringify(data).replace(/</g, "\\u003c");

/** The public site address (for the sitemap, robots file and structured data). */
export const siteUrl = () => (process.env.NEXT_PUBLIC_SITE_URL || "http://localhost:3000").replace(/\/$/, "");
