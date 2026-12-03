import type { Metadata } from "next";
import Link from "next/link";
import { notFound } from "next/navigation";
import { Suspense } from "react";

import { WorkspaceGate, WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { OrganisationNav } from "@/components/employer/organisation-nav";
import { VerificationPanel } from "@/components/employer/verification-panel";
import { FormMessage } from "@/components/forms/form-parts";
import { getOrganisation, getVerification } from "@/lib/employer-data";

export const metadata: Metadata = { title: "Organisation verification" };

/** Verification of one organisation (M3.2): status, documents, submission and history. */
export default function VerificationPage({ params }: PageProps<"/app/employer/organisations/[id]/verification">) {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceGate workspace="employer" path="/app/employer">
        {() => <Verification params={params} />}
      </WorkspaceGate>
    </Suspense>
  );
}

async function Verification({ params }: { params: PageProps<"/app/employer/organisations/[id]/verification">["params"] }) {
  const { id } = await params;
  if (!/^[0-9a-f-]{36}$/i.test(id)) notFound();
  const [organisation, verification] = await Promise.all([getOrganisation(id), getVerification(id)]);
  if (organisation.status === "not_found") notFound();
  if (organisation.status !== "ok" || verification.status !== "ok") {
    return (
      <div className="mx-auto w-full max-w-3xl px-4 py-8 sm:px-6">
        <FormMessage tone="error">The verification could not be loaded. Try again shortly.</FormMessage>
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
        <OrganisationNav id={id} current="verification" />
        <VerificationPanel organisationId={id} overview={verification.data.data} isOwner={organisation.data.data.my_role === "owner"} />
      </div>
    </>
  );
}
