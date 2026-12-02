import type { Metadata } from "next";
import { Suspense } from "react";

import { WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { FormMessage } from "@/components/forms/form-parts";
import { CvsOverview } from "@/components/talent/cvs-overview";
import { requireUser } from "@/lib/auth/session";
import { getCvs } from "@/lib/talent-data";

export const metadata: Metadata = { title: "My CVs" };

/** My CVs (M2 Stage 7, D-094). Access is checked by the talent layout. */
export default function TalentCvsPage() {
  return (
    <>
      <WorkspaceHeading title="My CVs" intro="Create CVs from your profile or upload your own. Saved versions never change on their own." />
      <div className="mx-auto w-full max-w-5xl px-4 py-8 sm:px-6">
        <Suspense fallback={<WorkspaceLoading />}>
          <Cvs />
        </Suspense>
      </div>
    </>
  );
}

async function Cvs() {
  await requireUser({ next: "/app/talent/cvs" });
  const cvs = await getCvs();

  return cvs.status === "ok" ? (
    <CvsOverview initial={cvs.data} />
  ) : (
    <FormMessage tone="error">Your CVs could not be loaded. Try again shortly.</FormMessage>
  );
}
