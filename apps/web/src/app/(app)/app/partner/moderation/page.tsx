import type { Metadata } from "next";
import { Suspense } from "react";

import { WorkspaceGate, WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { FormMessage } from "@/components/forms/form-parts";
import { LearningModerationNotices } from "@/components/learning/learning-safety";
import { adminGet } from "@/lib/auth/admin-data";
import type { LearningModerationNotice } from "@/lib/learning-safety";

export const metadata: Metadata = { title: "Moderation notices" };

/** M8.10 (N11): YTP moderation decisions about the trainer's provider record and courses, with one appeal each. */
export default function PartnerModerationPage() {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceGate workspace="partner" path="/app/partner/moderation">
        {() => <Notices />}
      </WorkspaceGate>
    </Suspense>
  );
}

async function Notices() {
  const result = await adminGet<{ data: LearningModerationNotice[] }>("/learning/moderation");
  return (
    <>
      <WorkspaceHeading
        title="Moderation notices"
        intro="Decisions YTP moderators made about your courses or provider record, with the reason. You can ask once for a decision to be reviewed by a different moderator."
      />
      <div className="mx-auto w-full max-w-3xl px-4 py-8 sm:px-6">
        {result.status === "ok" ? (
          <LearningModerationNotices initial={result.data.data} />
        ) : (
          <FormMessage tone="error">The moderation notices could not be loaded. Try again shortly.</FormMessage>
        )}
      </div>
    </>
  );
}
