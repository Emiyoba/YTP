import type { Metadata } from "next";
import Link from "next/link";
import { notFound } from "next/navigation";
import { Suspense } from "react";

import { WorkspaceGate, WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { OrganisationNav } from "@/components/employer/organisation-nav";
import { FormMessage } from "@/components/forms/form-parts";
import { Badge } from "@/components/ui/badge";
import { buttonVariants } from "@/components/ui/button";
import { first, query } from "@/lib/auth/admin-data";
import { getOrganisation, searchTalent } from "@/lib/employer-data";
import { EDUCATION_LEVELS } from "@/lib/postings";
import { getReference } from "@/lib/talent-data";
import { AVAILABILITY_FILTERS, AVAILABILITY_LABEL, CATEGORY_LABEL, SELF_DECLARED } from "@/lib/talent-discovery";

export const metadata: Metadata = { title: "Find talent" };

type Search = Promise<Record<string, string | string[] | undefined>>;

/**
 * Talent search for members of a verified organisation (M3.7): only young people who chose to be
 * found, with the current consent. Contact goes through invitations to apply.
 */
export default function TalentSearchPage({ params, searchParams }: { params: Promise<{ id: string }>; searchParams: Search }) {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceGate workspace="employer" path="/app/employer">
        {() => <TalentSearch params={params} searchParams={searchParams} />}
      </WorkspaceGate>
    </Suspense>
  );
}

const field = "min-h-11 w-full rounded-md border bg-background px-3 text-sm";

