import type { Metadata } from "next";
import Link from "next/link";
import { notFound } from "next/navigation";
import { Suspense } from "react";

import { AccessDenied, WorkspaceGate, WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { FormMessage } from "@/components/forms/form-parts";
import { Badge } from "@/components/ui/badge";
import { TabLinks } from "@/components/ui/tab-links";
import { APPLICATION_STATUS, APPLICATION_STATUS_TONE } from "@/lib/applications";
import type { ApplicationStatus } from "@/lib/auth/types";
import { getApplicants } from "@/lib/employer-data";
import { formatDay } from "@/lib/organisations";

export const metadata: Metadata = { title: "Applications" };

/** The status chips, in the order an application moves (U7a, D-220). Withdrawn ones show under All only. */
const CHIPS: ApplicationStatus[] = ["submitted", "under_review", "shortlisted", "selected", "unsuccessful"];

/** A posting's applications (M3.5): owners for every posting, recruiters for their own. U7a: chips filter by status. */
export default function ApplicantsPage({ params, searchParams }: PageProps<"/app/employer/organisations/[id]/postings/[postingId]/applications">) {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceGate workspace="employer" path="/app/employer">
        {() => <Applicants params={params} searchParams={searchParams} />}
      </WorkspaceGate>
    </Suspense>
  );
}

async function Applicants({
  params,
  searchParams,
}: Pick<PageProps<"/app/employer/organisations/[id]/postings/[postingId]/applications">, "params" | "searchParams">) {
  const { id, postingId } = await params;
  if (!/^[0-9a-f-]{36}$/i.test(id) || !/^[0-9a-f-]{36}$/i.test(postingId)) notFound();
  const wanted = (await searchParams).status;
  const status = CHIPS.find((s) => s === (Array.isArray(wanted) ? wanted[0] : wanted)) ?? null;
  const result = await getApplicants(id, postingId, status ?? undefined);
  if (result.status === "not_found") notFound();
  if (result.status === "forbidden") return <AccessDenied what="these applications" />;
  if (result.status !== "ok") {
    return (
      <div className="mx-auto w-full max-w-3xl px-4 py-8 sm:px-6">
        <FormMessage tone="error">The applications could not be loaded. Try again shortly.</FormMessage>
      </div>
    );
  }
  const { data: list, posting, counts } = result.data;
  const base = `/app/employer/organisations/${id}/postings/${postingId}`;
  const total = Object.values(counts).reduce((n, c) => n + Number(c), 0);
  const count = (n: number) => <span className="rounded-full bg-secondary px-2 text-xs text-secondary-foreground tabular-nums">{n}</span>;
  const chips = [
    { href: `${base}/applications`, label: "All", current: status === null, badge: count(total) },
    ...CHIPS.map((s) => ({ href: `${base}/applications?status=${s}`, label: APPLICATION_STATUS[s], current: status === s, badge: count(Number(counts[s] ?? 0)) })),
  ];

  return (
    <>
      <WorkspaceHeading
        title={`Applications: ${posting.title}`}
        intro={
          <Link href={base} className="text-primary underline underline-offset-2">
            Back to the posting
          </Link>
        }
      />
      <div className="mx-auto w-full max-w-3xl space-y-4 px-4 py-8 sm:px-6">
        {total > 0 && <TabLinks label="Applications by status" tabs={chips} />}
        {list.length === 0 ? (
          status ? (
            <p className="text-sm text-muted-foreground">No applications marked &ldquo;{APPLICATION_STATUS[status]}&rdquo; just now.</p>
          ) : (
          <div className="rounded-xl border border-dashed p-6 text-center">
            <p className="font-medium">No applications yet</p>
            <p className="mt-1 text-sm text-muted-foreground">Applications appear here as young people apply.</p>
          </div>
          )
        ) : (
          <ul className="divide-y rounded-xl border bg-card" aria-label="Applications">
            {list.map((a) => (
              <li key={a.id}>
                <Link href={`${base}/applications/${a.id}`} className="flex flex-wrap items-center justify-between gap-2 px-5 py-4 hover:bg-secondary">
                  <div className="min-w-0">
                    <p className="font-medium break-words text-brand-navy">{a.anonymised ? "Anonymised application" : a.name}</p>
                    <p className="text-sm text-muted-foreground">Sent {formatDay(a.submitted_at)}</p>
                  </div>
                  <Badge variant="outline" className={APPLICATION_STATUS_TONE[a.status]}>{APPLICATION_STATUS[a.status]}</Badge>
                </Link>
              </li>
            ))}
          </ul>
        )}
      </div>
    </>
  );
}
