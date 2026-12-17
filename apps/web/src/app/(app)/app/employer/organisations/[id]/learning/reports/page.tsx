import type { Metadata } from "next";
import Link from "next/link";
import { notFound } from "next/navigation";
import { Suspense } from "react";

import { WorkspaceGate, WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { FormMessage } from "@/components/forms/form-parts";
import { CohortReportDownload, CohortReportTables } from "@/components/learning/cohort-reports";
import { adminGet } from "@/lib/auth/admin-data";
import { reportsApi, type CohortReport } from "@/lib/cohorts";

export const metadata: Metadata = { title: "Cohort reports" };

/** M8.9 (S12, S13): counts only, for learning managers and reporting members. First data from the server (D-166). */
export default function CohortReportsPage({ params }: PageProps<"/app/employer/organisations/[id]/learning/reports">) {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceGate workspace="employer" path="/app/employer">
        {() => <Reports params={params} />}
      </WorkspaceGate>
    </Suspense>
  );
}

async function Reports({ params }: Pick<PageProps<"/app/employer/organisations/[id]/learning/reports">, "params">) {
  const { id } = await params;
  if (!/^[0-9a-f-]{36}$/i.test(id)) notFound();
  const result = await adminGet<{ data: CohortReport }>(reportsApi(id));
  if (result.status === "not_found") notFound();

  return (
    <>
      <WorkspaceHeading
        title="Cohort reports"
        intro={
          <Link href={`/app/employer/organisations/${id}/learning`} className="inline-flex min-h-11 items-center text-primary underline underline-offset-2">
            Back to the organisation&apos;s Learning section
          </Link>
        }
      />
      <div className="mx-auto w-full max-w-4xl space-y-6 px-4 py-8 sm:px-6">
        {result.status === "forbidden" ? (
          <FormMessage tone="error">Cohort reports are for the organisation&apos;s learning managers and members with the reporting permission.</FormMessage>
        ) : result.status !== "ok" ? (
          <FormMessage tone="error">The reports could not be loaded. Try again shortly.</FormMessage>
        ) : (
          <>
            <CohortReportTables report={result.data.data} />
            <CohortReportDownload path={`${reportsApi(id)}.csv`} filename="ytp-learning-cohorts.csv" />
          </>
        )}
      </div>
    </>
  );
}
