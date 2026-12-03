import type { Metadata } from "next";
import Link from "next/link";
import { Suspense } from "react";

import { WorkspaceGate, WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { OrganisationForm } from "@/components/employer/organisation-form";
import { getReference } from "@/lib/talent-data";

export const metadata: Metadata = { title: "Create an organisation" };

/** Creating an organisation (M3.1): the creator becomes its owner. */
export default function NewOrganisationPage() {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceGate workspace="employer" path="/app/employer/organisations/new">
        {(user) => (
          <>
            <WorkspaceHeading
              title="Create an organisation"
              intro={
                <>
                  You become its owner and can invite colleagues.{" "}
                  <Link href="/app/employer" className="text-primary underline underline-offset-2">
                    Back to your organisations
                  </Link>
                </>
              }
            />
            <div className="mx-auto w-full max-w-3xl px-4 py-8 sm:px-6">
              <Form email={user.email} />
            </div>
          </>
        )}
      </WorkspaceGate>
    </Suspense>
  );
}

async function Form({ email }: { email: string }) {
  const [industries, provinces] = await Promise.all([getReference("industries"), getReference("provinces")]);
  return (
    <OrganisationForm
      industries={industries.status === "ok" ? industries.data.data : []}
      provinces={provinces.status === "ok" ? provinces.data.data : []}
      defaultEmail={email}
    />
  );
}
