import type { Metadata } from "next";
import { notFound } from "next/navigation";
import { Suspense } from "react";

import { AccessDenied, WorkspaceGate, WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { CreditRequestForm } from "@/components/finance/finance-forms";
import { FormMessage } from "@/components/forms/form-parts";
import { adminGet, formatDate } from "@/lib/auth/admin-data";
import { hasPermission } from "@/lib/auth/routing";
import type { SessionUser } from "@/lib/auth/types";
import { REQUEST_STATUS, type PersonCredits } from "@/lib/finance";
import { CREDIT_TYPE_LABELS, signedCredits, type CreditType } from "@/lib/payments";
import { cn } from "@/lib/utils";

export const metadata: Metadata = { title: "Credits" };

/** One person's credits for finance staff (M4.6, D-122): balance, history, requests. `credits.view_all`. */
export default function PersonCreditsPage({ params }: PageProps<"/app/admin/finance/people/[id]">) {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceGate workspace="admin" path="/app/admin/finance">
        {(user) => (hasPermission(user, "credits.view_all") ? <Credits user={user} params={params} /> : <AccessDenied what="credit histories" />)}
      </WorkspaceGate>
    </Suspense>
  );
}

async function Credits({ user, params }: { user: SessionUser; params: PageProps<"/app/admin/finance/people/[id]">["params"] }) {
  const { id } = await params;
  if (!/^[0-9a-f-]{36}$/i.test(id)) notFound();
  const result = await adminGet<{ data: PersonCredits }>(`/admin/finance/people/${id}/credits`);
  if (result.status === "not_found") notFound();
  if (result.status === "forbidden") return <AccessDenied what="credit histories" />;
  if (result.status !== "ok") return <FormMessage tone="error">These credits could not be loaded.</FormMessage>;
  const c = result.data.data;
  const kinds = [hasPermission(user, "credits.award") && ("award" as const), hasPermission(user, "credits.adjust") && ("adjustment" as const)].filter(Boolean) as ("award" | "adjustment")[];

  return (
    <>
      <WorkspaceHeading title={`Credits: ${c.person.name}`} intro={c.person.email} />
      <div className="mx-auto grid w-full max-w-6xl gap-6 px-4 py-8 sm:px-6 lg:grid-cols-[2fr_1fr]">
        <div className="space-y-6">
          <p className="text-2xl font-semibold text-brand-navy">
            Balance: {c.balance} {c.balance === 1 ? "credit" : "credits"}
          </p>
          <section aria-labelledby="history-heading" className="space-y-2">
            <h2 id="history-heading" className="text-lg font-semibold text-brand-navy">
              History
            </h2>
            {c.history.length === 0 ? (
              <p className="text-sm text-muted-foreground">No credit movements.</p>
            ) : (
              <div className="overflow-x-auto rounded-xl border">
                <table className="w-full text-left text-sm">
                  <caption className="sr-only">Credit history, newest first</caption>
                  <thead className="bg-secondary/60 text-xs uppercase tracking-wide text-muted-foreground">
                    <tr>
                      <th scope="col" className="px-4 py-3">When (Lusaka)</th>
                      <th scope="col" className="px-4 py-3">Type</th>
                      <th scope="col" className="px-4 py-3">Details</th>
                      <th scope="col" className="px-4 py-3 text-right">Credits</th>
                      <th scope="col" className="px-4 py-3 text-right">Balance after</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y align-top">
                    {c.history.map((e, i) => (
                      <tr key={`${e.journal_id}-${i}`}>
                        <td className="whitespace-nowrap px-4 py-3">{formatDate(e.at)}</td>
                        <td className="px-4 py-3">{CREDIT_TYPE_LABELS[e.type as CreditType] ?? e.type}</td>
                        <td className="max-w-sm break-words px-4 py-3">{e.reason}</td>
                        <td className={cn("px-4 py-3 text-right font-medium tabular-nums", e.amount > 0 ? "text-emerald-800" : "text-red-800")}>{signedCredits(e.amount)}</td>
                        <td className="px-4 py-3 text-right tabular-nums">{e.balance_after}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )}
          </section>
          <section aria-labelledby="requests-heading" className="space-y-2">
            <h2 id="requests-heading" className="text-lg font-semibold text-brand-navy">
              Award and adjustment requests
            </h2>
            {c.requests.length === 0 ? (
              <p className="text-sm text-muted-foreground">None.</p>
            ) : (
              <ul className="divide-y rounded-xl border text-sm">
                {c.requests.map((r) => (
                  <li key={r.id} className="px-4 py-3">
                    <p className="font-medium">
                      {r.kind === "award" ? "Award" : "Adjustment"} {signedCredits(r.credits)} · {REQUEST_STATUS[r.status]}
                    </p>
                    <p className="break-words">{r.note}</p>
                    <p className="text-xs text-muted-foreground">
                      Requested by {r.requested_by ?? "a removed account"} on {formatDate(r.created_at)}
                      {r.decided_by && r.status !== "cancelled" && ` · decided by ${r.decided_by}`}
                    </p>
                  </li>
                ))}
              </ul>
            )}
          </section>
        </div>
        {kinds.length > 0 && (
          <aside aria-label="Actions">
            <CreditRequestForm personId={c.person.id} kinds={kinds} />
          </aside>
        )}
      </div>
    </>
  );
}
