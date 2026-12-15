import type { Metadata } from "next";
import Link from "next/link";
import { Suspense } from "react";

import { WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { FormMessage } from "@/components/forms/form-parts";
import { OpportunityCard } from "@/components/opportunities/opportunity-card";
import { SaveButton } from "@/components/opportunities/save-button";
import { RecommendedOpportunities } from "@/components/talent/recommended-opportunities";
import { TalentInvitations } from "@/components/talent/talent-invitations";
import { buttonVariants } from "@/components/ui/button";
import { adminGet } from "@/lib/auth/admin-data";
import { Badge } from "@/components/ui/badge";
import { APPLICATION_STATUS, APPLICATION_STATUS_TONE } from "@/lib/applications";
import type { MyApplicationSummary, OpportunitySummary, RecommendationsResponse, SavedOpportunityEntry } from "@/lib/auth/types";
import { formatDay } from "@/lib/organisations";
import { requireUser } from "@/lib/auth/session";
import { getMyTalentInvitations } from "@/lib/talent-data";

export const metadata: Metadata = { title: "Jobs & Internships" };

/** Jobs & Internships in the Talent workspace (M3.4): browse, and the young person's saved list. */
export default function TalentJobsPage() {
  return (
    <>
      <WorkspaceHeading title="Jobs & Internships" intro="Find jobs, internships and attachments from verified organisations, and keep a private list." />
      <div className="mx-auto w-full max-w-5xl space-y-6 px-4 py-8 sm:px-6">
        <form role="search" aria-label="Opportunity search" action="/opportunities" method="get" className="flex flex-wrap items-end gap-2 rounded-xl border bg-card p-5">
          <div className="w-full min-w-0 space-y-1.5 sm:w-auto sm:flex-1">
            <label htmlFor="jobs-q" className="text-sm font-medium">
              Search opportunities
            </label>
            <input id="jobs-q" name="q" type="search" maxLength={100} className="min-h-11 w-full rounded-md border bg-background px-3 text-sm" />
          </div>
          <button type="submit" className={buttonVariants({ className: "min-h-11" })}>
            Search
          </button>
          <Link href="/opportunities" className={buttonVariants({ variant: "outline", className: "min-h-11" })}>
            Browse all
          </Link>
          <Link href="/app/talent/jobs/alerts" className={buttonVariants({ variant: "outline", className: "min-h-11" })}>
            Job alerts
          </Link>
        </form>
        <Suspense fallback={<WorkspaceLoading />}>
          <Recommended />
          <Invitations />
          <MyApplications />
          <Saved />
        </Suspense>
      </div>
    </>
  );
}

/** M3.10.3: opportunities that match the young person's Talent Profile. */
async function Recommended() {
  await requireUser({ next: "/app/talent/jobs" });
  const result = await adminGet<RecommendationsResponse>("/me/recommendations");
  if (result.status !== "ok") return <FormMessage tone="error">Your recommendations could not be loaded. Try again shortly.</FormMessage>;
  return <RecommendedOpportunities result={result.data} />;
}

async function Saved() {
  await requireUser({ next: "/app/talent/jobs" });
  const result = await adminGet<{ data: SavedOpportunityEntry[]; limit: number }>("/me/saved-opportunities");
  if (result.status !== "ok") return <FormMessage tone="error">Your saved opportunities could not be loaded. Try again shortly.</FormMessage>;
  const list = result.data.data;

  return (
    <section aria-labelledby="saved-heading" className="space-y-3">
      <h2 id="saved-heading" className="text-lg font-semibold text-brand-navy">
        Saved opportunities
      </h2>
      {list.length === 0 ? (
        <div className="rounded-xl border border-dashed p-6 text-center">
          <p className="font-medium">Nothing saved yet</p>
          <p className="mt-1 text-sm text-muted-foreground">Open an opportunity and choose Save to keep it here. Only you can see this list.</p>
        </div>
      ) : (
        <ul className="grid gap-4 md:grid-cols-2" aria-label="Saved opportunities">
          {list.map((entry) => (
            <li key={entry.posting.id} className="flex flex-col gap-2">
              {/* U6c: the card fills the space above its button; before, it took the whole cell and the button spilled out. */}
              <div className="flex-1">
              {entry.available ? (
                <OpportunityCard opportunity={entry.posting as OpportunitySummary} />
              ) : (
                <div className="rounded-xl border border-dashed p-5 text-sm">
                  <p className="font-medium">{entry.posting.title}</p>
                  <p className="text-muted-foreground">{entry.posting.organisation.name} · No longer available</p>
                </div>
              )}
              </div>
              <SaveButton postingId={entry.posting.id} title={entry.posting.title} initialSaved />
            </li>
          ))}
        </ul>
      )}
    </section>
  );
}

async function MyApplications() {
  await requireUser({ next: "/app/talent/jobs" });
  const result = await adminGet<{ data: MyApplicationSummary[] }>("/me/applications");
  if (result.status !== "ok") return <FormMessage tone="error">Your applications could not be loaded. Try again shortly.</FormMessage>;
  const list = result.data.data;

  return (
    <section aria-labelledby="applications-heading" className="mb-6 space-y-3">
      <h2 id="applications-heading" className="text-lg font-semibold text-brand-navy">
        My applications
      </h2>
      {list.length === 0 ? (
        <p className="text-sm text-muted-foreground">You have not applied for anything yet. Open an opportunity and choose Apply.</p>
      ) : (
        <ul className="divide-y rounded-xl border bg-card" aria-label="My applications">
          {list.map((a) => (
            <li key={a.id}>
              <Link href={`/app/talent/jobs/applications/${a.id}`} className="flex flex-wrap items-center justify-between gap-2 px-5 py-4 hover:bg-secondary">
                <div className="min-w-0">
                  <p className="font-medium break-words text-brand-navy">{a.posting.title}</p>
                  <p className="text-sm text-muted-foreground">
                    {a.posting.organisation} · sent {formatDay(a.submitted_at)}
                  </p>
                </div>
                <Badge variant="outline" className={APPLICATION_STATUS_TONE[a.status]}>{APPLICATION_STATUS[a.status]}</Badge>
              </Link>
            </li>
          ))}
        </ul>
      )}
    </section>
  );
}

async function Invitations() {
  await requireUser({ next: "/app/talent/jobs" });
  const result = await getMyTalentInvitations();
  if (result.status !== "ok") return <FormMessage tone="error">Your invitations could not be loaded. Try again shortly.</FormMessage>;
  return (
    <div className="mb-6">
      <TalentInvitations initial={result.data.data} />
    </div>
  );
}
