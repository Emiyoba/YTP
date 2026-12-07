import type { Metadata } from "next";
import Link from "next/link";
import { Suspense } from "react";

import { AccessDenied, WorkspaceGate, WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { PostButton } from "@/components/finance/finance-forms";
import { FinanceNav } from "@/components/finance/finance-nav";
import { NoteAction } from "@/components/finance/note-action";
import { FormMessage } from "@/components/forms/form-parts";
import { adminGet, formatDate } from "@/lib/auth/admin-data";
import { hasPermission } from "@/lib/auth/routing";
import type { SessionUser } from "@/lib/auth/types";
import { REFUND_LABELS, describePriceRequest, type CreditRequest, type PriceRequest, type Refund } from "@/lib/finance";
import { signedCredits } from "@/lib/payments";

export const metadata: Metadata = { title: "Finance requests" };

/**
 * Open refund, award, adjustment (M4.6, D-122; F7) and price requests (M4.8, D-124). Nobody decides their own request:
 * the decision forms appear only on requests made by someone else, and the API checks again.
 */
export default function FinanceRequestsPage() {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceGate workspace="admin" path="/app/admin/finance/requests">
        {(user) => (hasPermission(user, "payments.view_all") ? <Requests user={user} /> : <AccessDenied what="finance" />)}
      </WorkspaceGate>
    </Suspense>
  );
}

