import type { MetadataRoute } from "next";
import { connection } from "next/server";

import { serverApiBaseUrl } from "@/lib/api";
import { siteUrl } from "@/lib/job-alerts";

type Entries = { opportunities: { id: string; updated_at: string }[]; organisations: { id: string; updated_at: string }[] };
type Courses = { courses: { slug: string; updated_at: string }[] };

/**
 * The public sitemap (M3.9.4, D-128 J8): the public pages, open opportunities and the public pages of
 * verified organisations; since M8.5 (B13), the published courses. Closed opportunities are left out so search engines drop them.
 */
export default async function sitemap(): Promise<MetadataRoute.Sitemap> {
  await connection(); // built per request (the API sends a 15-minute cache header)
  const base = siteUrl();
  const pages: MetadataRoute.Sitemap = ["", "/opportunities", "/about", "/learning", "/marketplace", "/mentorship"].map((path) => ({
    url: `${base}${path}`,
    changeFrequency: path === "/opportunities" ? "hourly" : "weekly",
  }));
  let entries: Entries = { opportunities: [], organisations: [] };
  try {
    const res = await fetch(`${serverApiBaseUrl()}/sitemap-entries`, { headers: { Accept: "application/json" }, cache: "no-store", signal: AbortSignal.timeout(8000) });
    if (res.ok) entries = (await res.json()) as Entries;
  } catch {
    // The static pages are still listed.
  }
  let courses: Courses = { courses: [] };
  try {
    const res = await fetch(`${serverApiBaseUrl()}/public/learning/sitemap-entries`, { headers: { Accept: "application/json" }, cache: "no-store", signal: AbortSignal.timeout(8000) });
    if (res.ok) courses = (await res.json()) as Courses;
  } catch {
    // The other entries are still listed.
  }
  return [
    ...pages,
    ...entries.opportunities.map((o) => ({ url: `${base}/opportunities/${o.id}`, lastModified: o.updated_at, changeFrequency: "daily" as const })),
    ...entries.organisations.map((o) => ({ url: `${base}/organisations/${o.id}`, lastModified: o.updated_at, changeFrequency: "weekly" as const })),
    ...courses.courses.map((c) => ({ url: `${base}/learning/${c.slug}`, lastModified: c.updated_at, changeFrequency: "weekly" as const })),
  ];
}
