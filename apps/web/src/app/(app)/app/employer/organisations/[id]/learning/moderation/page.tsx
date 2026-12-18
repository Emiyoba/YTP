import type { Metadata } from "next";
import Link from "next/link";
import { notFound } from "next/navigation";
import { Suspense } from "react";

import { WorkspaceGate, WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { FormMessage } from "@/components/forms/form-parts";
import { LearningModerationNotices } from "@/components/learning/learning-safety";
import { adminGet } from "@/lib/auth/admin-data";
import type { LearningModerationNotice } from "@/lib/learning-safety";

export const metadata: Metadata = { title: "Moderation notices" };

type Props = PageProps<"/app/employer/organisations/[id]/learning/moderation">;

/**
 * M8.10 (N11): YTP moderation decisions about the learning providers this person speaks for (as an owner or learning
 * manager), with one appeal each. First data from the server (D-166).
 */
export default function OrganisationModerationPage({ params }: Props) {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceGate workspace="employer" path="/app/employer">
        {() => <Notices params={params} />}
      </WorkspaceGate>
    </Suspense>
  );
}

async function Notices({ params }: Pick<Props, "params">) {
  const { id } = await params;
  if (!/^[0-9a-f-]{36}$/i.test(id)) notFound();
  const result = await adminGet<{ data: LearningModerationNotice[] }>("/learning/moderation");
  return (
    <>
      <WorkspaceHeading
        title="Moderation notices"
        intro={
          <Link href={`/app/employer/organisations/${id}/learning`} className="inline-flex min-h-11 items-center text-primary underline underline-offset-2">
            Back to the organisation&apos;s Learning section
          </Link>
        }
      />
      <div className="mx-auto w-full max-w-3xl space-y-4 px-4 py-8 sm:px-6">
        <p className="text-sm">
          Decisions YTP moderators made about the courses and provider records you look after, with the reason. Any owner or learning manager can ask once for a
          decision to be reviewed by a different moderator.
        </p>
        {result.status === "ok" ? (
          <LearningModerationNotices initial={result.data.data} />
        ) : (
          <FormMessage tone="error">The moderation notices could not be loaded. Try again shortly.</FormMessage>
        )}
      </div>
    </>
  );
}
