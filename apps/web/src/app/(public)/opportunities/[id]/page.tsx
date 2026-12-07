import type { Metadata } from "next";
import Link from "next/link";
import { notFound } from "next/navigation";
import { Suspense } from "react";

import { FormMessage } from "@/components/forms/form-parts";
import { ClosingCountdown } from "@/components/opportunities/closing-countdown";
import { CopyLinkButton } from "@/components/opportunities/copy-link-button";
import { OpportunityCard } from "@/components/opportunities/opportunity-card";
import { OrganisationMark } from "@/components/opportunities/organisation-mark";
import { ReportForm } from "@/components/moderation/report-form";
import { SaveButton } from "@/components/opportunities/save-button";
import { Badge } from "@/components/ui/badge";
import { buttonVariants } from "@/components/ui/button";
import { adminGet } from "@/lib/auth/admin-data";
import { hasPermission } from "@/lib/auth/routing";
import { getSession } from "@/lib/auth/session";
import { jobPostingJsonLd, jsonLdText, siteUrl } from "@/lib/job-alerts";
import { employmentText, getOpportunity, payText, placeText } from "@/lib/opportunities";
import { formatDayLusaka, isClosingSoon, isNew, postedText } from "@/lib/opportunity-time";
import { formatDay } from "@/lib/organisations";
import { EDUCATION_LEVELS, EXPERIENCE_LEVELS } from "@/lib/postings";

export const metadata: Metadata = { title: "Opportunity" };

const label = (list: { value: string; label: string }[], value: string | null) => list.find((o) => o.value === value)?.label;

/**
 * One public opportunity (M3.4, M3.5, D-109). Anyone can read it. On wide screens the details sit on
 * the left and a summary stays in view on the right: apply and save, the time left, key facts, the
 * organisation and a link to share. Similar open opportunities follow.
 */
