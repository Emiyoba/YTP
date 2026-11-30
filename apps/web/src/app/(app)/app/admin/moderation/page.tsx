import type { Metadata } from "next";
import { Suspense } from "react";

import { ModerationNav, RestrictionsManager } from "@/components/app/moderation-admin";
import { Pager, StatusFilter, pageParam } from "@/components/app/moderation-filter";
import { AccessDenied, WorkspaceGate, WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { FormMessage } from "@/components/forms/form-parts";
import { adminGet, first, query } from "@/lib/auth/admin-data";
import { hasPermission } from "@/lib/auth/routing";
import type { ModerationRestriction, Paginated } from "@/lib/auth/types";

export const metadata: Metadata = { title: "Moderation: restrictions" };

const statuses = [
  { value: "active", label: "Active" },
  { value: "lifted", label: "Lifted" },
] as const;

/** Checkpoint 4.3 P7: exact-wording restrictions (content.moderate only). */
export default function RestrictionsPage({ searchParams }: PageProps<"/app/admin/moderation">) {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceGate workspace="admin" path="/app/admin/moderation">
        {(user) => (hasPermission(user, "content.moderate") ? <Restrictions searchParams={searchParams} /> : <AccessDenied what="moderation" />)}
      </WorkspaceGate>
    </Suspense>
  );
}

async function Restrictions({ searchParams }: { searchParams: PageProps<"/app/admin/moderation">["searchParams"] }) {
  const params = await searchParams;
  const status = first(params.status) === "lifted" ? "lifted" : "active";
  const page = pageParam(first(params.page));
  const result = await adminGet<Paginated<ModerationRestriction>>(`/admin/moderation/restrictions${query({ status, page: String(page) })}`);
  if (result.status === "forbidden") return <AccessDenied what="moderation" />;

  return (
    <>
      <WorkspaceHeading
        title="Moderation"
        intro="Restrict exact wordings in custom skills and languages. Restricted entries stay with their owners and are hidden from others. Listings never show who uses a wording."
      />
      <div className="mx-auto w-full max-w-4xl space-y-6 px-4 py-8 sm:px-6">
        <ModerationNav current="/app/admin/moderation" />
        <StatusFilter base="/app/admin/moderation" label="Restriction status" options={statuses} current={status} />
        {result.status !== "ok" ? (
          <FormMessage tone="error">Restrictions could not be loaded.</FormMessage>
        ) : (
          <>
            <RestrictionsManager rows={result.data.data} status={status} />
            <Pager base="/app/admin/moderation" page={result.data.meta.current_page} last={result.data.meta.last_page} extra={{ status }} />
          </>
        )}
      </div>
    </>
  );
}
