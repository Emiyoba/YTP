import type { Metadata } from "next";
import { Suspense } from "react";

import { ModerationNav, RedactionRequests } from "@/components/app/moderation-admin";
import { Pager, StatusFilter, pageParam } from "@/components/app/moderation-filter";
import { AccessDenied, WorkspaceGate, WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { FormMessage } from "@/components/forms/form-parts";
import { adminGet, first, query } from "@/lib/auth/admin-data";
import { hasPermission } from "@/lib/auth/routing";
import type { Paginated, RedactionRequestView, SessionUser } from "@/lib/auth/types";

export const metadata: Metadata = { title: "Moderation: redaction requests" };

const statuses = [
  { value: "pending", label: "Waiting" },
  { value: "approved", label: "Approved" },
  { value: "rejected", label: "Rejected" },
  { value: "cancelled", label: "Cancelled" },
] as const;

/** Checkpoint 4.3 P7: two-person redaction (D-081). Deciding needs moderation.redaction.approve and is never by the requester. */
export default function RedactionsPage({ searchParams }: PageProps<"/app/admin/moderation/redactions">) {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceGate workspace="admin" path="/app/admin/moderation/redactions">
        {(user) => (hasPermission(user, "content.moderate") ? <Redactions user={user} searchParams={searchParams} /> : <AccessDenied what="moderation" />)}
      </WorkspaceGate>
    </Suspense>
  );
}

async function Redactions({ user, searchParams }: { user: SessionUser; searchParams: PageProps<"/app/admin/moderation/redactions">["searchParams"] }) {
  const params = await searchParams;
  const status = statuses.some((s) => s.value === first(params.status)) ? first(params.status)! : "pending";
  const page = pageParam(first(params.page));
  const result = await adminGet<Paginated<RedactionRequestView>>(`/admin/moderation/redaction-requests${query({ status, page: String(page) })}`);
  if (result.status === "forbidden") return <AccessDenied what="moderation" />;

  return (
    <>
      <WorkspaceHeading
        title="Redaction requests"
        intro="Removing a review's copy of a wording needs two people: a moderator requests it and a different super administrator decides. The user's own entry is never changed."
      />
      <div className="mx-auto w-full max-w-4xl space-y-6 px-4 py-8 sm:px-6">
        <ModerationNav current="/app/admin/moderation/redactions" />
        <StatusFilter base="/app/admin/moderation/redactions" label="Request status" options={statuses} current={status} />
        {result.status !== "ok" ? (
          <FormMessage tone="error">Redaction requests could not be loaded.</FormMessage>
        ) : (
          <>
            <RedactionRequests rows={result.data.data} userId={user.id} canDecide={hasPermission(user, "moderation.redaction.approve")} />
            <Pager base="/app/admin/moderation/redactions" page={result.data.meta.current_page} last={result.data.meta.last_page} extra={{ status }} />
          </>
        )}
      </div>
    </>
  );
}
