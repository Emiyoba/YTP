import type { Metadata } from "next";
import Link from "next/link";
import { notFound } from "next/navigation";
import { Suspense } from "react";

import { WorkspaceGate, WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { OrganisationNav } from "@/components/employer/organisation-nav";
import { FormMessage } from "@/components/forms/form-parts";
import { ModerationNotices } from "@/components/moderation/moderation-notices";
import { adminGet } from "@/lib/auth/admin-data";
import type { ModerationAction } from "@/lib/auth/types";
import { getOrganisation } from "@/lib/employer-data";

export const metadata: Metadata = { title: "YTP notices" };

/** Moderation actions YTP took on the organisation, with reasons and review requests (M3.6). */
export default function NoticesPage({ params }: PageProps<"/app/employer/organisations/[id]/notices">) {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceGate workspace="employer" path="/app/employer">
        {() => <Notices params={params} />}
      </WorkspaceGate>
    </Suspense>
  );
}

async function Notices({ params }: { params: PageProps<"/app/employer/organisations/[id]/notices">["params"] }) {
  const { id } = await params;
  if (!/^[0-9a-f-]{36}$/i.test(id)) notFound();
  const [organisation, notices] = await Promise.all([
    getOrganisation(id),
    adminGet<{ data: ModerationAction[]; suspended: boolean }>(`/employer/organisations/${encodeURIComponent(id)}/moderation`),
  ]);
  if (organisation.status === "not_found") notFound();
  if (organisation.status !== "ok" || notices.status !== "ok") {
    return (
      <div className="mx-auto w-full max-w-3xl px-4 py-8 sm:px-6">
        <FormMessage tone="error">The notices could not be loaded. Try again shortly.</FormMessage>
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
      <div className="mx-auto w-full max-w-3xl space-y-4 px-4 py-8 sm:px-6">
        <OrganisationNav id={id} current="notices" />
        {notices.data.suspended && (
          <FormMessage tone="error">
            Your organisation is suspended by YTP. It is hidden from the public, cannot publish and receives no new applications. See the reason below.
          </FormMessage>
        )}
        <ModerationNotices organisationId={id} notices={notices.data.data} />
      </div>
    </>
  );
}
