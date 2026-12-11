import type { Metadata } from "next";
import Link from "next/link";
import { notFound } from "next/navigation";
import { Suspense } from "react";

import { WorkspaceGate, WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { OrganisationNav } from "@/components/employer/organisation-nav";
import { FormMessage } from "@/components/forms/form-parts";
import { OrgMentorshipManager } from "@/components/mentorship/org-mentorship-manager";
import { OrgMentorshipRequests } from "@/components/mentorship/org-mentorship-requests";
import { MentorLibrary } from "@/components/mentorship/mentorship-library";
import { ModuleBuilder } from "@/components/mentorship/mentorship-modules";
import { OrgProgrammes } from "@/components/mentorship/mentorship-programmes";
import { ContributionReview, OrgProgrammeDashboard, SupportedProgrammes } from "@/components/mentorship/programme-delivery";
import { adminGet } from "@/lib/auth/admin-data";
import type { ContributionForReview, LibraryMeta, SupportedMeta, SupportedProgramme, Material, MentorshipModule, ModulesMeta, NamedRef, OrgAffiliation, OrgKey, OrgMemberKeys, OrgMentorshipState, OrgRequest, ProgrammeRow, ProgrammesMeta, Topic } from "@/lib/mentorship";

export const metadata: Metadata = { title: "Mentorship" };

/** An organisation's mentorship (M7.3, D-151): mode, permissions, profile and affiliated mentors; M7.6b: its library and modules for content managers; M7.7a: its programmes; M7.7b: running them, the dashboard, supporters and their links. */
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
  const [state, permissions, affiliations, topics, languages, requests, library, modules, programmes, contributions, supported, zone] = await Promise.all([
    adminGet<{ data: OrgMentorshipState }>(base),
    adminGet<{ data: OrgMemberKeys[]; keys: { key: OrgKey; label: string }[] }>(`${base}/permissions`),
    adminGet<{ data: OrgAffiliation[] }>(`${base}/affiliations`),
    adminGet<{ data: Topic[] }>("/mentorship/topics"),
    adminGet<{ data: NamedRef[] }>("/reference/languages"),
    adminGet<{ data: OrgRequest[] }>(`${base}/requests`),
    // M7.6b: only content managers of an organisation that offers mentorship get these (403 otherwise).
    adminGet<{ data: Material[]; meta: LibraryMeta }>(`${base}/library`),
    adminGet<{ data: MentorshipModule[]; meta: ModulesMeta }>(`${base}/modules`),
    // M7.7a: programme managers, coordinators and admins only (403 otherwise).
    adminGet<{ data: ProgrammeRow[]; meta: ProgrammesMeta }>(`${base}/programmes`),
    // M7.7b: content managers; supporting organisations' administrators (403 otherwise).
    adminGet<{ data: ContributionForReview[] }>(`${base}/programme-contributions`),
    adminGet<{ data: SupportedProgramme[]; meta: SupportedMeta }>(`${base}/supported-programmes`),
    adminGet<{ data: { time_zone: string } }>("/me/time-zone"),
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
        {programmes.status === "ok" && (programmes.data.data.length > 0 || programmes.data.meta.can_create) && (
          <OrgProgrammes organisationId={data.organisation.id} initial={programmes.data.data} meta={programmes.data.meta} topics={topics.data.data} timeZone={zone.status === "ok" ? zone.data.data.time_zone : undefined} />
        )}
        {data.your_keys.some((k) => k === "mentorship.programme_manager" || k === "mentorship.reporting" || k === "mentorship.admin") && <OrgProgrammeDashboard organisationId={data.organisation.id} />}
        {contributions.status === "ok" && contributions.data.data.length > 0 && <ContributionReview organisationId={data.organisation.id} initial={contributions.data.data} />}
        {supported.status === "ok" && supported.data.data.length > 0 && (
          <SupportedProgrammes organisationId={data.organisation.id} initial={supported.data.data} meta={supported.data.meta} />
        )}
        {library.status === "ok" && (
          <MentorLibrary initial={library.data.data} meta={library.data.meta} topics={topics.data.data} base={`${base}/library`} organisation={data.organisation.name} />
        )}
        {modules.status === "ok" && (
          <ModuleBuilder initial={modules.data.data} meta={modules.data.meta} base={`${base}/modules`} organisation={data.organisation.name} />
        )}
      </div>
    </>
  );
}
