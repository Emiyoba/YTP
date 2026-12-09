import type { Metadata } from "next";
import Link from "next/link";
import { Suspense } from "react";

import { AccessDenied, WorkspaceGate, WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { EntitlementsNav } from "@/components/entitlements/entitlements-nav";
import { GrantRequestForm } from "@/components/entitlements/staff-forms";
import { FinanceNav } from "@/components/finance/finance-nav";
import { NoteAction } from "@/components/finance/note-action";
import { FormMessage } from "@/components/forms/form-parts";
import { Badge } from "@/components/ui/badge";
import { adminGet, first, query } from "@/lib/auth/admin-data";
import { hasPermission } from "@/lib/auth/routing";
import type { SessionUser } from "@/lib/auth/types";
import { GRANT_STATE_LABEL, SOURCE_LABEL, lastDay, lusakaDate, valueText, type EntitlementsOverview, type StaffGrant } from "@/lib/entitlements";
import { cn } from "@/lib/utils";

export const metadata: Metadata = { title: "Grants" };

type Search = { source?: string; status?: string; q?: string; page?: string };

const SOURCES = [
  { value: undefined, label: "All kinds" },
  { value: "sponsored", label: "Partner programme" },
  { value: "complimentary", label: "Complimentary" },
  { value: "staff_correction", label: "Staff correction" },
] as const;

const STATUSES = [
  { value: undefined, label: "Any state" },
  { value: "current", label: "Current" },
  { value: "requested", label: "Waiting" },
  { value: "ended", label: "Ended or revoked" },
] as const;

/** Every grant, by kind, searchable by organisation or person; revoking with a reason (M5a §1.4). */
export default function GrantsPage({ searchParams }: PageProps<"/app/admin/finance/entitlements/grants">) {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceGate workspace="admin" path="/app/admin/finance/entitlements/grants">
        {(user) => (hasPermission(user, "entitlements.view") ? <Grants user={user} searchParams={searchParams} /> : <AccessDenied what="finance" />)}
      </WorkspaceGate>
    </Suspense>
  );
}

