import type { Metadata } from "next";
import Link from "next/link";
import { Suspense } from "react";

import { AccessDenied, WorkspaceGate, WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { FormMessage } from "@/components/forms/form-parts";
import { AppealsList } from "@/components/moderation/appeals-list";
import { Badge } from "@/components/ui/badge";
import { adminGet, first, formatDate } from "@/lib/auth/admin-data";
import { hasPermission } from "@/lib/auth/routing";
import type { ModerationAppeal, ModerationQueueRow } from "@/lib/auth/types";
import { REASON_LABEL } from "@/lib/moderation";

export const metadata: Metadata = { title: "Opportunity moderation" };

const tabs = [
  { key: "open", label: "Open reports" },
  { key: "appeals", label: "Requests for review" },
  { key: "actioned", label: "Actioned" },
  { key: "dismissed", label: "Dismissed" },
] as const;

/** The opportunity moderation queue (M3.6): reports by target, and requests for review. */
export default function ModerationQueuePage({ searchParams }: PageProps<"/app/admin/opportunity-moderation">) {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceGate workspace="admin" path="/app/admin/opportunity-moderation">
        {(user) => (hasPermission(user, "opportunities.moderate") ? <Queue searchParams={searchParams} /> : <AccessDenied what="opportunity moderation" />)}
      </WorkspaceGate>
    </Suspense>
  );
}

async function Queue({ searchParams }: { searchParams: PageProps<"/app/admin/opportunity-moderation">["searchParams"] }) {
  const requested = first((await searchParams).tab);
  const tab = tabs.some((t) => t.key === requested) ? requested! : "open";

  return (
    <>
      <WorkspaceHeading
        title="Opportunity moderation"
        intro="Act on reports and automatic flags. Postings go live without pre-approval; every action needs a reason the organisation sees, and can be reviewed by another moderator."
      />
      <div className="mx-auto w-full max-w-4xl space-y-6 px-4 py-8 sm:px-6">
        <nav aria-label="Moderation lists" className="flex flex-wrap gap-2 text-sm">
          {tabs.map((t) => (
            <Link
              key={t.key}
              href={`/app/admin/opportunity-moderation?tab=${t.key}`}
              aria-current={t.key === tab ? "page" : undefined}
              className="inline-flex min-h-11 items-center rounded-full border px-4 aria-[current=page]:border-primary aria-[current=page]:text-primary"
            >
              {t.label}
            </Link>
          ))}
        </nav>
        {tab === "appeals" ? <Appeals /> : <Reports status={tab} />}
      </div>
    </>
  );
}

async function Reports({ status }: { status: string }) {
  const result = await adminGet<{ data: ModerationQueueRow[] }>(`/admin/opportunity-moderation/reports?status=${status}`);
  if (result.status !== "ok") return <FormMessage tone="error">The reports could not be loaded. Try again shortly.</FormMessage>;
  if (result.data.data.length === 0) return <p className="text-muted-foreground">Nothing in this list.</p>;

  return (
    <ul className="divide-y rounded-xl border bg-card" aria-label="Reported items">
      {result.data.data.map((r) => {
        const href = `/app/admin/opportunity-moderation/target?organisation=${r.organisation.id}${r.posting ? `&posting=${r.posting.id}` : ""}`;
        return (
          <li key={`${r.organisation.id}-${r.posting?.id ?? "org"}`}>
            <Link href={href} className="flex flex-wrap items-center justify-between gap-2 px-5 py-4 hover:bg-secondary">
              <div className="min-w-0">
                <p className="font-medium break-words text-brand-navy">{r.posting ? r.posting.title : `${r.organisation.name} (organisation)`}</p>
                <p className="text-sm text-muted-foreground">
                  {r.posting && `${r.organisation.name} · `}
                  {r.reasons.map((x) => REASON_LABEL[x] ?? x).join(", ")} · latest {formatDate(r.latest)}
                </p>
              </div>
              <div className="flex flex-wrap gap-1">
                {r.automatic && <Badge variant="outline">Automatic flag</Badge>}
                <Badge>{r.reports} {r.reports === 1 ? "report" : "reports"}</Badge>
              </div>
            </Link>
          </li>
        );
      })}
    </ul>
  );
}

async function Appeals() {
  const result = await adminGet<{ data: ModerationAppeal[] }>("/admin/opportunity-moderation/appeals?status=pending");
  if (result.status !== "ok") return <FormMessage tone="error">The requests could not be loaded. Try again shortly.</FormMessage>;
  if (result.data.data.length === 0) return <p className="text-muted-foreground">No requests for review are waiting.</p>;
  return <AppealsList appeals={result.data.data} />;
}
