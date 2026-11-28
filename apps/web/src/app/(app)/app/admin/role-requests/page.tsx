import type { Metadata } from "next";
import Link from "next/link";
import { Suspense } from "react";

import { RoleRequestReview } from "@/components/app/role-requests";
import { AccessDenied, WorkspaceGate, WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { FormMessage } from "@/components/forms/form-parts";
import { adminGet, first, query } from "@/lib/auth/admin-data";
import { hasPermission } from "@/lib/auth/routing";
import type { Paginated, RoleRequest } from "@/lib/auth/types";

export const metadata: Metadata = { title: "Role applications" };

const tabs = [
  { status: "pending", label: "Waiting for review" },
  { status: "approved", label: "Approved" },
  { status: "rejected", label: "Rejected" },
] as const;

export default function RoleRequestsPage({ searchParams }: PageProps<"/app/admin/role-requests">) {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceGate workspace="admin" path="/app/admin/role-requests">
        {(user) =>
          hasPermission(user, "role_requests.review") ? (
            <Queue searchParams={searchParams} />
          ) : (
            <AccessDenied what="role applications" />
          )
        }
      </WorkspaceGate>
    </Suspense>
  );
}

async function Queue({ searchParams }: { searchParams: PageProps<"/app/admin/role-requests">["searchParams"] }) {
  const params = await searchParams;
  const status = tabs.some((t) => t.status === first(params.status)) ? first(params.status)! : "pending";
  const result = await adminGet<Paginated<RoleRequest>>(`/admin/role-requests${query({ status, page: first(params.page) })}`);

  if (result.status === "forbidden") return <AccessDenied what="role applications" />;

  return (
    <>
      <WorkspaceHeading
        title="Role applications"
        intro="Employer, Mentor and Training Partner access is granted only when an application is approved here."
      />
      <div className="mx-auto w-full max-w-4xl space-y-6 px-4 py-8 sm:px-6">
        <nav aria-label="Application status" className="flex flex-wrap gap-2 text-sm">
          {tabs.map((t) => (
            <Link
              key={t.status}
              href={`/app/admin/role-requests?status=${t.status}`}
              aria-current={t.status === status ? "page" : undefined}
              className="rounded-full border px-3 py-1 aria-[current=page]:border-primary aria-[current=page]:text-primary"
            >
              {t.label}
            </Link>
          ))}
        </nav>
        {result.status !== "ok" ? (
          <FormMessage tone="error">Applications could not be loaded. Try again shortly.</FormMessage>
        ) : result.data.data.length === 0 ? (
          <p className="text-muted-foreground">No applications in this list.</p>
        ) : (
          <ul className="space-y-4">
            {result.data.data.map((r) => (
              <RoleRequestReview key={r.id} request={r} />
            ))}
          </ul>
        )}
      </div>
    </>
  );
}