async function OpportunityView({ params }: { params: Promise<{ id: string }> }) {
  const { id } = await params;
  if (!/^[0-9a-f-]{36}$/i.test(id)) notFound();
  const result = await getOpportunity(id);
  if (result.status === "not_found") notFound();
  if (result.status !== "ok") {
    return (
      <div className="mx-auto w-full max-w-3xl px-4 py-8 sm:px-6">
        <FormMessage tone="error">This opportunity could not be loaded. Try again shortly.</FormMessage>
      </div>
    );
  }
  const o = result.data.data;
  const similar = result.data.similar ?? [];
  const session = await getSession();
  const youth = session.status === "authenticated" && hasPermission(session.user, "talent.profile.manage");
  const saved = youth ? await adminGet<{ data: string[] }>("/me/saved-opportunities/ids") : null;
  const open = o.status === "open";
  const pay = payText(o);
  const facts: [string, string | null | undefined][] = [
    ["Where", placeText(o) || null],
    [o.type === "internship" ? "Stipend" : "Pay", pay],
    ["Openings", o.openings?.toString()],
    ["Employment type", employmentText(o.employment_type)],
    ["Experience level", label(EXPERIENCE_LEVELS, o.experience_level)],
    ["Qualification", label(EDUCATION_LEVELS, o.education_level)],
    ["Duration", o.duration_weeks ? `${o.duration_weeks} weeks` : null],
    ["Supervisor", o.supervisor_role],
    ["Counts as an attachment", o.counts_as_attachment === null ? null : o.counts_as_attachment ? "Yes" : "No"],
    ["Posted", o.published_at ? formatDayLusaka(o.published_at) : null],
    ["Closing date", o.closing_date ? `${formatDay(o.closing_date)} (end of the day)` : null],
  ];
  // M3.9.4 (D-128 J8): Google job-listing data, for open opportunities only.
  const jsonLd = jobPostingJsonLd(o, siteUrl());

  return (
    <div className="mx-auto w-full max-w-6xl space-y-8 px-4 py-8 sm:px-6">
      {jsonLd && <script type="application/ld+json" dangerouslySetInnerHTML={{ __html: jsonLdText(jsonLd) }} />}
      <p>
        <Link href="/opportunities" className="inline-flex min-h-11 items-center text-sm text-primary underline underline-offset-2">
          All opportunities
        </Link>
      </p>
      <div className="grid gap-8 lg:grid-cols-[1fr_20rem] lg:items-start">
        <article className="min-w-0 space-y-6">
          <header className="space-y-3">
            <div className="flex flex-wrap gap-2">
              <Badge variant="outline">{o.type === "internship" ? "Internship" : "Job"}</Badge>
              {open ? <Badge>Open</Badge> : <Badge variant="destructive">Closed: no longer accepting applications</Badge>}
              {open && isNew(o.published_at) && <Badge>New</Badge>}
              {open && isClosingSoon(o.closes_at) && (
                <Badge variant="outline" className="border-amber-600 text-amber-800 dark:text-amber-300">
                  Closing soon
                </Badge>
              )}
              {o.work_arrangement === "remote" && <Badge variant="outline">Remote</Badge>}
              {o.type === "internship" && o.is_paid === false && <Badge variant="outline">Unpaid</Badge>}
            </div>
            <div className="flex items-center gap-4">
              <OrganisationMark organisation={o.organisation} size="lg" />
              <div className="min-w-0">
                <h1 className="text-2xl font-bold break-words text-brand-navy">{o.title}</h1>
                <p className="break-words">
                  {o.organisation.verified_at ? (
                    <Link href={`/organisations/${o.organisation.id}`} className="text-primary underline underline-offset-2">
                      {o.organisation.name}
                    </Link>
                  ) : (
                    o.organisation.name
                  )}
                </p>
              </div>
            </div>
            <p className="text-sm text-muted-foreground">
              {o.published_at && postedText(o.published_at)}
              {o.organisation.verified_at && (
                <span className="text-emerald-800 dark:text-emerald-300"> · Verified organisation since {formatDay(o.organisation.verified_at)}</span>
              )}
            </p>
            {o.terms_changed_at.length > 0 && (
              <p className="text-sm">The terms of this opportunity were updated on {o.terms_changed_at.map(formatDay).join(", ")}.</p>
            )}
          </header>

          {[
            ["About the role", o.description],
            ["Responsibilities", o.responsibilities],
            ["Requirements", o.requirements],
            ["Learning objectives", o.learning_objectives],
          ]
            .filter(([, v]) => v)
            .map(([heading, text]) => (
              <section key={heading} className="space-y-2">
                <h2 className="text-lg font-semibold text-brand-navy">{heading}</h2>
                <p className="text-sm whitespace-pre-line">{text}</p>
              </section>
            ))}

          {o.skills.length > 0 && (
            <section className="space-y-2">
              <h2 className="text-lg font-semibold text-brand-navy">Skills</h2>
              <ul className="flex flex-wrap gap-2 text-sm" aria-label="Skills">
                {o.skills.map((s) => (
                  <li key={s} className="rounded-full border px-3 py-1">
                    {s}
                  </li>
                ))}
              </ul>
            </section>
          )}
          {o.questions.length > 0 && (
            <section className="space-y-2">
              <h2 className="text-lg font-semibold text-brand-navy">Questions you will be asked</h2>
              <ol className="list-decimal space-y-1 pl-5 text-sm">
                {o.questions.map((q) => (
                  <li key={q}>{q}</li>
                ))}
              </ol>
            </section>
          )}
          <p className="text-xs text-muted-foreground">
            Verification confirms that the organisation is genuine. YTP does not vouch for individual postings; make your own checks.
          </p>
        </article>

        <aside aria-label="Summary" className="space-y-4 rounded-xl border bg-card p-5 text-sm lg:sticky lg:top-20">
          {o.closes_at && <ClosingCountdown closesAt={o.closes_at} className="block text-base" />}
          {youth ? (
            <div className="space-y-2">
              {open && (
                <Link href={`/app/talent/jobs/apply/${o.id}`} className={buttonVariants({ className: "min-h-11 w-full" })}>
                  Apply<span className="sr-only"> for {o.title}</span>
                </Link>
              )}
              <SaveButton postingId={o.id} title={o.title} initialSaved={saved?.status === "ok" && saved.data.data.includes(o.id)} />
            </div>
          ) : session.status === "authenticated" ? (
            <p>Applying and saving are for young people with a Talent workspace.</p>
          ) : (
            <p>
              <Link href={`/login?next=${encodeURIComponent(`/opportunities/${o.id}`)}`} className="text-primary underline underline-offset-2">
                Log in
              </Link>{" "}
              as a young person to apply or save this opportunity.
            </p>
          )}
          <dl className="space-y-2 border-t pt-4">
            {facts
              .filter(([, v]) => v)
              .map(([k, v]) => (
                <div key={k}>
                  <dt className="text-xs text-muted-foreground">{k}</dt>
                  <dd>{v}</dd>
                </div>
              ))}
          </dl>
          <div className="border-t pt-4">
            <CopyLinkButton path={`/opportunities/${o.id}`} title={o.title} />
          </div>
          <p className="text-xs text-muted-foreground">YTP never asks applicants for money, and nor may employers.</p>
          {session.status === "authenticated" && <ReportForm postingId={o.id} what="this opportunity" />}
        </aside>
      </div>

      {similar.length > 0 && (
        <section aria-labelledby="similar-heading" className="space-y-4">
          <h2 id="similar-heading" className="text-lg font-semibold text-brand-navy">
            Similar opportunities
          </h2>
          <ul className="grid gap-4 md:grid-cols-2 xl:grid-cols-4" aria-label="Similar opportunities">
            {similar.map((s) => (
              <li key={s.id}>
                <OpportunityCard opportunity={s} />
              </li>
            ))}
          </ul>
        </section>
      )}
    </div>
  );
}

export default function OpportunityPage(props: { params: Promise<{ id: string }> }) {
  return (
    <Suspense fallback={<div className="mx-auto w-full max-w-3xl px-4 py-8 text-sm text-muted-foreground sm:px-6">Loading…</div>}>
      <OpportunityView {...props} />
    </Suspense>
  );
}
