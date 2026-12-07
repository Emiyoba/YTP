import type { Metadata } from "next";
import Link from "next/link";
import { Suspense } from "react";

import { AccessDenied, WorkspaceGate, WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { PostButton } from "@/components/finance/finance-forms";
import { FinanceNav } from "@/components/finance/finance-nav";
import { NoteAction } from "@/components/finance/note-action";
import { FormMessage } from "@/components/forms/form-parts";
import { adminGet, first, formatDate, query } from "@/lib/auth/admin-data";
import { hasPermission } from "@/lib/auth/routing";
import type { SessionUser } from "@/lib/auth/types";
import type { Finding } from "@/lib/finance";
import type { Page } from "@/lib/payments";
import { cn } from "@/lib/utils";

export const metadata: Metadata = { title: "Reconciliation" };

type Findings = { data: Finding[]; meta: Page & { last_run: { started_at: string; finished_at: string | null; trigger: string; open: number; new: number; cleared: number } | null } };

/**
 * Reconciliation findings (M4.6, D-122): what the daily and on-demand checks found. Nothing is repaired
 * here: repairs are refunds or two-person adjustments, then the finding is resolved with a note.
 */
export default function ReconciliationPage({ searchParams }: PageProps<"/app/admin/finance/reconciliation">) {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceGate workspace="admin" path="/app/admin/finance/reconciliation">
        {(user) => (hasPermission(user, "finance.reconcile") ? <List user={user} searchParams={searchParams} /> : <AccessDenied what="reconciliation" />)}
      </WorkspaceGate>
    </Suspense>
  );
}

const TABS = [
  { status: "open", label: "Open" },
  { status: "resolved", label: "Resolved" },
  { status: "cleared", label: "Cleared" },
] as const;

async function List({ user, searchParams }: { user: SessionUser; searchParams: PageProps<"/app/admin/finance/reconciliation">["searchParams"] }) {
  const params = await searchParams;
  const status = TABS.some((t) => t.status === first(params.status)) ? (first(params.status) as Finding["status"]) : "open";
  const result = await adminGet<Findings>(`/admin/finance/reconciliation${query({ status, page: first(params.page) })}`);
  if (result.status === "forbidden") return <AccessDenied what="reconciliation" />;
  const last = result.status === "ok" ? result.data.meta.last_run : null;

  return (
    <>
      <WorkspaceHeading title="Reconciliation" intro="Checks that payments, credits and refunds agree. It runs every day and whenever you run it. It never changes data." />
      <div className="mx-auto w-full max-w-6xl space-y-6 px-4 py-8 sm:px-6">
        <FinanceNav user={user} current="reconciliation" />
        <div className="flex flex-wrap items-start justify-between gap-4 rounded-xl border bg-card p-4">
          <p className="text-sm">
            {last ? (
              <>
                Last run {formatDate(last.started_at)} ({last.trigger === "manual" ? "run by staff" : "daily"}): {last.open} open, {last.new} new, {last.cleared} cleared.
              </>
            ) : (
              "Reconciliation has not run yet."
            )}
          </p>
          <PostButton path="/admin/finance/reconciliation/run" label="Run reconciliation now" doneMessage="Reconciliation finished." />
        </div>

        <nav aria-label="Finding status" className="flex flex-wrap gap-2">
          {TABS.map((t) => (
            <Link
              key={t.status}
              href={`/app/admin/finance/reconciliation${query({ status: t.status === "open" ? undefined : t.status })}`}
              aria-current={t.status === status ? "page" : undefined}
              className={cn("inline-flex min-h-11 items-center rounded-full border px-4 text-sm", t.status === status ? "border-primary bg-secondary font-medium" : "hover:bg-secondary/60")}
            >
              {t.label}
            </Link>
          ))}
        </nav>

        {result.status !== "ok" ? (
          <FormMessage tone="error">Findings could not be loaded.</FormMessage>
        ) : result.data.data.length === 0 ? (
          <p className="text-muted-foreground">{status === "open" ? "No open findings. Payments, credits and refunds agree." : "None."}</p>
        ) : (
          <ul className="space-y-4">
            {result.data.data.map((f) => (
              <li key={f.id} className="grid gap-4 rounded-xl border p-4 lg:grid-cols-[3fr_2fr]">
                <div className="text-sm">
                  <p className="font-medium">{f.description}</p>
                  <p className="mt-1">
                    {f.subject_type === "payment" && /^[0-9a-f-]{36}$/i.test(f.subject_id) ? (
                      <Link href={`/app/admin/finance/payments/${f.subject_id}`} className="font-mono text-primary hover:underline">
                        {f.subject_reference ?? f.subject_id}
                      </Link>
                    ) : (
                      <span className="font-mono">{f.subject_reference ?? f.subject_id}</span>
                    )}
                  </p>
                  {Object.keys(f.details).length > 0 && (
                    <p className="mt-1 break-words text-xs text-muted-foreground">
                      {Object.entries(f.details)
                        .map(([k, v]) => `${k.replaceAll("_", " ")}: ${String(v)}`)
                        .join(" · ")}
                    </p>
                  )}
                  <p className="mt-1 text-xs text-muted-foreground">
                    First found {formatDate(f.first_seen_at)} · last found {formatDate(f.last_seen_at)}
                    {f.closed_at && ` · closed ${formatDate(f.closed_at)}`}
                  </p>
                  {f.resolution_note && <p className="mt-1 break-words">Resolution: {f.resolution_note}</p>}
                </div>
                {f.status === "open" && (
                  <NoteAction
                    path={`/admin/finance/reconciliation/findings/${f.id}/resolve`}
                    title="Resolve"
                    submitLabel="Mark resolved"
                    variant="outline"
                    noteHint="Say what was done (for example the refund or adjustment reference). If it is still found, the next run opens it again."
                    doneMessage="Resolved."
                  />
                )}
              </li>
            ))}
          </ul>
        )}
      </div>
    </>
  );
}
