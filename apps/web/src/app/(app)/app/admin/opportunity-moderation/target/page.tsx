import type { Metadata } from "next";
import Link from "next/link";
import { notFound } from "next/navigation";
import { Suspense } from "react";

import { AccessDenied, WorkspaceGate, WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { FormMessage } from "@/components/forms/form-parts";
import { ModerationTargetPanel } from "@/components/moderation/moderation-target";
import { adminGet, first, query } from "@/lib/auth/admin-data";
import { hasPermission } from "@/lib/auth/routing";
import type { ModerationTarget } from "@/lib/auth/types";

export const metadata: Metadata = { title: "Reported item" };

/** One reported posting or organisation (M3.6). */
export default function ModerationTargetPage({ searchParams }: PageProps<"/app/admin/opportunity-moderation/target">) {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceGate workspace="admin" path="/app/admin/opportunity-moderation">
        {(user) => (hasPermission(user, "opportunities.moderate") ? <Target searchParams={searchParams} /> : <AccessDenied what="opportunity moderation" />)}
      </WorkspaceGate>
    </Suspense>
  );
}

async function Target({ searchParams }: { searchParams: PageProps<"/app/admin/opportunity-moderation/target">["searchParams"] }) {
  const params = await searchParams;
  const organisation = first(params.organisation);
  const posting = first(params.posting);
  const uuid = /^[0-9a-f-]{36}$/i;
  if (!organisation || !uuid.test(organisation) || (posting && !uuid.test(posting))) notFound();
  const result = await adminGet<{ data: ModerationTarget }>(`/admin/opportunity-moderation/target${query({ organisation_id: organisation, posting_id: posting })}`);
  if (result.status === "not_found") notFound();
  if (result.status !== "ok") {
    return (
      <div className="mx-auto w-full max-w-4xl px-4 py-8 sm:px-6">
        <FormMessage tone="error">This item could not be loaded. Try again shortly.</FormMessage>
      </div>
    );
  }
  const t = result.data.data;

  return (
    <>
      <WorkspaceHeading
        title={t.posting ? t.posting.title : t.organisation.name}
        intro={
          <Link href="/app/admin/opportunity-moderation" className="text-primary underline underline-offset-2">
            Back to the queue
          </Link>
        }
      />
      <div className="mx-auto w-full max-w-4xl px-4 py-8 sm:px-6">
        <ModerationTargetPanel target={t} />
      </div>
    </>
  );
}
