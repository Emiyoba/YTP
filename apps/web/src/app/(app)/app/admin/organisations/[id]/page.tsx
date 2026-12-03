import type { Metadata } from "next";
import Link from "next/link";
import { notFound } from "next/navigation";
import { Suspense } from "react";

import { AccessDenied, WorkspaceGate, WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { OrganisationReviewPanel } from "@/components/admin/organisation-review";
import { FormMessage } from "@/components/forms/form-parts";
import { adminGet } from "@/lib/auth/admin-data";
import { hasPermission } from "@/lib/auth/routing";
import type { OrganisationReview } from "@/lib/auth/types";
import { typeLabel } from "@/lib/organisations";

export const metadata: Metadata = { title: "Review organisation" };

/** One organisation in the verification queue (M3.2). */
export default function OrganisationReviewPage({ params }: PageProps<"/app/admin/organisations/[id]">) {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceGate workspace="admin" path="/app/admin/organisations">
        {(user) => (hasPermission(user, "organisations.verify") ? <Review params={params} /> : <AccessDenied what="organisation verification" />)}
      </WorkspaceGate>
    </Suspense>
  );
}

async function Review({ params }: { params: PageProps<"/app/admin/organisations/[id]">["params"] }) {
  const { id } = await params;
  if (!/^[0-9a-f-]{36}$/i.test(id)) notFound();
  const result = await adminGet<{ data: OrganisationReview }>(`/admin/organisations/${encodeURIComponent(id)}`);
  if (result.status === "not_found") notFound();
  if (result.status === "forbidden") return <AccessDenied what="organisation verification" />;
  if (result.status !== "ok") {
    return (
      <div className="mx-auto w-full max-w-4xl px-4 py-8 sm:px-6">
        <FormMessage tone="error">This organisation could not be loaded. Try again shortly.</FormMessage>
      </div>
    );
  }
  const review = result.data.data;

  return (
    <>
      <WorkspaceHeading
        title={review.organisation.name}
        intro={
          <>
            {typeLabel(review.organisation.type)} ·{" "}
            <Link href="/app/admin/organisations" className="text-primary underline underline-offset-2">
              Back to the queue
            </Link>
          </>
        }
      />
      <div className="mx-auto w-full max-w-4xl px-4 py-8 sm:px-6">
        <OrganisationReviewPanel review={review} />
      </div>
    </>
  );
}
