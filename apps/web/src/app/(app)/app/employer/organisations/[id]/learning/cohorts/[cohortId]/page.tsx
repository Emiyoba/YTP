import type { Metadata } from "next";
import Link from "next/link";
import { notFound } from "next/navigation";
import { Suspense } from "react";

import { WorkspaceGate, WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { FormMessage } from "@/components/forms/form-parts";
import { CohortManager } from "@/components/learning/cohorts";
import { adminGet } from "@/lib/auth/admin-data";
import { cohortsApi, cohortsHref, type CohortDetail, type CohortList } from "@/lib/cohorts";

export const metadata: Metadata = { title: "Cohort" };

/** M8.9: one cohort, for the organisation's learning managers. First data from the server (D-166). */
export default function CohortPage({ params }: PageProps<"/app/employer/organisations/[id]/learning/cohorts/[cohortId]">) {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceGate workspace="employer" path="/app/employer">
        {() => <Cohort params={params} />}
      </WorkspaceGate>
    </Suspense>
  );
}

async function Cohort({ params }: Pick<PageProps<"/app/employer/organisations/[id]/learning/cohorts/[cohortId]">, "params">) {
  const { id, cohortId } = await params;
  if (!/^[0-9a-f-]{36}$/i.test(id) || !/^[0-9a-f-]{36}$/i.test(cohortId)) notFound();
  const [cohort, list] = await Promise.all([adminGet<{ data: CohortDetail }>(`${cohortsApi(id)}/${cohortId}`), adminGet<CohortList>(cohortsApi(id))]);
  if (cohort.status === "not_found") notFound();

  return (
    <>
      <WorkspaceHeading
        title={cohort.status === "ok" ? cohort.data.data.name : "Cohort"}
        intro={
          <Link href={cohortsHref(id)} className="inline-flex min-h-11 items-center text-primary underline underline-offset-2">
            Back to the cohorts
          </Link>
        }
      />
      <div className="mx-auto w-full max-w-3xl px-4 py-8 sm:px-6">
        {cohort.status === "forbidden" ? (
          <FormMessage tone="error">Only the organisation&apos;s learning managers run cohorts.</FormMessage>
        ) : cohort.status !== "ok" || list.status !== "ok" ? (
          <FormMessage tone="error">The cohort could not be loaded. Try again shortly.</FormMessage>
        ) : (
          <CohortManager organisationId={id} initial={cohort.data.data} courses={list.data.courses} agreements={list.data.agreements} />
        )}
      </div>
    </>
  );
}
