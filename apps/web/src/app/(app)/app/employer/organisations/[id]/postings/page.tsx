import type { Metadata } from "next";
import Link from "next/link";
import { notFound } from "next/navigation";
import { Suspense } from "react";

import { WorkspaceGate, WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { OrganisationNav } from "@/components/employer/organisation-nav";
import { FormMessage } from "@/components/forms/form-parts";
import { Badge } from "@/components/ui/badge";
import { buttonVariants } from "@/components/ui/button";
import { getOrganisation, getPostings } from "@/lib/employer-data";
import { formatDay } from "@/lib/organisations";
import { POSTING_STATUS, POSTING_TYPES } from "@/lib/postings";

export const metadata: Metadata = { title: "Postings" };

/** An organisation's job and internship postings (M3.3). */
export default function PostingsPage({ params }: PageProps<"/app/employer/organisations/[id]/postings">) {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceGate workspace="employer" path="/app/employer">
        {() => <Postings params={params} />}
      </WorkspaceGate>
    </Suspense>
  );
}

async function Postings({ params }: { params: PageProps<"/app/employer/organisations/[id]/postings">["params"] }) {
  const { id } = await params;
  if (!/^[0-9a-f-]{36}$/i.test(id)) notFound();
  const [organisation, postings] = await Promise.all([getOrganisation(id), getPostings(id)]);
  if (organisation.status === "not_found") notFound();
  if (organisation.status !== "ok" || postings.status !== "ok") {
    return (
      <div className="mx-auto w-full max-w-3xl px-4 py-8 sm:px-6">
        <FormMessage tone="error">The postings could not be loaded. Try again shortly.</FormMessage>
      </div>
    );
  }
  const list = postings.data.data;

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
      <div className="mx-auto w-full max-w-3xl space-y-4 px-4 py-8 sm:px-6">
        <OrganisationNav id={id} current="postings" />
        <div className="flex flex-wrap items-center justify-between gap-3">
          <h2 className="text-lg font-semibold text-brand-navy">Jobs and internships</h2>
          <Link href={`/app/employer/organisations/${id}/postings/new`} className={buttonVariants({ className: "min-h-11" })}>
            New posting
          </Link>
        </div>
        {!postings.data.can_publish && (
          <FormMessage tone="info">
            Your organisation can prepare drafts now. Publishing opens once it is verified by the YTP team.
          </FormMessage>
        )}
        {list.length === 0 ? (
          <div className="rounded-xl border border-dashed p-6 text-center">
            <p className="font-medium">No postings yet</p>
            <p className="mt-1 text-sm text-muted-foreground">Create a job or internship. You can save it as a draft and publish it later.</p>
          </div>
        ) : (
          <ul className="divide-y rounded-xl border bg-card" aria-label="Postings">
            {list.map((p) => (
              <li key={p.id}>
                <Link href={`/app/employer/organisations/${id}/postings/${p.id}`} className="flex flex-wrap items-center justify-between gap-2 px-5 py-4 hover:bg-secondary">
                  <div className="min-w-0">
                    <p className="font-medium break-words text-brand-navy">{p.title}</p>
                    <p className="text-sm text-muted-foreground">
                      {POSTING_TYPES.find((t) => t.value === p.type)?.label}
                      {p.closing_date && <> · closes {formatDay(p.closing_date)}</>}
                      {p.created_by && <> · by {p.created_by}</>}
                    </p>
                  </div>
                  <Badge variant={p.status === "published" ? "default" : "outline"}>{POSTING_STATUS[p.status]}</Badge>
                </Link>
              </li>
            ))}
          </ul>
        )}
      </div>
    </>
  );
}
