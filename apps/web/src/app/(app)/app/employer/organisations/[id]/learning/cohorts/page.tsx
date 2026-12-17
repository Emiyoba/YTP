import type { Metadata } from "next";
import Link from "next/link";
import { notFound } from "next/navigation";
import { Suspense } from "react";

import { WorkspaceGate, WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { FormMessage } from "@/components/forms/form-parts";
import { CohortsManager } from "@/components/learning/cohorts";
import { adminGet } from "@/lib/auth/admin-data";
import { cohortsApi, reportsHref, type CohortList } from "@/lib/cohorts";

export const metadata: Metadata = { title: "Cohorts" };

/** M8.9 (S1): an organisation's cohorts, for its learning managers. First data from the server (D-166). */
export default function CohortsPage({ params }: PageProps<"/app/employer/organisations/[id]/learning/cohorts">) {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceGate workspace="employer" path="/app/employer">
        {() => <Cohorts params={params} />}
      </WorkspaceGate>
    </Suspense>
  );
}

async function Cohorts({ params }: Pick<PageProps<"/app/employer/organisations/[id]/learning/cohorts">, "params">) {
  const { id } = await params;
  if (!/^[0-9a-f-]{36}$/i.test(id)) notFound();
  const result = await adminGet<CohortList>(cohortsApi(id));
  if (result.status === "not_found") notFound();
  const learning = `/app/employer/organisations/${id}/learning`;

  return (
    <>
      <WorkspaceHeading
        title="Cohorts"
        intro={
          <span className="flex flex-wrap gap-x-4">
            <Link href={learning} className="inline-flex min-h-11 items-center text-primary underline underline-offset-2">
              Back to the organisation&apos;s Learning section
            </Link>
            <Link href={reportsHref(id)} className="inline-flex min-h-11 items-center text-primary underline underline-offset-2">
              Cohort reports
            </Link>
          </span>
        }
      />
      <div className="mx-auto w-full max-w-3xl px-4 py-8 sm:px-6">
        {result.status === "forbidden" ? (
          <FormMessage tone="error">Only the organisation&apos;s learning managers run cohorts.</FormMessage>
        ) : result.status !== "ok" ? (
          <FormMessage tone="error">The cohorts could not be loaded. Try again shortly.</FormMessage>
        ) : (
          <CohortsManager organisationId={id} cohorts={result.data.data} courses={result.data.courses} agreements={result.data.agreements} />
        )}
      </div>
    </>
  );
}
