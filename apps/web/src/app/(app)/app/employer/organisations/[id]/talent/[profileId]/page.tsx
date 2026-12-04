import type { Metadata } from "next";
import Link from "next/link";
import { notFound } from "next/navigation";
import { Suspense } from "react";

import { WorkspaceGate, WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { OrganisationNav } from "@/components/employer/organisation-nav";
import { TalentProfilePanel } from "@/components/employer/talent-profile";

export const metadata: Metadata = { title: "Talent profile" };

/** One consented profile, opened by a member of a verified organisation (M3.7). The opening is recorded. */
export default function TalentProfilePage({ params }: { params: Promise<{ id: string; profileId: string }> }) {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceGate workspace="employer" path="/app/employer">
        {() => <Profile params={params} />}
      </WorkspaceGate>
    </Suspense>
  );
}

async function Profile({ params }: { params: Promise<{ id: string; profileId: string }> }) {
  const { id, profileId } = await params;
  if (!/^[0-9a-f-]{36}$/i.test(id) || !/^[0-9a-f-]{36}$/i.test(profileId)) notFound();

  return (
    <>
      <WorkspaceHeading
        title="Talent profile"
        intro={
          <Link href={`/app/employer/organisations/${id}/talent`} className="text-primary underline underline-offset-2">
            Back to talent search
          </Link>
        }
      />
      <div className="mx-auto w-full max-w-3xl space-y-4 px-4 py-8 sm:px-6">
        <OrganisationNav id={id} current="talent" />
        <TalentProfilePanel organisationId={id} profileId={profileId} />
      </div>
    </>
  );
}
