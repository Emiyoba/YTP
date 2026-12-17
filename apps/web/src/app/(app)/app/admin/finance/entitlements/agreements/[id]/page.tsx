import type { Metadata } from "next";
import { notFound } from "next/navigation";
import { Suspense } from "react";

import { AccessDenied, WorkspaceGate, WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { EntitlementsNav } from "@/components/entitlements/entitlements-nav";
import { AddOrganisationsForm, PostButton } from "@/components/entitlements/staff-forms";
import { FinanceNav } from "@/components/finance/finance-nav";
import { NoteAction } from "@/components/finance/note-action";
import { FormMessage } from "@/components/forms/form-parts";
import { CohortReportDownload, CohortReportTables } from "@/components/learning/cohort-reports";
import { Badge } from "@/components/ui/badge";
import { adminGet, first } from "@/lib/auth/admin-data";
import { hasPermission } from "@/lib/auth/routing";
import type { SessionUser } from "@/lib/auth/types";
import type { AgreementReport } from "@/lib/cohorts";
import { AGREEMENT_STATUS_LABEL, lastDay, lusakaDate, valueText, type EntitlementsOverview, type StaffAgreementDetail, type StaffRequest } from "@/lib/entitlements";

export const metadata: Metadata = { title: "Partner agreement" };

/** One agreement: approve or reject it, add and remove organisations, ask to cancel it and confirm (M5a §1.2). */
export default function AgreementPage({ params, searchParams }: PageProps<"/app/admin/finance/entitlements/agreements/[id]">) {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceGate workspace="admin" path="/app/admin/finance/entitlements/agreements">
        {(user) => (hasPermission(user, "entitlements.view") ? <Agreement user={user} params={params} searchParams={searchParams} /> : <AccessDenied what="finance" />)}
      </WorkspaceGate>
    </Suspense>
  );
}

