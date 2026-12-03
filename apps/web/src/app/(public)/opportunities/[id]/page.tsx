import type { Metadata } from "next";
import Link from "next/link";
import { Suspense } from "react";
import { notFound } from "next/navigation";

import { FormMessage } from "@/components/forms/form-parts";
import { OrganisationMark } from "@/components/opportunities/organisation-mark";
import { SaveButton } from "@/components/opportunities/save-button";
import { buttonVariants } from "@/components/ui/button";
import { Badge } from "@/components/ui/badge";
import { adminGet } from "@/lib/auth/admin-data";
import { hasPermission } from "@/lib/auth/routing";
import { getSession } from "@/lib/auth/session";
import { employmentText, getOpportunity, payText, placeText } from "@/lib/opportunities";
import { formatDay } from "@/lib/organisations";
import { EDUCATION_LEVELS, EXPERIENCE_LEVELS } from "@/lib/postings";

export const metadata: Metadata = { title: "Opportunity" };

const label = (list: { value: string; label: string }[], value: string | null) => list.find((o) => o.value === value)?.label;

/** One public opportunity (M3.4). Anyone can read it; young people can save it. Applying opens in M3.5. */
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
  const session = await getSession();
  const youth = session.status === "authenticated" && hasPermission(session.user, "talent.profile.manage");
  const saved = youth ? await adminGet<{ data: string[] }>("/me/saved-opportunities/ids") : null;
  const pay = payText(o);
  const rows: [string, string | null | undefined][] = [
    ["Where", placeText(o) || null],
    ["Employment type", employmentText(o.employment_type)],
    ["Experience level", label(EXPERIENCE_LEVELS, o.experience_level)],
    ["Qualification", label(EDUCATION_LEVELS, o.education_level)],
    [o.type === "internship" ? "Stipend" : "Pay", pay],
    ["Openings", o.openings?.toString()],
    ["Duration", o.duration_weeks ? `${o.duration_weeks} weeks` : null],
    ["Supervisor", o.supervisor_role],
    ["Counts as an attachment", o.counts_as_attachment === null ? null : o.counts_as_attachment ? "Yes" : "No"],
    ["Closing date", o.closing_date ? `${formatDay(o.closing_date)} (end of the day)` : null],
  ];

  return (
    <article className="mx-auto w-full max-w-3xl space-y-6 px-4 py-8 sm:px-6">
      <p>
        <Link href="/opportunities" className="text-sm text-primary underline underline-offset-2">
          All opportunities
        </Link>
      </p>
      <header className="space-y-2">
        <div className="flex flex-wrap gap-2">
          <Badge variant="outline">{o.type === "internship" ? "Internship" : "Job"}</Badge>
          {o.status === "closed" ? <Badge variant="destructive">Closed: no longer accepting applications</Badge> : <Badge>Open</Badge>}
          {o.type === "internship" && o.is_paid === false && <Badge variant="outline">Unpaid</Badge>}
        </div>
        <div className="flex items-center gap-4">
          <OrganisationMark organisation={o.organisation} size="lg" />
          <h1 className="text-2xl font-bold break-words text-brand-navy">{o.title}</h1>
        </div>
        <p>
          {o.organisation.verified_at ? (
            <Link href={`/organisations/${o.organisation.id}`} className="text-primary underline underline-offset-2">
              {o.organisation.name}
            </Link>
          ) : (
            o.organisation.name
          )}
          {o.organisation.verified_at && (
            <span className="text-sm text-emerald-800 dark:text-emerald-300"> · Verified organisation since {formatDay(o.organisation.verified_at)}</span>
          )}
        </p>
        {o.terms_changed_at.length > 0 && (
          <p className="text-sm">The terms of this opportunity were updated on {o.terms_changed_at.map(formatDay).join(", ")}.</p>
        )}
      </header>

      <section aria-label="Your next step" className="rounded-xl border bg-card p-5 text-sm">
        {youth ? (
          <div className="flex flex-wrap items-start gap-3">
            {o.status === "open" && (
              <Link href={`/app/talent/jobs/apply/${o.id}`} className={buttonVariants({ className: "min-h-11" })}>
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
        <p className="mt-2 text-muted-foreground">YTP never asks applicants for money, and nor may employers.</p>
      </section>

      <dl className="grid gap-x-4 gap-y-1 rounded-xl border bg-card p-5 text-sm sm:grid-cols-[12rem_1fr]">
        {rows
          .filter(([, v]) => v)
          .map(([k, v]) => (
            <div key={k} className="contents">
              <dt className="text-muted-foreground">{k}</dt>
              <dd>{v}</dd>
            </div>
          ))}
      </dl>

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
  );
}

export default function OpportunityPage(props: { params: Promise<{ id: string }> }) {
  return (
    <Suspense fallback={<div className="mx-auto w-full max-w-3xl px-4 py-8 text-sm text-muted-foreground sm:px-6">Loading…</div>}>
      <OpportunityView {...props} />
    </Suspense>
  );
}
