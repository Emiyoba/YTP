import type { Metadata } from "next";
import Link from "next/link";
import { notFound } from "next/navigation";
import { Suspense } from "react";

import { WorkspaceGate, WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { MembersManager } from "@/components/employer/members-manager";
import { OrganisationNav } from "@/components/employer/organisation-nav";
import { FormMessage } from "@/components/forms/form-parts";
import { getMembers, getOrganisation } from "@/lib/employer-data";

export const metadata: Metadata = { title: "Organisation members" };

/** Members and invitations of one organisation (M3.1). */
export default function MembersPage({ params }: PageProps<"/app/employer/organisations/[id]/members">) {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceGate workspace="employer" path="/app/employer">
        {() => <Members params={params} />}
      </WorkspaceGate>
    </Suspense>
  );
}

async function Members({ params }: { params: PageProps<"/app/employer/organisations/[id]/members">["params"] }) {
  const { id } = await params;
  if (!/^[0-9a-f-]{36}$/i.test(id)) notFound();
  const [organisation, members] = await Promise.all([getOrganisation(id), getMembers(id)]);
  if (organisation.status === "not_found") notFound();
  if (organisation.status !== "ok" || members.status !== "ok") {
    return (
      <div className="mx-auto w-full max-w-3xl px-4 py-8 sm:px-6">
        <FormMessage tone="error">The members could not be loaded. Try again shortly.</FormMessage>
      </div>
    );
  }

  return (
    <>
      <WorkspaceHeading
        title={organisation.data.data.name}
        intro={
          <Link href="/app/employer" className="text-primary underline underline-offset-2">
            Back to your organisations
          </Link>
        }
      />
      <div className="mx-auto w-full max-w-3xl px-4 py-8 sm:px-6">
        <OrganisationNav id={id} current="members" />
        <MembersManager organisationId={id} isOwner={organisation.data.data.my_role === "owner"} initial={members.data} />
      </div>
    </>
  );
}
