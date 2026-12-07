import type { Metadata } from "next";
import Link from "next/link";
import { notFound } from "next/navigation";
import { Suspense } from "react";

import { AccessDenied, WorkspaceGate, WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { InterviewPanel } from "@/components/applications/interviews";
import { ApplicantReviewPanel } from "@/components/employer/applicant-review";
import { FormMessage } from "@/components/forms/form-parts";
import { getApplicant } from "@/lib/employer-data";

export const metadata: Metadata = { title: "Application" };

type Params = PageProps<"/app/employer/organisations/[id]/postings/[postingId]/applications/[applicationId]">;

/** One application for the organisation (M3.5). */
export default function ApplicantPage({ params }: Params) {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceGate workspace="employer" path="/app/employer">
        {() => <Applicant params={params} />}
      </WorkspaceGate>
    </Suspense>
  );
}

async function Applicant({ params }: { params: Params["params"] }) {
  const { id, postingId, applicationId } = await params;
  if (![id, postingId, applicationId].every((v) => /^[0-9a-f-]{36}$/i.test(v))) notFound();
  const result = await getApplicant(id, postingId, applicationId);
  if (result.status === "not_found") notFound();
  if (result.status === "forbidden") return <AccessDenied what="this application" />;
  if (result.status !== "ok") {
    return (
      <div className="mx-auto w-full max-w-3xl px-4 py-8 sm:px-6">
        <FormMessage tone="error">This application could not be loaded. Try again shortly.</FormMessage>
      </div>
    );
  }
  const a = result.data.data;
  const list = `/app/employer/organisations/${id}/postings/${postingId}/applications`;

  return (
    <>
      <WorkspaceHeading
        title={a.anonymised ? "Anonymised application" : (a.profile?.name ?? "Application")}
        intro={
          <Link href={list} className="text-primary underline underline-offset-2">
            Back to the applications
          </Link>
        }
      />
      <div className="mx-auto w-full max-w-3xl space-y-6 px-4 py-8 sm:px-6">
        {!a.anonymised && (
          <InterviewPanel base={`/employer/organisations/${id}/postings/${postingId}/applications/${applicationId}`} status={a.status} interviews={a.interviews} />
        )}
        <ApplicantReviewPanel base={`/employer/organisations/${id}/postings/${postingId}/applications/${applicationId}`} application={a} />
      </div>
    </>
  );
}
