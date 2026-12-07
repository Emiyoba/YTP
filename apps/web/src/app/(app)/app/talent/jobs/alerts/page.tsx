import type { Metadata } from "next";
import Link from "next/link";
import { Suspense } from "react";

import { WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { FormMessage } from "@/components/forms/form-parts";
import { JobAlertsManager } from "@/components/talent/job-alerts-manager";
import { adminGet } from "@/lib/auth/admin-data";
import { requireUser } from "@/lib/auth/session";
import type { SavedSearchList } from "@/lib/auth/types";
import { searchOpportunities } from "@/lib/opportunities";

export const metadata: Metadata = { title: "Job alerts" };

/** Saved searches and job alerts in Jobs & Internships (M3.9.1, D-128). */
export default function JobAlertsPage() {
  return (
    <>
      <WorkspaceHeading
        title="Job alerts"
        intro={
          <Link href="/app/talent/jobs" className="text-primary underline underline-offset-2">
            Back to Jobs &amp; Internships
          </Link>
        }
      />
      <div className="mx-auto w-full max-w-3xl px-4 py-8 sm:px-6">
        <Suspense fallback={<WorkspaceLoading />}>
          <Alerts />
        </Suspense>
      </div>
    </>
  );
}

async function Alerts() {
  await requireUser({ next: "/app/talent/jobs/alerts" });
  const [result, reference] = await Promise.all([adminGet<SavedSearchList>("/me/saved-searches"), searchOpportunities("?page=1")]);
  if (result.status !== "ok") return <FormMessage tone="error">Your saved searches could not be loaded. Try again shortly.</FormMessage>;
  const names = reference.status === "ok" ? reference.data.filters : { provinces: [], industries: [] };
  return <JobAlertsManager initial={result.data} names={names} />;
}
