import type { Metadata } from "next";
import { Suspense } from "react";

import { ModerationNav, ReviewQueue } from "@/components/app/moderation-admin";
import { Pager, StatusFilter, pageParam } from "@/components/app/moderation-filter";
import { AccessDenied, WorkspaceGate, WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { FormMessage } from "@/components/forms/form-parts";
import { adminGet, first, query } from "@/lib/auth/admin-data";
import { hasPermission } from "@/lib/auth/routing";
import type { ModerationAppealView, Paginated } from "@/lib/auth/types";

export const metadata: Metadata = { title: "Moderation: review requests" };

const statuses = [
  { value: "pending", label: "Waiting" },
  { value: "upheld", label: "Restriction kept" },
  { value: "exception_granted", label: "Exception granted" },
  { value: "withdrawn", label: "Withdrawn" },
  { value: "superseded", label: "Superseded" },
] as const;

/** Checkpoint 4.3 P7: the pseudonymous review queue (content.moderate only). */
export default function ReviewsPage({ searchParams }: PageProps<"/app/admin/moderation/reviews">) {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceGate workspace="admin" path="/app/admin/moderation/reviews">
        {(user) => (hasPermission(user, "content.moderate") ? <Reviews searchParams={searchParams} /> : <AccessDenied what="moderation" />)}
      </WorkspaceGate>
    </Suspense>
  );
}

async function Reviews({ searchParams }: { searchParams: PageProps<"/app/admin/moderation/reviews">["searchParams"] }) {
  const params = await searchParams;
  const status = statuses.some((s) => s.value === first(params.status)) ? first(params.status)! : "pending";
  const page = pageParam(first(params.page));
  const result = await adminGet<Paginated<ModerationAppealView>>(`/admin/moderation/appeals${query({ status, page: String(page) })}`);
  if (result.status === "forbidden") return <AccessDenied what="moderation" />;

  return (
    <>
      <WorkspaceHeading
        title="Review requests"
        intro="Requests from users to review a restricted entry, oldest first. The queue does not show who made a request. Deciding never lifts the restriction itself."
      />
      <div className="mx-auto w-full max-w-4xl space-y-6 px-4 py-8 sm:px-6">
        <ModerationNav current="/app/admin/moderation/reviews" />
        <StatusFilter base="/app/admin/moderation/reviews" label="Review status" options={statuses} current={status} />
        {result.status !== "ok" ? (
          <FormMessage tone="error">Review requests could not be loaded.</FormMessage>
        ) : (
          <>
            <ReviewQueue rows={result.data.data} />
            <Pager base="/app/admin/moderation/reviews" page={result.data.meta.current_page} last={result.data.meta.last_page} extra={{ status }} />
          </>
        )}
      </div>
    </>
  );
}
