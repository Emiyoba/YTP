import type { Metadata } from "next";
import Link from "next/link";
import { notFound } from "next/navigation";
import { Suspense } from "react";

import { AccessDenied, WorkspaceGate, WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { NoteAction } from "@/components/finance/note-action";
import { FormMessage } from "@/components/forms/form-parts";
import { adminGet, formatDate } from "@/lib/auth/admin-data";
import { hasPermission } from "@/lib/auth/routing";
import type { SessionUser } from "@/lib/auth/types";
import { EVENT_LABELS, REFUND_LABELS, REFUND_REASONS, REFUND_STATUS, type StaffPaymentDetail } from "@/lib/finance";
import { STATUS_LABELS } from "@/lib/payments";

export const metadata: Metadata = { title: "Payment" };

/** One payment for finance staff (M4.6, D-122): history, refunds, and refund or reversal actions. */
export default function FinancePaymentPage({ params }: PageProps<"/app/admin/finance/payments/[id]">) {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceGate workspace="admin" path="/app/admin/finance">
        {(user) => (hasPermission(user, "payments.view_all") ? <Detail user={user} params={params} /> : <AccessDenied what="finance" />)}
      </WorkspaceGate>
    </Suspense>
  );
}

async function Detail({ user, params }: { user: SessionUser; params: PageProps<"/app/admin/finance/payments/[id]">["params"] }) {
  const { id } = await params;
  if (!/^[0-9a-f-]{36}$/i.test(id)) notFound();
  const result = await adminGet<{ data: StaffPaymentDetail }>(`/admin/finance/payments/${id}`);
  if (result.status === "not_found") notFound();
  if (result.status === "forbidden") return <AccessDenied what="finance" />;
  if (result.status !== "ok") return <FormMessage tone="error">This payment could not be loaded.</FormMessage>;
  const p = result.data.data;
  const openOrDone = p.refunds.some((r) => ["requested", "pending", "succeeded"].includes(r.status));
  const canRefund = hasPermission(user, "payments.refund") && p.status === "succeeded" && !openOrDone;

  return (
    <>
      <WorkspaceHeading title={`Payment ${p.reference}`} intro={<Link href="/app/admin/finance" className="text-primary hover:underline">Back to payments</Link>} />
      <div className="mx-auto grid w-full max-w-6xl gap-6 px-4 py-8 sm:px-6 lg:grid-cols-[2fr_1fr]">
        <div className="space-y-6">
          <section aria-labelledby="summary-heading" className="rounded-xl border bg-card p-5">
            <h2 id="summary-heading" className="sr-only">
              Summary
            </h2>
            <dl className="grid gap-3 text-sm sm:grid-cols-2">
              <div>
                <dt className="text-muted-foreground">Status</dt>
                <dd className="font-medium">{STATUS_LABELS[p.status]}{p.error_code ? ` (${p.error_code})` : ""}</dd>
              </div>
              <div>
                <dt className="text-muted-foreground">Amount</dt>
                <dd className="font-medium tabular-nums">{p.display_amount}</dd>
              </div>
              <div>
                <dt className="text-muted-foreground">Person</dt>
                <dd>
                  {p.person ? (
                    hasPermission(user, "credits.view_all") ? (
                      <Link href={`/app/admin/finance/people/${p.person.id}`} className="text-primary hover:underline">
                        {p.person.name}
                      </Link>
                    ) : (
                      p.person.name
                    )
                  ) : (
                    "Removed account"
                  )}
                  {p.person && <span className="block text-xs text-muted-foreground">{p.person.email}</span>}
                </dd>
              </div>
              <div>
                <dt className="text-muted-foreground">Bought</dt>
                <dd>
                  {p.details.package_name ?? p.purpose}
                  {p.details.credits ? ` · ${p.details.credits} credits` : ""}
                  {p.details.billing_country ? ` · paying from ${p.details.billing_country}` : ""}
                </dd>
              </div>
              <div>
                <dt className="text-muted-foreground">Provider</dt>
                <dd>
                  {p.provider}
                  <span className="block break-all font-mono text-xs text-muted-foreground">{p.provider_reference ?? "No provider reference"}</span>
                </dd>
              </div>
              {p.flagged_at && (
                <div>
                  <dt className="text-muted-foreground">Flagged</dt>
                  <dd className="font-medium text-red-800">
                    {p.flag_reason} · {formatDate(p.flagged_at)}
                  </dd>
                </div>
              )}
            </dl>
          </section>

          <section aria-labelledby="events-heading" className="space-y-2">
            <h2 id="events-heading" className="text-lg font-semibold text-brand-navy">
              History
            </h2>
            <ol className="divide-y rounded-xl border text-sm">
              {p.events.map((e, i) => (
                <li key={i} className="flex flex-wrap justify-between gap-2 px-4 py-2">
                  <span>
                    <span className="font-medium">{EVENT_LABELS[e.type] ?? e.type}</span>
                    {e.to_status && <span className="text-muted-foreground"> → {STATUS_LABELS[e.to_status]}</span>}
                    {e.by && <span className="text-muted-foreground"> · by {e.by}</span>}
                  </span>
                  <span className="text-muted-foreground">{formatDate(e.at)}</span>
                </li>
              ))}
            </ol>
          </section>

          <section aria-labelledby="refunds-heading" className="space-y-2">
            <h2 id="refunds-heading" className="text-lg font-semibold text-brand-navy">
              Refunds and reversals
            </h2>
            {p.refunds.length === 0 ? (
              <p className="text-sm text-muted-foreground">None.</p>
            ) : (
              <ul className="space-y-3">
                {p.refunds.map((r) => (
                  <li key={r.id} className="rounded-xl border p-4 text-sm">
                    <p className="font-medium">
                      {REFUND_LABELS[r.reason]} · {r.display_amount} · {REFUND_STATUS[r.status]}
                    </p>
                    <p className="mt-1 break-words">{r.note}</p>
                    <p className="mt-1 text-xs text-muted-foreground">
                      Requested by {r.requested_by ?? "a removed account"} on {formatDate(r.created_at)}
                      {r.decided_by && ` · decided by ${r.decided_by}`}
                    </p>
                    {r.status === "succeeded" && (
                      <p className="mt-1 text-xs">
                        Credits taken back: {r.credits_reversed}
                        {r.credits_shortfall > 0 && <span className="font-medium text-red-800"> · already spent (shortfall): {r.credits_shortfall}</span>}
                      </p>
                    )}
                  </li>
                ))}
              </ul>
            )}
            {p.refunds.some((r) => r.status === "requested") && (
              <Link href="/app/admin/finance/requests" className="inline-flex min-h-11 items-center text-sm text-primary hover:underline">
                Go to requests to approve
              </Link>
            )}
          </section>
        </div>

        {canRefund && (
          <aside aria-label="Actions" className="space-y-4">
            <NoteAction
              path={`/admin/finance/payments/${p.id}/refunds`}
              title="Request a refund"
              submitLabel="Request refund"
              choice={{ name: "reason", label: "Reason", options: Object.entries(REFUND_REASONS).map(([value, label]) => ({ value, label })) }}
              noteHint="Refunds are for payment errors only: credits themselves are non-refundable. Another finance staff member must approve it."
              doneMessage="Refund requested. Another finance staff member must approve it."
            />
            <NoteAction
              path={`/admin/finance/payments/${p.id}/reversals`}
              title="Record a bank or provider reversal"
              submitLabel="Record reversal"
              variant="outline"
              noteHint="Only when the bank or provider has already reversed the payment (for example a chargeback). The credits left are taken back; any already spent are recorded as a shortfall."
              doneMessage="Reversal recorded."
            />
          </aside>
        )}
      </div>
    </>
  );
}
