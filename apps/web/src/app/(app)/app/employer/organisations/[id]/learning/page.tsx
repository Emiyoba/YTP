import type { Metadata } from "next";
import Link from "next/link";
import { notFound } from "next/navigation";
import { Suspense } from "react";

import { WorkspaceGate, WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { FormMessage } from "@/components/forms/form-parts";
import { OrgLearning } from "@/components/learning/org-learning";
import { adminGet } from "@/lib/auth/admin-data";
import { cohortsHref, reportsHref } from "@/lib/cohorts";
import type { LearningKey, LearningMemberKeys, OrgLearningState } from "@/lib/learning";

export const metadata: Metadata = { title: "Learning" };

/** An organisation's learning (M8.2 §11.2): provider request and status, and the members' learning permissions. */
export default function OrganisationLearningPage({ params }: PageProps<"/app/employer/organisations/[id]/learning">) {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceGate workspace="employer" path="/app/employer">
        {() => <Learning params={params} />}
      </WorkspaceGate>
    </Suspense>
  );
}

async function Learning({ params }: { params: PageProps<"/app/employer/organisations/[id]/learning">["params"] }) {
  const { id } = await params;
  if (!/^[0-9a-f-]{36}$/i.test(id)) notFound();
  const base = `/employer/organisations/${encodeURIComponent(id)}/learning`;
  const [state, keys] = await Promise.all([
    adminGet<{ data: OrgLearningState }>(base),
    adminGet<{ data: LearningMemberKeys[]; keys: { key: LearningKey; label: string }[] }>(`${base}/keys`),
  ]);
  if (state.status === "not_found") notFound();
  if (state.status !== "ok" || keys.status !== "ok") {
    return (
      <div className="mx-auto w-full max-w-3xl px-4 py-8 sm:px-6">
        <FormMessage tone="error">The organisation&apos;s learning could not be loaded. Try again shortly.</FormMessage>
      </div>
    );
  }
  const data = state.data.data;

  return (
    <>
      <WorkspaceHeading
        title={`Learning: ${data.organisation.name}`}
        intro={
          <Link href={`/app/employer/organisations/${data.organisation.id}`} className="text-primary underline underline-offset-2">
            Back to the organisation overview
          </Link>
        }
      />
      <div className="mx-auto w-full max-w-3xl px-4 py-8 sm:px-6">
        <OrgLearning initial={data} members={keys.data.data} keyLabels={keys.data.keys} />
        {data.provider?.status === "approved" && (
          <p className="mt-6">
            <Link href={`/app/employer/organisations/${data.organisation.id}/learning/courses`} className="inline-flex min-h-11 items-center font-medium text-primary underline underline-offset-2">
              Open the organisation&apos;s courses
            </Link>
          </p>
        )}
        {/* M8.9 (S1, S12): cohorts for learning managers; counts for them and reporting members. */}
        {(data.your_keys.includes("learning.manager") || data.your_keys.includes("learning.reporting")) && data.provider && (
          <p className="mt-2 flex flex-wrap gap-x-6">
            {data.your_keys.includes("learning.manager") && data.provider.status === "approved" && (
              <Link href={cohortsHref(data.organisation.id)} className="inline-flex min-h-11 items-center font-medium text-primary underline underline-offset-2">
                Run cohorts
              </Link>
            )}
            <Link href={reportsHref(data.organisation.id)} className="inline-flex min-h-11 items-center font-medium text-primary underline underline-offset-2">
              Cohort reports
            </Link>
          </p>
        )}
        {/* M8.10 (N11): YTP moderation decisions, for the owners and learning managers who are told of them. */}
        {data.provider && (data.you_are_owner || data.your_keys.includes("learning.manager")) && (
          <p className="mt-2">
            <Link href={`/app/employer/organisations/${data.organisation.id}/learning/moderation`} className="inline-flex min-h-11 items-center font-medium text-primary underline underline-offset-2">
              Moderation notices
            </Link>
          </p>
        )}
      </div>
    </>
  );
}