async function Requests({ user }: { user: SessionUser }) {
  const result = await adminGet<{ data: { refunds: Refund[]; credit_requests: CreditRequest[]; price_requests: PriceRequest[] } }>("/admin/finance/requests");
  if (result.status === "forbidden") return <AccessDenied what="finance" />;

  return (
    <>
      <WorkspaceHeading title="Requests to approve" intro="Refunds, awards, adjustments and price changes need a second person. You cannot decide a request you made." />
      <div className="mx-auto w-full max-w-6xl space-y-8 px-4 py-8 sm:px-6">
        <FinanceNav user={user} current="requests" />
        {result.status !== "ok" ? (
          <FormMessage tone="error">Requests could not be loaded.</FormMessage>
        ) : (
          <>
            <section aria-labelledby="refunds-heading" className="space-y-3">
              <h2 id="refunds-heading" className="text-lg font-semibold text-brand-navy">
                Refunds ({result.data.data.refunds.length})
              </h2>
              {result.data.data.refunds.length === 0 ? (
                <p className="text-sm text-muted-foreground">No refunds are waiting.</p>
              ) : (
                <ul className="space-y-4">
                  {result.data.data.refunds.map((r) => (
                    <li key={r.id} className="grid gap-4 rounded-xl border p-4 lg:grid-cols-[1fr_1fr]">
                      <div className="text-sm">
                        <p className="font-medium">
                          <Link href={`/app/admin/finance/payments/${r.payment_id}`} className="font-mono text-primary hover:underline">
                            {r.payment_reference}
                          </Link>{" "}
                          · {r.display_amount} · {REFUND_LABELS[r.reason]}
                        </p>
                        <p className="mt-1 break-words">{r.note}</p>
                        <p className="mt-1 text-xs text-muted-foreground">
                          Requested by {r.requested_by ?? "a removed account"} on {formatDate(r.created_at)}
                        </p>
                      </div>
                      {r.you_can_decide ? (
                        <div className="grid gap-3 sm:grid-cols-2">
                          <NoteAction path={`/admin/finance/refunds/${r.id}/approve`} title="Approve" submitLabel="Approve and refund" doneMessage="Approved and sent to the provider." />
                          <NoteAction path={`/admin/finance/refunds/${r.id}/reject`} title="Reject" submitLabel="Reject" variant="outline" doneMessage="Rejected." />
                        </div>
                      ) : (
                        <p className="text-sm text-muted-foreground">{r.you_requested ? "You made this request, so someone else must decide it." : "You cannot approve requests."}</p>
                      )}
                    </li>
                  ))}
                </ul>
              )}
            </section>

            <section aria-labelledby="credits-heading" className="space-y-3">
              <h2 id="credits-heading" className="text-lg font-semibold text-brand-navy">
                Awards and adjustments ({result.data.data.credit_requests.length})
              </h2>
              {result.data.data.credit_requests.length === 0 ? (
                <p className="text-sm text-muted-foreground">No awards or adjustments are waiting.</p>
              ) : (
                <ul className="space-y-4">
                  {result.data.data.credit_requests.map((r) => (
                    <li key={r.id} className="grid gap-4 rounded-xl border p-4 lg:grid-cols-[1fr_1fr]">
                      <div className="text-sm">
                        <p className="font-medium">
                          {r.kind === "award" ? "Award" : "Adjustment"} {signedCredits(r.credits)} for{" "}
                          {r.person_id && hasPermission(user, "credits.view_all") ? (
                            <Link href={`/app/admin/finance/people/${r.person_id}`} className="text-primary hover:underline">
                              {r.person ?? "a person"}
                            </Link>
                          ) : (
                            (r.person ?? "a removed account")
                          )}
                        </p>
                        <p className="mt-1 break-words">{r.note}</p>
                        {r.related_reference && <p className="mt-1 text-xs">Reference: {r.related_reference}</p>}
                        <p className="mt-1 text-xs text-muted-foreground">
                          Requested by {r.requested_by ?? "a removed account"} on {formatDate(r.created_at)}
                        </p>
                      </div>
                      {r.you_can_decide ? (
                        <div className="grid gap-3 sm:grid-cols-2">
                          <NoteAction path={`/admin/finance/credit-requests/${r.id}/approve`} title="Approve" submitLabel="Approve" doneMessage="Approved. The credits have changed." />
                          <NoteAction path={`/admin/finance/credit-requests/${r.id}/reject`} title="Reject" submitLabel="Reject" variant="outline" doneMessage="Rejected." />
                        </div>
                      ) : r.you_requested ? (
                        <PostButton path={`/admin/finance/credit-requests/${r.id}/cancel`} label="Cancel my request" doneMessage="Request cancelled." />
                      ) : (
                        <p className="text-sm text-muted-foreground">You cannot approve requests.</p>
                      )}
                    </li>
                  ))}
                </ul>
              )}
            </section>

            <section aria-labelledby="prices-heading" className="space-y-3">
              <h2 id="prices-heading" className="text-lg font-semibold text-brand-navy">
                Packages and prices ({result.data.data.price_requests.length})
              </h2>
              {result.data.data.price_requests.length === 0 ? (
                <p className="text-sm text-muted-foreground">No price changes are waiting.</p>
              ) : (
                <ul className="space-y-4">
                  {result.data.data.price_requests.map((r) => (
                    <li key={r.id} className="grid gap-4 rounded-xl border p-4 lg:grid-cols-[1fr_1fr]">
                      <div className="text-sm">
                        <p className="font-medium">
                          {r.kind === "new_package" ? "New package" : `Change to ${r.package?.name ?? "a package"}`}
                          {r.code && <span className="ml-1 font-mono text-xs text-muted-foreground">{r.code}</span>}
                        </p>
                        <ul className="mt-1 list-disc pl-5">
                          {describePriceRequest(r).map((line) => (
                            <li key={line}>{line}</li>
                          ))}
                        </ul>
                        <p className="mt-1 break-words">{r.note}</p>
                        <p className="mt-1 text-xs text-muted-foreground">
                          Requested by {r.requested_by ?? "a removed account"} on {formatDate(r.created_at)}
                        </p>
                      </div>
                      {r.you_can_decide ? (
                        <div className="grid gap-3 sm:grid-cols-2">
                          <NoteAction path={`/admin/finance/price-requests/${r.id}/approve`} title="Approve" submitLabel="Approve" doneMessage="Approved. The change applies now." />
                          <NoteAction path={`/admin/finance/price-requests/${r.id}/reject`} title="Reject" submitLabel="Reject" variant="outline" doneMessage="Rejected." />
                        </div>
                      ) : r.you_requested ? (
                        <PostButton path={`/admin/finance/price-requests/${r.id}/cancel`} label="Cancel my request" doneMessage="Request cancelled." />
                      ) : (
                        <p className="text-sm text-muted-foreground">You cannot approve requests.</p>
                      )}
                    </li>
                  ))}
                </ul>
              )}
            </section>
          </>
        )}
      </div>
    </>
  );
}
