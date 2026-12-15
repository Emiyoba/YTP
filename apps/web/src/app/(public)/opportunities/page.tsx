import type { Metadata } from "next";
import Link from "next/link";
import { Suspense } from "react";

import { FormMessage } from "@/components/forms/form-parts";
import { FiltersPanel } from "@/components/opportunities/filters-panel";
import { OpportunityCard } from "@/components/opportunities/opportunity-card";
import { SaveSearchForm } from "@/components/opportunities/save-search-form";
import { OpportunitySearchForm } from "@/components/opportunities/search-form";
import { PageHero } from "@/components/site/page-hero";
import { first } from "@/lib/auth/admin-data";
import { hasPermission } from "@/lib/auth/routing";
import { getSession } from "@/lib/auth/session";
import { filtersFromValues, suggestName } from "@/lib/job-alerts";
import { SEARCH_KEYS as KEYS, apiQuery, pageQuery, searchOpportunities } from "@/lib/opportunities";

export const metadata: Metadata = { title: "Opportunities" };

/** Public opportunities (M3.4, D-102 item D4): anyone can browse; applying needs signing in. */
async function Results({ searchParams }: { searchParams: Promise<Record<string, string | string[] | undefined>> }) {
  const params = await searchParams;
  const values = Object.fromEntries(KEYS.map((k) => [k, first(params[k])])) as Record<string, string | undefined>;
  const result = await searchOpportunities(apiQuery(values));
  const filters = result.status === "ok" ? result.data.filters : { provinces: [], industries: [] };
  const filtered = KEYS.some((k) => k !== "page" && values[k]);
  const active = KEYS.filter((k) => k !== "page" && k !== "sort" && values[k]).length;
  const page = result.status === "ok" ? result.data.meta : null;
  const link = (n: number) => `/opportunities${pageQuery({ ...values, page: String(n) })}`;
  // M3.9.1: young people save the search (and may turn on alerts); signed-out visitors are invited to sign in.
  const session = await getSession();
  const youth = session.status === "authenticated" && hasPermission(session.user, "talent.profile.manage");
  const saved = filtersFromValues(values);

  return (
    <>
      <PageHero
        eyebrow="Jobs and Internships"
        title="Find your next opportunity"
        description="Jobs, internships and attachments from organisations across Zambia. Organisations are verified by the YTP team before they can publish."
      />
      <div className="mx-auto grid w-full max-w-7xl gap-6 px-4 py-8 sm:px-6 lg:grid-cols-[18rem_1fr] lg:items-start">
        <aside aria-label="Filters" className="lg:sticky lg:top-20">
          <FiltersPanel active={active}>
            <OpportunitySearchForm values={values} filters={filters} />
          </FiltersPanel>
          {/* Outside the phone Filters panel, so saving a search stays one tap away. */}
          <div className="mt-4">
            {youth ? (
              <SaveSearchForm filters={saved} defaultName={suggestName(saved)} />
            ) : session.status !== "authenticated" ? (
              <p className="text-sm">
                <Link href={`/login?next=${encodeURIComponent(`/opportunities${pageQuery(values)}`)}`} className="inline-flex min-h-11 items-center text-primary underline underline-offset-2">
                  Sign in to save this search and get job alerts
                </Link>
              </p>
            ) : null}
          </div>
        </aside>
        <div className="min-w-0 space-y-6">
        {result.status === "invalid" ? (
          <FormMessage tone="error">Some search choices were not valid. Clear the filters and try again.</FormMessage>
        ) : result.status !== "ok" ? (
          <FormMessage tone="error">Opportunities could not be loaded. Try again shortly.</FormMessage>
        ) : result.data.data.length === 0 ? (
          <div className="rounded-xl border border-dashed p-6 text-center">
            <p className="font-medium">No opportunities found</p>
            <p className="mt-1 text-sm text-muted-foreground">
              {filtered ? (
                <>
                  Try fewer words, another province, or{" "}
                  <Link href="/opportunities" className="text-primary underline underline-offset-2">
                    clear all filters
                  </Link>
                  .
                </>
              ) : (
                "There are no open opportunities right now. Check again soon."
              )}
            </p>
          </div>
        ) : (
          <section aria-labelledby="results-heading" className="space-y-4">
            <h2 id="results-heading" className="text-lg font-semibold text-brand-navy">
              {result.data.meta.total} {result.data.meta.total === 1 ? "opportunity" : "opportunities"}
            </h2>
            <ul className="grid gap-4 md:grid-cols-2 xl:grid-cols-3" aria-label="Opportunities">
              {result.data.data.map((o) => (
                <li key={o.id}>
                  <OpportunityCard opportunity={o} />
                </li>
              ))}
            </ul>
            {page && page.last_page > 1 && (
              <nav aria-label="Pages" className="flex flex-wrap items-center gap-3 text-sm">
                {page.current_page > 1 && (
                  <Link className="inline-flex min-h-11 items-center underline" href={link(page.current_page - 1)}>
                    Previous page
                  </Link>
                )}
                <span>
                  Page {page.current_page} of {page.last_page}
                </span>
                {page.current_page < page.last_page && (
                  <Link className="inline-flex min-h-11 items-center underline" href={link(page.current_page + 1)}>
                    Next page
                  </Link>
                )}
              </nav>
            )}
          </section>
        )}
        </div>
      </div>
    </>
  );
}

export default function OpportunitiesPage(props: { searchParams: Promise<Record<string, string | string[] | undefined>> }) {
  return (
    <Suspense fallback={<div className="mx-auto w-full max-w-3xl px-4 py-8 text-sm text-muted-foreground sm:px-6">Loading…</div>}>
      <Results {...props} />
    </Suspense>
  );
}
