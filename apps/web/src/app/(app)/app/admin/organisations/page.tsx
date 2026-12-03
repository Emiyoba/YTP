import type { Metadata } from "next";
import Link from "next/link";
import { Suspense } from "react";

import { AccessDenied, WorkspaceGate, WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { FormMessage } from "@/components/forms/form-parts";
import { adminGet, first, formatDate, query } from "@/lib/auth/admin-data";
import { hasPermission } from "@/lib/auth/routing";
import type { ReviewQueueItem } from "@/lib/auth/types";
import { VERIFICATION_LABELS, typeLabel } from "@/lib/organisations";

export const metadata: Metadata = { title: "Organisation verification" };

const tabs = [
  { status: "pending", label: "Waiting for review" },
  { status: "verified", label: "Verified" },
  { status: "changes_requested", label: "Changes requested" },
  { status: "rejected", label: "Rejected" },
  { status: "expired", label: "Expired" },
] as const;

type Queue = { data: ReviewQueueItem[]; meta: { current_page: number; last_page: number; total: number } };

/** The organisation verification queue (M3.2): staff holding `organisations.verify`. */
export default function OrganisationQueuePage({ searchParams }: PageProps<"/app/admin/organisations">) {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceGate workspace="admin" path="/app/admin/organisations">
        {(user) =>
          hasPermission(user, "organisations.verify") ? <QueueList searchParams={searchParams} /> : <AccessDenied what="organisation verification" />
        }
      </WorkspaceGate>
    </Suspense>
  );
}

async function QueueList({ searchParams }: { searchParams: PageProps<"/app/admin/organisations">["searchParams"] }) {
  const params = await searchParams;
  const status = tabs.some((t) => t.status === first(params.status)) ? first(params.status)! : "pending";
  const page = first(params.page);
  const result = await adminGet<Queue>(`/admin/organisations${query({ status, page })}`);
  if (result.status === "forbidden") return <AccessDenied what="organisation verification" />;

  return (
    <>
      <WorkspaceHeading
        title="Organisation verification"
        intro="Check each organisation's documents against the checklist for its type. Verification lets an organisation publish; it is separate from approving a person's Employer role."
      />
      <div className="mx-auto w-full max-w-4xl space-y-6 px-4 py-8 sm:px-6">
        <nav aria-label="Verification status" className="flex flex-wrap gap-2 text-sm">
          {tabs.map((t) => (
            <Link
              key={t.status}
              href={`/app/admin/organisations?status=${t.status}`}
              aria-current={t.status === status ? "page" : undefined}
              className="inline-flex min-h-11 items-center rounded-full border px-4 aria-[current=page]:border-primary aria-[current=page]:text-primary"
            >
              {t.label}
            </Link>
          ))}
        </nav>
        {result.status !== "ok" ? (
          <FormMessage tone="error">The queue could not be loaded. Try again shortly.</FormMessage>
        ) : result.data.data.length === 0 ? (
          <p className="text-muted-foreground">No organisations in this list.</p>
        ) : (
          <>
            <ul className="divide-y rounded-xl border bg-card" aria-label="Organisations">
              {result.data.data.map((o) => (
                <li key={o.id}>
                  <Link href={`/app/admin/organisations/${o.id}`} className="flex flex-wrap items-center justify-between gap-2 px-5 py-4 hover:bg-secondary">
                    <div className="min-w-0">
                      <p className="font-medium break-words text-brand-navy">{o.name}</p>
                      <p className="text-sm text-muted-foreground">
                        {typeLabel(o.type)} · {o.owners_count} {o.owners_count === 1 ? "owner" : "owners"}
                        {o.submitted_at && <> · submitted {formatDate(o.submitted_at)}</>}
                      </p>
                    </div>
                    <span className="text-sm">{VERIFICATION_LABELS[o.verification_status]}</span>
                  </Link>
                </li>
              ))}
            </ul>
            {result.data.meta.last_page > 1 && (
              <nav aria-label="Pages" className="flex gap-3 text-sm">
                {result.data.meta.current_page > 1 && (
                  <Link className="inline-flex min-h-11 items-center underline" href={`/app/admin/organisations?status=${status}&page=${result.data.meta.current_page - 1}`}>
                    Previous page
                  </Link>
                )}
                {result.data.meta.current_page < result.data.meta.last_page && (
                  <Link className="inline-flex min-h-11 items-center underline" href={`/app/admin/organisations?status=${status}&page=${result.data.meta.current_page + 1}`}>
                    Next page
                  </Link>
                )}
              </nav>
            )}
          </>
        )}
      </div>
    </>
  );
}
