/** The public Learning Centre catalogue (M8.5, D-238). Server Components only; no session is sent. */
import { publicApiBaseUrl } from "@/lib/api";
import { LEVEL_LABEL } from "@/lib/courses";
import { publicGet } from "@/lib/opportunities";

export type CatalogueCategory = { slug: string; name: string; courses: number };

export type CatalogueCourse = {
  slug: string;
  title: string;
  summary: string | null;
  category: { slug: string; name: string } | null;
  level: string | null;
  language: string;
  language_other: string | null;
  estimated_hours: number | null;
  has_image: boolean;
  provider: { name: string; kind: "organisation" | "trainer" };
  published_at: string | null;
};

export type CatalogueOutlineLesson = { title: string; items: Partial<Record<"text" | "file" | "video" | "link" | "quiz", number>>; required: number };

export type CataloguePage = CatalogueCourse & {
  objectives: string[];
  access: "open" | "invitation" | "cohort";
  prerequisites: string | null;
  /** M8.8 (L2): what learners get at the end. */
  awards?: "certificate" | "record" | "none";
  provider: CatalogueCourse["provider"] & { about: string | null; organisation_id: string | null };
  outline: { title: string; summary: string | null; lessons: CatalogueOutlineLesson[] }[];
};

export type CatalogueSearch = {
  data: CatalogueCourse[];
  meta: { current_page: number; last_page: number; total: number };
  categories: CatalogueCategory[];
};

export const CATALOGUE_KEYS = ["q", "category", "level", "language", "provider_type", "length", "page"] as const;

export const LANGUAGE_LABEL: Record<string, string> = {
  en: "English", bem: "Bemba", nya: "Nyanja", toi: "Tonga", loz: "Lozi", kqn: "Kaonde", lun: "Lunda", lue: "Luvale", other: "Other",
};

export const LENGTH_OPTIONS = [
  { value: "short", label: "Under 2 hours" },
  { value: "medium", label: "2 to 10 hours" },
  { value: "long", label: "Over 10 hours" },
];

export const PROVIDER_TYPE_OPTIONS = [
  { value: "organisation", label: "Organisations" },
  { value: "trainer", label: "Individual trainers" },
];

export const LEVEL_OPTIONS = Object.entries(LEVEL_LABEL).map(([value, label]) => ({ value, label }));

export const LANGUAGE_OPTIONS = Object.entries(LANGUAGE_LABEL)
  .filter(([value]) => value !== "other")
  .map(([value, label]) => ({ value, label }));

/** The query string for these values (both the page's own address and the API's). */
export function catalogueQuery(values: Record<string, string | undefined>): string {
  const q = new URLSearchParams();
  for (const key of CATALOGUE_KEYS) {
    const value = values[key]?.trim();
    if (value) q.set(key, value);
  }
  const s = q.toString();
  return s ? `?${s}` : "";
}

export const searchCourses = (query: string) => publicGet<CatalogueSearch>(`/public/learning/courses${query}`);
export const getCatalogueCourse = (slug: string) => publicGet<{ data: CataloguePage }>(`/public/learning/courses/${encodeURIComponent(slug)}`);

/** The browser-visible address of a course's public image (B9). */
export const courseImageUrl = (slug: string) => `${publicApiBaseUrl()}/public/learning/courses/${encodeURIComponent(slug)}/image`;

export function languageText(c: Pick<CatalogueCourse, "language" | "language_other">): string {
  return c.language === "other" ? (c.language_other ?? "Other") : (LANGUAGE_LABEL[c.language] ?? c.language);
}

export function hoursText(hours: number | null): string | null {
  if (hours === null) return null;
  return `About ${hours.toLocaleString("en-GB", { maximumFractionDigits: 1 })} ${hours === 1 ? "hour" : "hours"}`;
}

const ITEM_WORDS = { text: ["reading", "readings"], file: ["file", "files"], video: ["video", "videos"], link: ["link", "links"], quiz: ["quiz", "quizzes"] } as const;

/** "2 readings, 1 video" for a lesson in the outline. */
export function itemsText(items: CatalogueOutlineLesson["items"]): string {
  return (Object.keys(ITEM_WORDS) as (keyof typeof ITEM_WORDS)[])
    .filter((k) => (items[k] ?? 0) > 0)
    .map((k) => `${items[k]} ${ITEM_WORDS[k][items[k] === 1 ? 0 : 1]}`)
    .join(", ");
}
