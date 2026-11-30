import type { Metadata } from "next";
import { Suspense } from "react";

import { IdentityNotices, ModerationNav } from "@/components/app/moderation-admin";
import { Pager, StatusFilter, pageParam } from "@/components/app/moderation-filter";
import { AccessDenied, WorkspaceGate, WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { FormMessage } from "@/components/forms/form-parts";
import { adminGet, first, query } from "@/lib/auth/admin-data";
import { hasPermission } from "@/lib/auth/routing";
import type { IdentityNoticeView, Paginated } from "@/lib/auth/types";

export const metadata: Metadata = { title: "Moderation: identity notices" };

const statuses = [
  { value: "delayed", label: "Delayed" },
  { value: "sent", label: "Sent" },
  { value: "not_deliverable", label: "Not deliverable" },
] as const;

/** Checkpoint 4.3 P7: identity-access notices to users (content.moderate only). No user identity is listed. */
export default function IdentityNoticesPage({ searchParams }: PageProps<"/app/admin/moderation/identity-notices">) {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceGate workspace="admin" path="/app/admin/moderation/identity-notices">
        {(user) => (hasPermission(user, "content.moderate") ? <Notices searchParams={searchParams} /> : <AccessDenied what="moderation" />)}
      </WorkspaceGate>
    </Suspense>
  );
}

async function Notices({ searchParams }: { searchParams: PageProps<"/app/admin/moderation/identity-notices">["searchParams"] }) {
  const params = await searchParams;
  const status = statuses.some((s) => s.value === first(params.status)) ? first(params.status)! : "delayed";
  const page = pageParam(first(params.page));
  const result = await adminGet<Paginated<IdentityNoticeView>>(`/admin/moderation/identity-notices${query({ status, page: String(page) })}`);
  if (result.status === "forbidden") return <AccessDenied what="moderation" />;

  return (
    <>
      <WorkspaceHeading
        title="Identity notices"
        intro="Users are told when their identity was accessed for a review. A notice can be delayed only for a legal or safety reason, and is sent automatically when the delay ends."
      />
      <div className="mx-auto w-full max-w-4xl space-y-6 px-4 py-8 sm:px-6">
        <ModerationNav current="/app/admin/moderation/identity-notices" />
        <StatusFilter base="/app/admin/moderation/identity-notices" label="Notice status" options={statuses} current={status} />
        {result.status !== "ok" ? (
          <FormMessage tone="error">Identity notices could not be loaded.</FormMessage>
        ) : (
          <>
            <IdentityNotices rows={result.data.data} />
            <Pager base="/app/admin/moderation/identity-notices" page={result.data.meta.current_page} last={result.data.meta.last_page} extra={{ status }} />
          </>
        )}
      </div>
    </>
  );
}
