import type { Metadata } from "next";
import { Suspense } from "react";

import { AccessDenied, WorkspaceGate, WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { FormMessage } from "@/components/forms/form-parts";
import { MentorshipAppeals } from "@/components/mentorship/mentorship-safety";
import { adminGet } from "@/lib/auth/admin-data";
import { hasPermission } from "@/lib/auth/routing";
import type { StaffModeration } from "@/lib/mentorship";

export const metadata: Metadata = { title: "Mentorship moderation" };

/** Requests for review and recent mentorship moderation decisions (M7.9a, T7, T8): `mentorship.moderate`. */
export default function MentorshipModerationPage() {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceGate workspace="admin" path="/app/admin/mentorship/moderation">
        {(user) => (hasPermission(user, "mentorship.moderate") ? <Lists /> : <AccessDenied what="mentorship moderation" />)}
      </WorkspaceGate>
    </Suspense>
  );
}

async function Lists() {
  const result = await adminGet<{ data: StaffModeration }>("/admin/mentorship/moderation");
  if (result.status === "forbidden") return <AccessDenied what="mentorship moderation" />;
  return (
    <>
      <WorkspaceHeading title="Mentorship moderation" intro="Decide requests for review of mentorship decisions, and see recent decisions." />
      <div className="mx-auto w-full max-w-4xl px-4 py-8 sm:px-6">
        {result.status === "ok" ? <MentorshipAppeals initial={result.data.data} /> : <FormMessage tone="error">The lists could not be loaded. Try again shortly.</FormMessage>}
      </div>
    </>
  );
}