async function Agreement({
  user,
  params,
  searchParams,
}: {
  user: SessionUser;
  params: Promise<{ id: string }>;
  searchParams: Promise<Record<string, string | string[] | undefined>>;
}) {
  const { id } = await params;
  if (!/^[0-9a-f-]{36}$/i.test(id)) notFound();
  const requestId = first((await searchParams).request);
  const [overview, result, requests, learning] = await Promise.all([
    adminGet<{ data: EntitlementsOverview }>("/admin/entitlements"),
    adminGet<{ data: StaffAgreementDetail }>(`/admin/entitlements/agreements/${encodeURIComponent(id)}`),
    requestId ? adminGet<{ data: StaffRequest[] }>("/admin/entitlements/requests?status=open") : Promise.resolve(null),
    // M8.9 (X27): sponsored learning under this agreement, as counts only.
    adminGet<{ data: AgreementReport }>(`/admin/entitlements/agreements/${encodeURIComponent(id)}/learning`),
  ]);
  if (result.status === "not_found") notFound();
  if (overview.status === "forbidden" || result.status === "forbidden") return <AccessDenied what="finance" />;
  if (overview.status !== "ok" || result.status !== "ok") {
    return (
      <div className="mx-auto w-full max-w-3xl px-4 py-8 sm:px-6">
        <FormMessage tone="error">The agreement could not be loaded.</FormMessage>
      </div>
    );
  }
  const a = result.data.data;
  const you = overview.data.data.you;
  const answering = requestId && requests?.status === "ok" ? requests.data.data.find((r) => r.id === requestId) : undefined;
  const accepts = a.status === "approved" && !a.ended && !a.cancellation;

  return (
    <>
      <WorkspaceHeading title={`${a.reference}: ${a.partner_name}`} intro={`${lusakaDate(a.starts_at)} to ${lastDay(a.ends_at)}`} />
      <div className="mx-auto w-full max-w-4xl space-y-6 px-4 py-8 sm:px-6">
        <FinanceNav user={user} current="allowances" />
        <EntitlementsNav current="agreements" />
        <section aria-labelledby="terms-heading" className="space-y-2 rounded-xl border p-4 text-sm">
          <div className="flex flex-wrap items-center justify-between gap-2">
            <h2 id="terms-heading" className="text-lg font-semibold text-brand-navy">
              What it covers
            </h2>
            <Badge variant="outline">{a.status === "approved" && a.ended ? "Ended" : AGREEMENT_STATUS_LABEL[a.status]}</Badge>
          </div>
          <ul className="list-disc pl-5">
            {a.terms.map((t) => (
              <li key={t.feature}>
                {t.name}: {valueText(t.value, t.unit, t.period)}
              </li>
            ))}
          </ul>
          <p>
            {a.organisations_covered} of at most {a.max_organisations} organisations covered now.
          </p>
          <p className="break-words">{a.notes}</p>
          {(a.contact_name || a.contact_email) && (
            <p className="text-muted-foreground">
              Partner contact (staff only): {[a.contact_name, a.contact_email].filter(Boolean).join(", ")}
            </p>
          )}
          <p className="text-muted-foreground">
            Requested by {a.requested_by ?? "a former staff member"}
            {a.decided_by ? `; ${a.status === "withdrawn" ? "withdrawn" : "decided"} by ${a.decided_by}` : ""}
            {a.decision_note ? `: ${a.decision_note}` : ""}
          </p>
        </section>

        {a.status === "requested" &&
          (a.requested_by_id === you.id ? (
            <PostButton path={`/admin/entitlements/agreements/${a.id}/withdraw`} label="Withdraw my request" done="Withdrawn." />
          ) : you.can_approve ? (
            <div className="grid gap-3 sm:grid-cols-2">
              <NoteAction path={`/admin/entitlements/agreements/${a.id}/approve`} title="Approve the agreement" submitLabel="Approve" doneMessage="Approved. Organisations can now be added." />
              <NoteAction path={`/admin/entitlements/agreements/${a.id}/reject`} title="Reject the agreement" submitLabel="Reject" variant="outline" doneMessage="Rejected." />
            </div>
          ) : (
            <p className="text-sm">Waiting for a finance staff member who can approve.</p>
          ))}

        {a.cancellation && a.status === "approved" && (
          <section aria-labelledby="cancel-heading" className="space-y-3 rounded-xl border border-red-300 p-4 text-sm">
            <h2 id="cancel-heading" className="font-semibold">
              Cancellation asked
            </h2>
            <p>
              {a.cancellation.requested_by ?? "A former staff member"} asked on {a.cancellation.requested_at ? lusakaDate(a.cancellation.requested_at) : ""}: {a.cancellation.reason}
            </p>
            <p>Confirming ends every grant under it at once, and each organisation is told.</p>
            <div className="flex flex-wrap gap-3">
              {you.can_approve && a.cancellation.requested_by_id !== you.id && (
                <PostButton path={`/admin/entitlements/agreements/${a.id}/cancellation/confirm`} label="Confirm the cancellation" done="Cancelled." variant="destructive" />
              )}
              {you.can_manage && (
                <PostButton
                  path={`/admin/entitlements/agreements/${a.id}/cancellation/turn-down`}
                  label={a.cancellation.requested_by_id === you.id ? "Withdraw the cancellation" : "Turn down the cancellation"}
                  done="The agreement continues."
                />
              )}
            </div>
          </section>
        )}

        {accepts && you.can_manage && (
          <AddOrganisationsForm
            agreementId={a.id}
            answering={
              answering
                ? { requestId: answering.id, organisation: { id: answering.organisation.id, name: answering.organisation.name ?? "", verification_status: "", suspended: false, invitations: answering.current?.value ?? 0 } }
                : undefined
            }
          />
        )}

        <section aria-labelledby="orgs-heading" className="space-y-3">
          <h2 id="orgs-heading" className="text-lg font-semibold text-brand-navy">
            Organisations
          </h2>
          {a.organisations.length === 0 ? (
            <p className="text-sm text-muted-foreground">No organisation has been added yet.</p>
          ) : (
            <ul className="space-y-3">
              {a.organisations.map((o) => (
                <li key={o.id} className="space-y-2 rounded-xl border p-4 text-sm">
                  <div className="flex flex-wrap items-center justify-between gap-2">
                    <span className="font-medium">{o.name ?? "A deleted organisation"}</span>
                    <Badge variant="outline">{o.current ? "Covered" : "Not covered"}</Badge>
                  </div>
                  <p className="text-muted-foreground">
                    Added {lusakaDate(o.added_at)}
                    {o.removed_at ? `; ended ${lusakaDate(o.removed_at)}: ${o.removed_reason}` : ""}
                  </p>
                  {o.current && you.can_manage && (
                    <details>
                      <summary className="inline-flex min-h-11 cursor-pointer items-center text-primary">Remove from the agreement…</summary>
                      <NoteAction
                        path={`/admin/entitlements/agreements/${a.id}/organisations/${o.id}/remove`}
                        title={`Remove ${o.name ?? "the organisation"}`}
                        submitLabel="Remove now"
                        noteLabel="Reason"
                        noteHint="At least 10 characters. The organisation is told at once, with this reason."
                        field="reason"
                        variant="destructive"
                        doneMessage="Removed. The organisation has been told."
                      />
                    </details>
                  )}
                </li>
              ))}
            </ul>
          )}
        </section>

        <section aria-labelledby="learning-heading" className="space-y-3">
          <h2 id="learning-heading" className="text-lg font-semibold text-brand-navy">
            Sponsored learning
          </h2>
          <p className="text-sm text-muted-foreground">Cohorts that covered organisations run under this agreement. Counts only: no learner is named.</p>
          {learning.status !== "ok" ? (
            <FormMessage tone="error">The learning counts could not be loaded.</FormMessage>
          ) : (
            <>
              <CohortReportTables report={learning.data.data} showOrganisation />
              {learning.data.data.cohorts.length > 0 && <CohortReportDownload path={`/admin/entitlements/agreements/${a.id}/learning/csv`} filename={`ytp-sponsored-learning-${a.reference}.csv`} />}
            </>
          )}
        </section>

        {a.status === "approved" && !a.cancellation && !a.ended && you.can_manage && (
          <details className="rounded-xl border p-4">
            <summary className="inline-flex min-h-11 cursor-pointer items-center font-medium">Ask to cancel this agreement…</summary>
            <NoteAction
              path={`/admin/entitlements/agreements/${a.id}/cancel`}
              title="Ask to cancel the agreement"
              submitLabel="Ask to cancel"
              noteLabel="Reason"
              noteHint="At least 10 characters. Another finance staff member confirms it; then every grant under it ends."
              field="reason"
              variant="destructive"
              doneMessage="Asked. Another finance staff member must confirm."
            />
          </details>
        )}
      </div>
    </>
  );
}
