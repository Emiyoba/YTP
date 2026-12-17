import type { Metadata } from "next";
import Link from "next/link";
import { Suspense } from "react";

import { WorkspaceHeading } from "@/components/app/workspace-shell";
import { FormMessage } from "@/components/forms/form-parts";
import { JoinCohort } from "@/components/learning/learner-cohorts";
import { adminGet } from "@/lib/auth/admin-data";
import { API_MY_COHORTS, type CohortLink } from "@/lib/cohorts";

export const metadata: Metadata = { title: "Join a cohort" };

/** M8.9 (S5): the cohort behind a link, shown before joining. First data from the server (D-166). */
async function Join({ params }: Pick<PageProps<"/app/learning/join/[code]">, "params">) {
  const { code } = await params;
  const result = /^[2-9A-HJ-NP-Za-km-z]{24}$/.test(code) ? await adminGet<{ data: CohortLink }>(`${API_MY_COHORTS}/join/${code}`) : ({ status: "not_found" } as const);
  if (result.status !== "ok") {
    return (
      <div className="space-y-4">
        <FormMessage tone="error">
          {result.status === "not_found" ? "This cohort link doesn't work. Ask the organisation for a new one." : "The cohort could not be loaded. Try again shortly."}
        </FormMessage>
        <Link href="/app/learning" className="inline-flex min-h-11 items-center text-primary underline underline-offset-2">
          Browse the Learning Centre
        </Link>
      </div>
    );
  }
  return <JoinCohort code={code} cohort={result.data.data.cohort} joined={result.data.data.joined} />;
}

export default function JoinCohortPage({ params }: PageProps<"/app/learning/join/[code]">) {
  return (
    <>
      <WorkspaceHeading title="Join a cohort" intro="An organisation shared this link so you can take some courses with a group. Courses on YTP are free." />
      <div className="mx-auto w-full max-w-3xl px-4 py-8 sm:px-6">
        <Suspense fallback={<p className="text-sm text-muted-foreground">Loading…</p>}>
          <Join params={params} />
        </Suspense>
      </div>
    </>
  );
}
