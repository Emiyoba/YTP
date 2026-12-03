import type { Metadata } from "next";
import Link from "next/link";
import { notFound } from "next/navigation";
import { Suspense } from "react";

import { WorkspaceGate, WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { OrganisationNav } from "@/components/employer/organisation-nav";
import { PostingForm } from "@/components/employer/posting-form";
import { FormMessage } from "@/components/forms/form-parts";
import { getOrganisation } from "@/lib/employer-data";
import { getReference } from "@/lib/talent-data";

export const metadata: Metadata = { title: "New posting" };

/** Create a job or internship posting as a draft (M3.3). */
export default function NewPostingPage({ params }: PageProps<"/app/employer/organisations/[id]/postings/new">) {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceGate workspace="employer" path="/app/employer">
        {() => <NewPosting params={params} />}
      </WorkspaceGate>
    </Suspense>
  );
}

async function NewPosting({ params }: { params: PageProps<"/app/employer/organisations/[id]/postings/new">["params"] }) {
  const { id } = await params;
  if (!/^[0-9a-f-]{36}$/i.test(id)) notFound();
  const [organisation, provinces] = await Promise.all([getOrganisation(id), getReference("provinces")]);
  if (organisation.status === "not_found") notFound();
  if (organisation.status !== "ok") {
    return (
      <div className="mx-auto w-full max-w-3xl px-4 py-8 sm:px-6">
        <FormMessage tone="error">This organisation could not be loaded. Try again shortly.</FormMessage>
      </div>
    );
  }

  return (
    <>
      <WorkspaceHeading
        title="New posting"
        intro={
          <Link href={`/app/employer/organisations/${id}/postings`} className="text-primary underline underline-offset-2">
            Back to {organisation.data.data.name}&apos;s postings
          </Link>
        }
      />
      <div className="mx-auto w-full max-w-3xl px-4 py-8 sm:px-6">
        <OrganisationNav id={id} current="postings" />
        <PostingForm organisationId={id} provinces={provinces.status === "ok" ? provinces.data.data : []} />
      </div>
    </>
  );
}
