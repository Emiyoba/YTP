/** Public opportunity reads (M3.4). Server Components only; no session is sent. */
import { serverApiBaseUrl } from "@/lib/api";
import type { Opportunity, OpportunitySearch, OpportunitySummary, PublicOrganisation } from "@/lib/auth/types";
import { EMPLOYMENT_TYPES, PAY_PERIODS, WORK_ARRANGEMENTS } from "@/lib/postings";

export type PublicResult<T> = { status: "ok"; data: T } | { status: "not_found" } | { status: "invalid" } | { status: "error" };

export async function publicGet<T>(path: string): Promise<PublicResult<T>> {
  try {
    const res = await fetch(`${serverApiBaseUrl()}${path}`, {
      headers: { Accept: "application/json" },
      cache: "no-store",
      signal: AbortSignal.timeout(8000),
    });
    if (res.status === 404) return { status: "not_found" };
    if (res.status === 422) return { status: "invalid" };
    if (!res.ok) return { status: "error" };
    return { status: "ok", data: (await res.json()) as T };
  } catch {
    return { status: "error" };
  }
}

export const searchOpportunities = (query: string) => publicGet<OpportunitySearch>(`/opportunities${query}`);
export const getOpportunity = (id: string) => publicGet<{ data: Opportunity; similar?: OpportunitySummary[] }>(`/opportunities/${encodeURIComponent(id)}`);
export const getPublicOrganisation = (id: string) => publicGet<{ data: PublicOrganisation }>(`/organisations/${encodeURIComponent(id)}`);

const label = (list: { value: string; label: string }[], value: string | null) => list.find((o) => o.value === value)?.label;

/** "ZMW 6,000–8,000 per month", "Unpaid", or null. */
export function payText(o: Pick<OpportunitySummary, "type" | "is_paid" | "pay">): string | null {
  if (o.type === "internship" && o.is_paid === false) return "Unpaid";
  if (!o.pay) return o.type === "internship" && o.is_paid ? "Paid" : null;
  const n = (v: number) => v.toLocaleString("en-GB");
  return `ZMW ${n(o.pay.min)}${o.pay.max ? `–${n(o.pay.max)}` : ""} ${label(PAY_PERIODS, o.pay.period) ?? ""}`.trim();
}

/** "Hybrid · Kitwe, Copperbelt" */
export function placeText(o: Pick<OpportunitySummary, "work_arrangement" | "town" | "province">): string {
  return [label(WORK_ARRANGEMENTS, o.work_arrangement), [o.town, o.province].filter(Boolean).join(", ")].filter(Boolean).join(" · ");
}

export const employmentText = (value: string | null) => label(EMPLOYMENT_TYPES, value) ?? null;

export const SEARCH_KEYS = ["q", "type", "province", "arrangement", "experience", "industry", "paid", "closing_soon", "sort", "page"] as const;

function build(values: Record<string, string | undefined>, toApi: boolean): string {
  const q = new URLSearchParams();
  for (const key of SEARCH_KEYS) {
    const value = values[key]?.trim();
    if (!value) continue;
    if (toApi && key === "province" && value === "remote") q.set("remote", "1");
    else q.set(key, value);
  }
  const s = q.toString();
  return s ? `?${s}` : "";
}

/** The API query for the page's search parameters ("remote" is a province choice on the form). */
export const apiQuery = (values: Record<string, string | undefined>) => build(values, true);

/** The page's own query string (for pagination links). */
export const pageQuery = (values: Record<string, string | undefined>) => build(values, false);