async function Grants({ user, searchParams }: { user: SessionUser; searchParams: Promise<Record<string, string | string[] | undefined>> }) {
  const raw = await searchParams;
  const s: Search = { source: first(raw.source), status: first(raw.status), q: first(raw.q), page: first(raw.page) };
  const [overview, list] = await Promise.all([
    adminGet<{ data: EntitlementsOverview }>("/admin/entitlements"),
    adminGet<{ data: StaffGrant[]; meta: { current_page: number; last_page: number; total: number } }>(`/admin/entitlements/grants${query(s)}`),
  ]);
  if (overview.status === "forbidden") return <AccessDenied what="finance" />;
  const link = (change: Partial<Search>) => `/app/admin/finance/entitlements/grants${query({ ...s, page: undefined, ...change })}`;

  return (
    <>
      <WorkspaceHeading title="Grants" intro="Higher limits held by organisations and people, why, and until when." />
      <div className="mx-auto w-full max-w-6xl space-y-6 px-4 py-8 sm:px-6">
        <FinanceNav user={user} current="allowances" />
        <EntitlementsNav current="grants" />
        {overview.status !== "ok" || list.status !== "ok" ? (
          <FormMessage tone="error">The grants could not be loaded.</FormMessage>
        ) : (
          <>
            <form method="get" action="/app/admin/finance/entitlements/grants" aria-label="Search grants" className="flex flex-wrap items-end gap-2">
              {s.source && <input type="hidden" name="source" value={s.source} />}
              {s.status && <input type="hidden" name="status" value={s.status} />}
              <div className="space-y-1.5">
                <label htmlFor="grant-q" className="text-sm font-medium">
                  Organisation or person
                </label>
                <input id="grant-q" name="q" defaultValue={s.q} maxLength={120} className="h-11 w-64 rounded-md border bg-background px-3 text-sm" />
              </div>
              <button type="submit" className="min-h-11 rounded-md border px-4 text-sm hover:bg-secondary/60">
                Search
              </button>
            </form>
            <div className="flex flex-wrap gap-4">
              {[SOURCES, STATUSES].map((group, i) => (
                <ul key={i} className="flex flex-wrap gap-2" aria-label={i === 0 ? "Kind of grant" : "State"}>
                  {group.map((o) => {
                    const active = (i === 0 ? s.source : s.status) === o.value;
                    return (
                      <li key={o.label}>
                        <Link
                          href={link(i === 0 ? { source: o.value } : { status: o.value })}
                          aria-current={active ? "true" : undefined}
                          className={cn("inline-flex min-h-11 items-center rounded-full border px-3 text-sm", active ? "border-primary bg-primary/10 font-medium" : "hover:bg-secondary/60")}
                        >
                          {o.label}
                        </Link>
                      </li>
                    );
                  })}
                </ul>
              ))}
            </div>
            {list.data.data.length === 0 ? (
              <p className="text-sm text-muted-foreground">No grant matches.</p>
            ) : (
              <ul className="space-y-3">
                {list.data.data.map((g) => (
                  <li key={g.id} className="space-y-2 rounded-xl border p-4 text-sm">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                      <span className="font-medium">
                        {g.holder.name ?? "A deleted account"}: {g.feature_name} {valueText(g.value, g.unit, g.period)}
                      </span>
                      <Badge variant="outline">{GRANT_STATE_LABEL[g.state]}</Badge>
                    </div>
                    <p className="text-muted-foreground">
                      {SOURCE_LABEL[g.source]}
                      {g.agreement ? (
                        <>
                          {" "}
                          (
                          <Link href={`/app/admin/finance/entitlements/agreements/${g.agreement.id}`} className="text-primary underline underline-offset-2">
                            {g.agreement.reference}
                          </Link>
                          )
                        </>
                      ) : null}{" "}
                      · {lusakaDate(g.starts_at)} to {lastDay(g.ends_at)} · requested by {g.requested_by ?? "a former staff member"}
                      {g.decided_by ? `, decided by ${g.decided_by}` : ""}
                    </p>
                    <p className="break-words">{g.reason}</p>
                    {g.revoke_reason && <p className="break-words">Revoked: {g.revoke_reason}</p>}
                    {overview.data.data.you.can_manage && (g.state === "current" || g.state === "not_started") && (
                      <details>
                        <summary className="inline-flex min-h-11 cursor-pointer items-center text-primary">Revoke…</summary>
                        <NoteAction
                          path={`/admin/entitlements/grants/${g.id}/revoke`}
                          title="Revoke this grant"
                          submitLabel="Revoke now"
                          noteLabel="Reason"
                          noteHint="At least 10 characters. The holder is told at once, with this reason; nothing already done is undone."
                          field="reason"
                          variant="destructive"
                          doneMessage="Revoked. The holder has been told."
                        />
                      </details>
                    )}
                  </li>
                ))}
              </ul>
            )}
            {list.data.meta.last_page > 1 && (
              <nav aria-label="Pages" className="flex gap-2">
                {list.data.meta.current_page > 1 && (
                  <Link href={`/app/admin/finance/entitlements/grants${query({ ...s, page: String(list.data.meta.current_page - 1) })}`} className="inline-flex min-h-11 items-center rounded-md border px-3 text-sm">
                    Previous
                  </Link>
                )}
                {list.data.meta.current_page < list.data.meta.last_page && (
                  <Link href={`/app/admin/finance/entitlements/grants${query({ ...s, page: String(list.data.meta.current_page + 1) })}`} className="inline-flex min-h-11 items-center rounded-md border px-3 text-sm">
                    Next
                  </Link>
                )}
              </nav>
            )}
            {overview.data.data.you.can_manage && (
              <section aria-labelledby="new-grant-heading" className="max-w-3xl space-y-3">
                <h2 id="new-grant-heading" className="text-lg font-semibold text-brand-navy">
                  Give an organisation more
                </h2>
                <p className="text-sm text-muted-foreground">For a partner programme, add the organisation to its agreement instead.</p>
                <GrantRequestForm catalogue={overview.data.data.catalogue} />
              </section>
            )}
          </>
        )}
      </div>
    </>
  );
}
