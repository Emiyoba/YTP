import type { Metadata } from "next";
import Link from "next/link";
import { Suspense } from "react";
import { notFound } from "next/navigation";

import { FormMessage } from "@/components/forms/form-parts";
import { ReportForm } from "@/components/moderation/report-form";
import { OpportunityCard } from "@/components/opportunities/opportunity-card";
import { getSession } from "@/lib/auth/session";
import { getPublicOrganisation } from "@/lib/opportunities";
import { formatDay, typeLabel } from "@/lib/organisations";

export const metadata: Metadata = { title: "Organisation" };

/** A verified organisation's public page (M3.4, D-102 item D4) with its open opportunities. */
async function OrganisationView({ params }: { params: Promise<{ id: string }> }) {
  const { id } = await params;
  if (!/^[0-9a-f-]{36}$/i.test(id)) notFound();
  const [result, session] = await Promise.all([getPublicOrganisation(id), getSession()]);
  const signedIn = session.status === "authenticated";
  if (result.status === "not_found") notFound();
  if (result.status !== "ok") {
    return (
      <div className="mx-auto w-full max-w-3xl px-4 py-8 sm:px-6">
        <FormMessage tone="error">This organisation could not be loaded. Try again shortly.</FormMessage>
      </div>
    );
  }
  const o = result.data.data;

  return (
    <article className="mx-auto w-full max-w-3xl space-y-6 px-4 py-8 sm:px-6">
      <header className="flex flex-wrap items-center gap-4">
        {o.logo_url ? (
          // eslint-disable-next-line @next/next/no-img-element -- a checked image served by the API
          <img src={o.logo_url} alt={`${o.name} logo`} className="size-20 rounded-lg border object-contain" />
        ) : (
          <div aria-hidden="true" className="flex size-20 items-center justify-center rounded-lg border bg-secondary text-2xl font-bold text-brand-navy">
            {o.name.charAt(0).toUpperCase()}
          </div>
        )}
        <div>
          <h1 className="text-2xl font-bold break-words text-brand-navy">{o.name}</h1>
          <p className="text-sm text-muted-foreground">{[typeLabel(o.type), o.industry, o.location].filter(Boolean).join(" · ")}</p>
          {o.verified_at && <p className="text-sm text-emerald-800 dark:text-emerald-300">Verified organisation since {formatDay(o.verified_at)}</p>}
        </div>
      </header>
      {o.description && <p className="text-sm whitespace-pre-line">{o.description}</p>}
      {o.website && (
        <p className="text-sm">
          Website: <span className="break-all">{o.website}</span>
        </p>
      )}
      <section aria-labelledby="open-heading" className="space-y-3">
        <h2 id="open-heading" className="text-lg font-semibold text-brand-navy">
          Open opportunities
        </h2>
        {o.postings.length === 0 ? (
          <p className="text-sm text-muted-foreground">
            No open opportunities right now.{" "}
            <Link href="/opportunities" className="text-primary underline underline-offset-2">
              Browse all opportunities
            </Link>
            .
          </p>
        ) : (
          <ul className="grid gap-4" aria-label={`Open opportunities at ${o.name}`}>
            {o.postings.map((p) => (
              <li key={p.id}>
                <OpportunityCard opportunity={p} />
              </li>
            ))}
          </ul>
        )}
      </section>
      <p className="text-xs text-muted-foreground">
        Verification confirms that the organisation is genuine. YTP does not vouch for individual postings.
      </p>
      {signedIn && <ReportForm organisationId={o.id} what="this organisation" />}
    </article>
  );
}

export default function PublicOrganisationPage(props: { params: Promise<{ id: string }> }) {
  return (
    <Suspense fallback={<div className="mx-auto w-full max-w-3xl px-4 py-8 text-sm text-muted-foreground sm:px-6">Loading…</div>}>
      <OrganisationView {...props} />
    </Suspense>
  );
}
