import type { Metadata } from "next";
import Link from "next/link";
import { notFound } from "next/navigation";
import { Suspense } from "react";

import { WorkspaceGate, WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { OrganisationNav } from "@/components/employer/organisation-nav";
import { FormMessage } from "@/components/forms/form-parts";
import { OrgMentorshipManager } from "@/components/mentorship/org-mentorship-manager";
import { OrgMentorshipRequests } from "@/components/mentorship/org-mentorship-requests";
import { adminGet } from "@/lib/auth/admin-data";
import type { NamedRef, OrgAffiliation, OrgKey, OrgMemberKeys, OrgMentorshipState, OrgRequest, Topic } from "@/lib/mentorship";

export const metadata: Metadata = { title: "Mentorship" };

/** An organisation's mentorship (M7.3, D-151): mode, permissions, profile and affiliated mentors. */
export default function OrganisationMentorshipPage({ params }: PageProps<"/app/employer/organisations/[id]/mentorship">) {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceGate workspace="employer" path="/app/employer">
        {() => <Mentorship params={params} />}
      </WorkspaceGate>
    </Suspense>
  );
}

async function Mentorship({ params }: { params: PageProps<"/app/employer/organisations/[id]/mentorship">["params"] }) {
  const { id } = await params;
  if (!/^[0-9a-f-]{36}$/i.test(id)) notFound();
  const base = `/employer/organisations/${encodeURIComponent(id)}/mentorship`;
  const [state, permissions, affiliations, topics, languages, requests] = await Promise.all([
    adminGet<{ data: OrgMentorshipState }>(base),
    adminGet<{ data: OrgMemberKeys[]; keys: { key: OrgKey; label: string }[] }>(`${base}/permissions`),
    adminGet<{ data: OrgAffiliation[] }>(`${base}/affiliations`),
    adminGet<{ data: Topic[] }>("/mentorship/topics"),
    adminGet<{ data: NamedRef[] }>("/reference/languages"),
    adminGet<{ data: OrgRequest[] }>(`${base}/requests`),
  ]);
  if (state.status === "not_found") notFound();
  if (state.status !== "ok" || permissions.status !== "ok" || topics.status !== "ok" || languages.status !== "ok") {
    return (
      <div className="mx-auto w-full max-w-3xl px-4 py-8 sm:px-6">
        <FormMessage tone="error">The organisation&apos;s mentorship could not be loaded. Try again shortly.</FormMessage>
      </div>
    );
  }
  const data = state.data.data;

  return (
    <>
      <WorkspaceHeading
        title={data.organisation.name}
        intro={
          <Link href="/app/employer" className="text-primary underline underline-offset-2">
            Back to your organisations
          </Link>
        }
      />
      <div className="mx-auto w-full max-w-3xl space-y-6 px-4 py-8 sm:px-6">
        <OrganisationNav id={id} current="mentorship" />
        <OrgMentorshipManager
          initial={data}
          members={permissions.data.data}
          keyLabels={permissions.data.keys}
          affiliations={affiliations.status === "ok" ? affiliations.data.data : null}
          topics={topics.data.data}
          languages={languages.data.data}
        />
        {data.organisation.mode === "offers" && requests.status === "ok" && <OrgMentorshipRequests organisationId={data.organisation.id} initial={requests.data.data} />}
      </div>
    </>
  );
}
