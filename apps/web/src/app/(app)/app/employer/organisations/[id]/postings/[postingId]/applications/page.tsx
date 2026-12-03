import type { Metadata } from "next";
import Link from "next/link";
import { notFound } from "next/navigation";
import { Suspense } from "react";

import { AccessDenied, WorkspaceGate, WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { OrganisationNav } from "@/components/employer/organisation-nav";
import { FormMessage } from "@/components/forms/form-parts";
import { Badge } from "@/components/ui/badge";
import { APPLICATION_STATUS } from "@/lib/applications";
import { getApplicants } from "@/lib/employer-data";
import { formatDay } from "@/lib/organisations";

export const metadata: Metadata = { title: "Applications" };

/** A posting's applications (M3.5): owners for every posting, recruiters for their own. */
export default function ApplicantsPage({ params }: PageProps<"/app/employer/organisations/[id]/postings/[postingId]/applications">) {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceGate workspace="employer" path="/app/employer">
        {() => <Applicants params={params} />}
      </WorkspaceGate>
    </Suspense>
  );
}

async function Applicants({ params }: { params: PageProps<"/app/employer/organisations/[id]/postings/[postingId]/applications">["params"] }) {
  const { id, postingId } = await params;
  if (!/^[0-9a-f-]{36}$/i.test(id) || !/^[0-9a-f-]{36}$/i.test(postingId)) notFound();
  const result = await getApplicants(id, postingId);
  if (result.status === "not_found") notFound();
  if (result.status === "forbidden") return <AccessDenied what="these applications" />;
  if (result.status !== "ok") {
    return (
      <div className="mx-auto w-full max-w-3xl px-4 py-8 sm:px-6">
        <FormMessage tone="error">The applications could not be loaded. Try again shortly.</FormMessage>
      </div>
    );
  }
  const { data: list, posting } = result.data;
  const base = `/app/employer/organisations/${id}/postings/${postingId}`;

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
        <OrganisationNav id={id} current="postings" />
        {list.length === 0 ? (
          <div className="rounded-xl border border-dashed p-6 text-center">
            <p className="font-medium">No applications yet</p>
            <p className="mt-1 text-sm text-muted-foreground">Applications appear here as young people apply.</p>
          </div>
        ) : (
          <ul className="divide-y rounded-xl border bg-card" aria-label="Applications">
            {list.map((a) => (
              <li key={a.id}>
                <Link href={`${base}/applications/${a.id}`} className="flex flex-wrap items-center justify-between gap-2 px-5 py-4 hover:bg-secondary">
                  <div className="min-w-0">
                    <p className="font-medium break-words text-brand-navy">{a.anonymised ? "Anonymised application" : a.name}</p>
                    <p className="text-sm text-muted-foreground">Sent {formatDay(a.submitted_at)}</p>
                  </div>
                  <Badge variant="outline">{APPLICATION_STATUS[a.status]}</Badge>
                </Link>
              </li>
            ))}
          </ul>
        )}
      </div>
    </>
  );
}