async function TalentSearch({ params, searchParams }: { params: Promise<{ id: string }>; searchParams: Search }) {
  const { id } = await params;
  if (!/^[0-9a-f-]{36}$/i.test(id)) notFound();
  const sp = await searchParams;
  const filters = {
    q: first(sp.q)?.slice(0, 100),
    province_id: first(sp.province_id),
    availability: first(sp.availability),
    education_level: first(sp.education_level),
    page: first(sp.page),
  };
  const [organisation, results, provinces] = await Promise.all([getOrganisation(id), searchTalent(id, query(filters)), getReference("provinces")]);
  if (organisation.status === "not_found") notFound();
  if (organisation.status !== "ok") {
    return <FormMessage tone="error">This organisation could not be loaded. Try again shortly.</FormMessage>;
  }
  const page = Number(filters.page ?? 1) || 1;
  const pageLink = (n: number) => `/app/employer/organisations/${id}/talent${query({ ...filters, page: String(n) })}`;

  return (
    <>
      <WorkspaceHeading
        title={organisation.data.data.name}
        intro={
          <Link href="/app/employer" className="text-primary underline underline-offset-2">
            Back to your organisations
          </Link>
        }
      />
      <div className="mx-auto w-full max-w-5xl space-y-6 px-4 py-8 sm:px-6">
        <OrganisationNav id={id} current="talent" />
        <p className="text-sm text-muted-foreground">
          Only young people who chose to let verified employers find them appear here. Contact goes through them: invite them to apply to one of your open opportunities. Each time you open a profile, the person sees your organisation&rsquo;s name and the date.
        </p>

        {results.status === "forbidden" ? (
          <FormMessage tone="error">
            Talent search is open to verified organisations that are not suspended. See{" "}
            <Link href={`/app/employer/organisations/${id}/verification`} className="underline underline-offset-2">
              Verification
            </Link>
            .
          </FormMessage>
        ) : (
          <>
            <form role="search" aria-label="Talent search" method="get" className="grid gap-3 rounded-xl border bg-card p-5 sm:grid-cols-2 lg:grid-cols-4">
              <div className="space-y-1.5 sm:col-span-2 lg:col-span-4">
                <label htmlFor="talent-q" className="text-sm font-medium">
                  Skill
                </label>
                <input id="talent-q" name="q" type="search" maxLength={100} defaultValue={filters.q} placeholder="For example: Excel, solar installation" className={field} />
              </div>
              <div className="space-y-1.5">
                <label htmlFor="talent-province" className="text-sm font-medium">
                  Province
                </label>
                <select id="talent-province" name="province_id" defaultValue={filters.province_id ?? ""} className={field}>
                  <option value="">Any province</option>
                  {provinces.status === "ok" &&
                    provinces.data.data.map((p) => (
                      <option key={p.id} value={p.id}>
                        {p.name}
                      </option>
                    ))}
                </select>
              </div>
              <div className="space-y-1.5">
                <label htmlFor="talent-availability" className="text-sm font-medium">
                  Available
                </label>
                <select id="talent-availability" name="availability" defaultValue={filters.availability ?? ""} className={field}>
                  <option value="">Any time</option>
                  {AVAILABILITY_FILTERS.map((a) => (
                    <option key={a.value} value={a.value}>
                      {a.label}
                    </option>
                  ))}
                </select>
              </div>
              <div className="space-y-1.5">
                <label htmlFor="talent-education" className="text-sm font-medium">
                  Education level
                </label>
                <select id="talent-education" name="education_level" defaultValue={filters.education_level ?? ""} className={field}>
                  <option value="">Any level</option>
                  {EDUCATION_LEVELS.map((l) => (
                    <option key={l.value} value={l.value}>
                      {l.label}
                    </option>
                  ))}
                </select>
              </div>
              <div className="flex items-end gap-2">
                <button type="submit" className={buttonVariants({ className: "min-h-11 flex-1" })}>
                  Search
                </button>
                <Link href={`/app/employer/organisations/${id}/talent`} className={buttonVariants({ variant: "outline", className: "min-h-11" })}>
                  Clear
                </Link>
              </div>
            </form>

            {results.status !== "ok" ? (
              <FormMessage tone="error">The search could not be run. Check the filters and try again.</FormMessage>
            ) : results.data.data.length === 0 ? (
              <div className="rounded-xl border border-dashed p-6 text-center">
                <p className="font-medium">No profiles match</p>
                <p className="mt-1 text-sm text-muted-foreground">Try fewer filters or a different skill.</p>
              </div>
            ) : (
              <section aria-labelledby="results-heading" className="space-y-3">
                <h2 id="results-heading" className="text-lg font-semibold text-brand-navy">
                  {results.data.meta.total} {results.data.meta.total === 1 ? "profile" : "profiles"}
                </h2>
                <p className="text-xs text-muted-foreground">{SELF_DECLARED}</p>
                <ul className="grid gap-3" aria-label="Profiles">
                  {results.data.data.map((c) => (
                    <li key={c.id}>
                      <Link
                        href={`/app/employer/organisations/${id}/talent/${c.id}`}
                        className="block rounded-xl border bg-card p-5 hover:border-primary"
                      >
                        <p className="font-semibold break-words text-brand-navy">{c.name}</p>
                        {c.headline && <p className="break-words">{c.headline}</p>}
                        <p className="text-sm text-muted-foreground">
                          {[c.category ? CATEGORY_LABEL[c.category] : null, [c.town, c.province].filter(Boolean).join(", "), c.availability ? AVAILABILITY_LABEL[c.availability] : null]
                            .filter(Boolean)
                            .join(" · ")}
                        </p>
                        {c.top_skills.length > 0 && (
                          <div className="mt-2 flex flex-wrap gap-1.5">
                            {c.top_skills.map((s) => (
                              <Badge key={s} variant="outline">
                                {s}
                              </Badge>
                            ))}
                          </div>
                        )}
                      </Link>
                    </li>
                  ))}
                </ul>
                {results.data.meta.last_page > 1 && (
                  <nav aria-label="Pages" className="flex flex-wrap items-center gap-2">
                    {page > 1 && (
                      <Link href={pageLink(page - 1)} className={buttonVariants({ variant: "outline", className: "min-h-11" })}>
                        Previous
                      </Link>
                    )}
                    <span className="text-sm text-muted-foreground">
                      Page {results.data.meta.current_page} of {results.data.meta.last_page}
                    </span>
                    {page < results.data.meta.last_page && (
                      <Link href={pageLink(page + 1)} className={buttonVariants({ variant: "outline", className: "min-h-11" })}>
                        Next
                      </Link>
                    )}
                  </nav>
                )}
              </section>
            )}
          </>
        )}
      </div>
    </>
  );
}
