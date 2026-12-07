import type { Metadata } from "next";
import Link from "next/link";
import { notFound } from "next/navigation";
import { Suspense } from "react";

import { MyInterview } from "@/components/applications/interviews";
import { MyApplicationActions } from "@/components/applications/my-application-actions";
import { WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { FormMessage } from "@/components/forms/form-parts";
import { Badge } from "@/components/ui/badge";
import { APPLICATION_STATUS } from "@/lib/applications";
import { adminGet, first } from "@/lib/auth/admin-data";
import type { MyApplication } from "@/lib/auth/types";
import { requireUser } from "@/lib/auth/session";
import { formatDay } from "@/lib/organisations";

export const metadata: Metadata = { title: "My application" };

/** One of the young person's applications (M3.5): status, history, who opened it, what was sent. */
export default function MyApplicationPage(props: PageProps<"/app/talent/jobs/applications/[id]">) {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <View {...props} />
    </Suspense>
  );
}

async function View({ params, searchParams }: PageProps<"/app/talent/jobs/applications/[id]">) {
  const { id } = await params;
  const sent = first((await searchParams).sent) === "1";
  if (!/^[0-9a-f-]{36}$/i.test(id)) notFound();
  await requireUser({ next: `/app/talent/jobs/applications/${id}` });
  const result = await adminGet<{ data: MyApplication }>(`/me/applications/${encodeURIComponent(id)}`);
  if (result.status === "not_found") notFound();
  if (result.status !== "ok") return <FormMessage tone="error">This application could not be loaded. Try again shortly.</FormMessage>;
  const a = result.data.data;

  return (
    <>
      <WorkspaceHeading
        title={a.posting.title}
        intro={
          <>
            {a.posting.organisation} ·{" "}
            <Link href="/app/talent/jobs" className="text-primary underline underline-offset-2">
              Back to Jobs &amp; Internships
            </Link>
          </>
        }
      />
      <div className="mx-auto w-full max-w-3xl space-y-6 px-4 py-8 sm:px-6">
        {sent && <FormMessage tone="success">Application sent. You can follow it here.</FormMessage>}
        <section aria-labelledby="status-heading" className="space-y-2 rounded-xl border bg-card p-5 text-sm">
          <div className="flex flex-wrap items-center justify-between gap-2">
            <h2 id="status-heading" className="font-semibold text-brand-navy">
              Status
            </h2>
            <Badge variant={a.status === "unsuccessful" ? "destructive" : "outline"}>{APPLICATION_STATUS[a.status]}</Badge>
          </div>
          <ol className="space-y-1">
            {a.history.map((h, i) => (
              <li key={i}>
                {APPLICATION_STATUS[h.status]} · {formatDay(h.at)}
                {h.by === "applicant" ? " · by you" : ""}
              </li>
            ))}
          </ol>
          {a.terms_changed_at.length > 0 && (
            <p className="rounded-md border-l-4 border-amber-500 bg-secondary p-2">
              The terms of this opportunity changed after you applied ({a.terms_changed_at.map(formatDay).join(", ")}).{" "}
              <Link href={`/opportunities/${a.posting.id}`} className="underline underline-offset-2">
                See the current terms
              </Link>
              .
            </p>
          )}
        </section>

        <MyInterview applicationId={a.id} interviews={a.interviews} />

        <section aria-labelledby="views-heading" className="space-y-2 rounded-xl border bg-card p-5 text-sm">
          <h2 id="views-heading" className="font-semibold text-brand-navy">
            Who opened your files
          </h2>
          {a.views.length === 0 ? (
            <p className="text-muted-foreground">Nobody has opened your CV or documents yet.</p>
          ) : (
            <ul className="space-y-1">
              {a.views.map((v, i) => (
                <li key={i}>
                  Viewed by {v.organisation}, {formatDay(v.at)} ({v.resource === "cv" ? "your CV" : "a document"})
                </li>
              ))}
            </ul>
          )}
        </section>

        <MyApplicationActions application={a} />

        {(a.cover_note || a.answers.length > 0) && (
          <section aria-labelledby="sent-heading" className="space-y-3 rounded-xl border bg-card p-5 text-sm">
            <h2 id="sent-heading" className="font-semibold text-brand-navy">
              Your cover note and answers
            </h2>
            {a.cover_note && <p className="whitespace-pre-line">{a.cover_note}</p>}
            {a.answers.map((x, i) => (
              <div key={i}>
                <p className="font-medium">{x.question}</p>
                <p className="whitespace-pre-line text-muted-foreground">{x.answer ?? "No answer"}</p>
              </div>
            ))}
          </section>
        )}
      </div>
    </>
  );
}
