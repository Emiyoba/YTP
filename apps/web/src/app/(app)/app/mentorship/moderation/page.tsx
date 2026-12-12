import type { Metadata } from "next";
import Link from "next/link";
import { Suspense } from "react";

import { WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { FormMessage } from "@/components/forms/form-parts";
import { ModerationNotices } from "@/components/mentorship/mentorship-safety";
import { adminGet } from "@/lib/auth/admin-data";
import { requireUser } from "@/lib/auth/session";
import type { ModerationNotice } from "@/lib/mentorship";

export const metadata: Metadata = { title: "Moderation notices" };

/** The person's mentorship moderation notices and requests for review (M7.9a, M7_9_PLAN T7, T8, D-199), for anyone signed in. */
export default function ModerationNoticesPage() {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <Notices />
    </Suspense>
  );
}

async function Notices() {
  await requireUser({ next: "/app/mentorship/moderation" });
  const result = await adminGet<{ data: ModerationNotice[] }>("/mentorship/moderation");

  return (
    <>
      <WorkspaceHeading title="Moderation notices" intro="YTP moderation decisions about your mentorship activity, with the reasons." />
      <div className="mx-auto w-full max-w-3xl space-y-4 px-4 py-8 sm:px-6">
        {result.status === "ok" ? (
          <ModerationNotices initial={result.data.data} />
        ) : (
          <FormMessage tone="error">Your moderation notices could not be loaded. Try again shortly.</FormMessage>
        )}
        <Link href="/app/mentorship" className="inline-flex min-h-11 items-center text-sm text-primary underline underline-offset-2">
          Back to mentorship
        </Link>
      </div>
    </>
  );
}
