import type { Metadata } from "next";
import { Suspense } from "react";

import { WorkspaceHeading } from "@/components/app/workspace-shell";
import { FormMessage } from "@/components/forms/form-parts";
import { MyLearning } from "@/components/learning/my-learning";
import { adminGet } from "@/lib/auth/admin-data";
import { LearnerCohorts } from "@/components/learning/learner-cohorts";
import { API_CERTIFICATES, type Certificate } from "@/lib/certificates";
import { API_INVITATIONS, API_MY_COHORTS, type CohortInvitation, type MyCohort } from "@/lib/cohorts";
import { API_ENROLMENTS, type EnrolmentSummary } from "@/lib/enrolments";

export const metadata: Metadata = { title: "My learning" };

/** M8.6 (A13): the courses this person takes. First data from the server (D-166). */
async function List() {
  const [result, certificates, invitations, cohorts] = await Promise.all([
    adminGet<{ data: EnrolmentSummary[] }>(API_ENROLMENTS),
    adminGet<{ data: Certificate[] }>(API_CERTIFICATES),
    adminGet<{ data: CohortInvitation[] }>(API_INVITATIONS),
    adminGet<{ data: MyCohort[] }>(API_MY_COHORTS),
  ]);
  if (result.status !== "ok") return <FormMessage tone="error">Your courses could not be loaded. Try again shortly.</FormMessage>;
  // M8.8 (L12): certificates and records; M8.9 (S4): cohort invitations and cohorts. The courses still show if these could not be loaded.
  return (
    <div className="space-y-6">
      <LearnerCohorts invitations={invitations.status === "ok" ? invitations.data.data : []} cohorts={cohorts.status === "ok" ? cohorts.data.data : []} />
      <MyLearning enrolments={result.data.data} certificates={certificates.status === "ok" ? certificates.data.data : []} />
    </div>
  );
}

export default function MyLearningPage() {
  return (
    <>
      <WorkspaceHeading title="My learning" intro="The courses you are taking, have finished or have left. Courses on YTP are free." />
      <div className="mx-auto w-full max-w-3xl px-4 py-8 sm:px-6">
        <Suspense fallback={<p className="text-sm text-muted-foreground">Loading…</p>}>
          <List />
        </Suspense>
      </div>
    </>
  );
}
