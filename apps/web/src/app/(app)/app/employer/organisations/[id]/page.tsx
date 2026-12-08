import type { Metadata } from "next";
import Link from "next/link";
import { notFound } from "next/navigation";
import { Suspense } from "react";

import { WorkspaceGate, WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { OrganisationForm } from "@/components/employer/organisation-form";
import { DeleteOrganisation, OrganisationLogo } from "@/components/employer/organisation-logo";
import { NoticePreferenceForm } from "@/components/employer/notice-preference";
import { OrganisationNav } from "@/components/employer/organisation-nav";
import { VerificationBadge } from "@/components/employer/verification-badge";
import { FormMessage } from "@/components/forms/form-parts";
import { getNoticePreference, getOrganisation } from "@/lib/employer-data";
import { typeLabel } from "@/lib/organisations";
import { getReference } from "@/lib/talent-data";

export const metadata: Metadata = { title: "Organisation" };

/** One organisation's profile (M3.1): owners edit it; recruiters read it. */
export default function OrganisationPage({ params }: PageProps<"/app/employer/organisations/[id]">) {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceGate workspace="employer" path="/app/employer">
        {() => <Profile params={params} />}
      </WorkspaceGate>
    </Suspense>
  );
}

async function Profile({ params }: { params: PageProps<"/app/employer/organisations/[id]">["params"] }) {
  const { id } = await params;
  if (!/^[0-9a-f-]{36}$/i.test(id)) notFound();
  const result = await getOrganisation(id);
  if (result.status === "not_found") notFound();
  if (result.status !== "ok") {
    return (
      <div className="mx-auto w-full max-w-3xl px-4 py-8 sm:px-6">
        <FormMessage tone="error">This organisation could not be loaded. Try again shortly.</FormMessage>
      </div>
    );
  }
  const organisation = result.data.data;
  const isOwner = organisation.my_role === "owner";
  const notice = await getNoticePreference(organisation.id);
  const [industries, provinces] = isOwner ? await Promise.all([getReference("industries"), getReference("provinces")]) : [null, null];

  return (
    <>
      <WorkspaceHeading
        title={organisation.name}
        intro={
          <>
            {typeLabel(organisation.type)} · You are {isOwner ? "an owner" : "a recruiter"}.{" "}
            <Link href="/app/employer" className="text-primary underline underline-offset-2">
              Back to your organisations
            </Link>
          </>
        }
      />
      <div className="mx-auto w-full max-w-3xl space-y-6 px-4 py-8 sm:px-6">
        <OrganisationNav id={organisation.id} current="profile" />
        <p>
          <VerificationBadge verification={organisation.verification} />
        </p>
        {organisation.suspended && (
          <FormMessage tone="error">
            YTP has suspended this organisation. It is hidden from the public, cannot publish and receives no new applications.{" "}
            <Link href={`/app/employer/organisations/${organisation.id}/notices`} className="underline underline-offset-2">
              See the reason and ask for a review
            </Link>
          </FormMessage>
        )}
        {notice.status === "ok" && <NoticePreferenceForm organisationId={organisation.id} initial={notice.data.data} />}
        <OrganisationLogo organisation={organisation} canEdit={isOwner} />
        {isOwner ? (
          <OrganisationForm
            organisation={organisation}
            industries={industries?.status === "ok" ? industries.data.data : []}
            provinces={provinces?.status === "ok" ? provinces.data.data : []}
          />
        ) : (
          <section aria-labelledby="details-heading" className="space-y-2 rounded-xl border bg-card p-5 text-sm">
            <h2 id="details-heading" className="font-semibold text-brand-navy">
              Details
            </h2>
            {organisation.description && <p className="whitespace-pre-line">{organisation.description}</p>}
            <dl className="grid gap-x-4 gap-y-1 sm:grid-cols-[10rem_1fr]">
              <dt className="text-muted-foreground">Industry</dt>
              <dd>{organisation.industry?.name ?? "—"}</dd>
              <dt className="text-muted-foreground">Location</dt>
              <dd>{[organisation.town, organisation.province?.name].filter(Boolean).join(", ") || "—"}</dd>
              <dt className="text-muted-foreground">Website</dt>
              <dd className="break-all">{organisation.website ?? "—"}</dd>
              <dt className="text-muted-foreground">Contact</dt>
              <dd className="break-all">{[organisation.contact_email, organisation.contact_phone].filter(Boolean).join(" · ")}</dd>
            </dl>
            <p className="text-muted-foreground">Only owners can change these details.</p>
          </section>
        )}
        {isOwner && <DeleteOrganisation organisation={organisation} />}
      </div>
    </>
  );
}
