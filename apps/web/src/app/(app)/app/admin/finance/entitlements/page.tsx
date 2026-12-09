import type { Metadata } from "next";
import Link from "next/link";
import { Suspense } from "react";

import { AccessDenied, WorkspaceGate, WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { EntitlementsNav } from "@/components/entitlements/entitlements-nav";
import { GrantRequestForm, PostButton } from "@/components/entitlements/staff-forms";
import { FinanceNav } from "@/components/finance/finance-nav";
import { NoteAction } from "@/components/finance/note-action";
import { FormMessage } from "@/components/forms/form-parts";
import { Badge } from "@/components/ui/badge";
import { adminGet } from "@/lib/auth/admin-data";
import { hasPermission } from "@/lib/auth/routing";
import type { SessionUser } from "@/lib/auth/types";
import {
  SOURCE_LABEL,
  lastDay,
  lusakaDate,
  periodText,
  valueText,
  type EntitlementsOverview,
  type StaffAgreement,
  type StaffGrant,
  type StaffRequest,
} from "@/lib/entitlements";

export const metadata: Metadata = { title: "Allowances" };

/**
 * Allowances for staff (M5a §1.4, D-139): what waits for a decision (organisations' requests, grants
 * and agreements to approve, cancellations to confirm) and the feature catalogue with free defaults.
 */
export default function EntitlementsPage() {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceGate workspace="admin" path="/app/admin/finance/entitlements">
        {(user) => (hasPermission(user, "entitlements.view") ? <Overview user={user} /> : <AccessDenied what="finance" />)}
      </WorkspaceGate>
    </Suspense>
  );
}

async function Overview({ user }: { user: SessionUser }) {
  const [overview, requests, grants, agreements] = await Promise.all([
    adminGet<{ data: EntitlementsOverview }>("/admin/entitlements"),
    adminGet<{ data: StaffRequest[] }>("/admin/entitlements/requests?status=open"),
    adminGet<{ data: StaffGrant[] }>("/admin/entitlements/grants?status=requested"),
    adminGet<{ data: StaffAgreement[] }>("/admin/entitlements/agreements"),
  ]);
  if (overview.status === "forbidden") return <AccessDenied what="finance" />;

  return (
    <>
      <WorkspaceHeading
        title="Allowances"
        intro="Every organisation has the same free limits. Staff can raise one for a time: through a partner agreement, or a complimentary grant or correction approved by a second person."
      />
      <div className="mx-auto w-full max-w-6xl space-y-8 px-4 py-8 sm:px-6">
        <FinanceNav user={user} current="allowances" />
        <EntitlementsNav current="overview" />
        {overview.status !== "ok" || requests.status !== "ok" || grants.status !== "ok" || agreements.status !== "ok" ? (
          <FormMessage tone="error">The allowances could not be loaded.</FormMessage>
        ) : (
          <Body
            overview={overview.data.data}
            requests={requests.data.data}
            grants={grants.data.data}
            agreements={agreements.data.data.filter((a) => a.status === "requested" || (a.status === "approved" && a.cancellation))}
          />
        )}
      </div>
    </>
  );
}

function Body({ overview, requests, grants, agreements }: { overview: EntitlementsOverview; requests: StaffRequest[]; grants: StaffGrant[]; agreements: StaffAgreement[] }) {
  const { you } = overview;
  const running = agreements.length;

  return (
    <>
      <section aria-labelledby="requests-heading" className="space-y-3">
        <h2 id="requests-heading" className="text-lg font-semibold text-brand-navy">
          Requests from organisations ({requests.length})
        </h2>
        {requests.length === 0 ? (
          <p className="text-sm text-muted-foreground">No organisation is waiting for an answer.</p>
        ) : (
          requests.map((r) => (
            <article key={r.id} aria-labelledby={`r-${r.id}`} className="space-y-3 rounded-xl border p-4">
              <h3 id={`r-${r.id}`} className="font-medium">
                {r.organisation.name}: {r.feature_name}
                {r.value_asked ? `, asks for ${r.value_asked}` : ""}
              </h3>
              <p className="text-sm text-muted-foreground">
                Asked {lusakaDate(r.created_at)} by {r.asked_by ?? "a former member"}. Now: {r.current ? valueText(r.current.value, r.current.unit, r.current.period) : "unknown"}
                {r.current?.suspended ? " (suspended)" : ""}.
              </p>
              <p className="break-words text-sm">{r.reason}</p>
              {r.grant_proposed ? (
                <p className="text-sm font-medium">A grant answering it is waiting for approval below.</p>
              ) : (
                you.can_manage && (
                  <div className="grid gap-4 lg:grid-cols-2">
                    <GrantRequestForm
                      catalogue={overview.catalogue}
                      answering={{
                        requestId: r.id,
                        organisation: { id: r.organisation.id, name: r.organisation.name ?? "", verification_status: "", suspended: false, invitations: r.current?.value ?? 0 },
                        feature: r.feature,
                        value: r.value_asked,
                      }}
                    />
                    <div className="space-y-3">
                      <NoteAction
                        path={`/admin/entitlements/requests/${r.id}/decline`}
                        title="Decline with a message"
                        submitLabel="Decline"
                        noteLabel="Message to the organisation"
                        noteHint="At least 10 characters. The organisation's owners and the person who asked read it."
                        field="message"
                        variant="outline"
                        doneMessage="Declined. The organisation has been told."
                      />
                      <p className="text-sm">
                        Or{" "}
                        <Link href={`/app/admin/finance/entitlements/agreements?request=${r.id}`} className="text-primary underline underline-offset-2">
                          give it a place in a partner agreement
                        </Link>
                        .
                      </p>
                    </div>
                  </div>
                )
              )}
            </article>
          ))
        )}
      </section>

      <section aria-labelledby="grants-heading" className="space-y-3">
        <h2 id="grants-heading" className="text-lg font-semibold text-brand-navy">
          Grants waiting for approval ({grants.length})
        </h2>
        {grants.length === 0 ? (
          <p className="text-sm text-muted-foreground">No grant is waiting.</p>
        ) : (
          grants.map((g) => (
            <article key={g.id} aria-labelledby={`g-${g.id}`} className="space-y-3 rounded-xl border p-4">
              <h3 id={`g-${g.id}`} className="font-medium">
                {g.holder.name}: {g.feature_name} {valueText(g.value, g.unit, g.period)}
              </h3>
              <p className="text-sm text-muted-foreground">
                {SOURCE_LABEL[g.source]} · {lusakaDate(g.starts_at)} to {lastDay(g.ends_at)} · requested by {g.requested_by}
                {g.request_id ? " · answers the organisation's request" : ""}
              </p>
              <p className="break-words text-sm">{g.reason}</p>
              {g.requested_by_id === you.id ? (
                <PostButton path={`/admin/entitlements/grants/${g.id}/cancel`} label="Cancel my request" done="Cancelled." />
              ) : you.can_approve ? (
                <div className="grid gap-3 sm:grid-cols-2">
                  <NoteAction path={`/admin/entitlements/grants/${g.id}/approve`} title="Approve" submitLabel="Approve" doneMessage="Approved. It applies now and the holder is told." />
                  <NoteAction path={`/admin/entitlements/grants/${g.id}/reject`} title="Reject" submitLabel="Reject" variant="outline" doneMessage="Rejected." />
                </div>
              ) : (
                <p className="text-sm">Waiting for a finance staff member who can approve.</p>
              )}
            </article>
          ))
        )}
      </section>

      <section aria-labelledby="agreements-heading" className="space-y-3">
        <h2 id="agreements-heading" className="text-lg font-semibold text-brand-navy">
          Agreements waiting ({running})
        </h2>
        {running === 0 ? (
          <p className="text-sm text-muted-foreground">No agreement is waiting for approval or a cancellation.</p>
        ) : (
          <ul className="divide-y rounded-xl border text-sm">
            {agreements.map((a) => (
              <li key={a.id} className="flex flex-wrap items-center justify-between gap-2 px-4 py-2">
                <Link href={`/app/admin/finance/entitlements/agreements/${a.id}`} className="inline-flex min-h-11 items-center text-primary hover:underline">
                  {a.reference}: {a.partner_name}
                </Link>
                <Badge variant="outline">{a.status === "requested" ? "Waiting for approval" : "Cancellation asked"}</Badge>
              </li>
            ))}
          </ul>
        )}
      </section>

      <section aria-labelledby="catalogue-heading" className="space-y-3">
        <h2 id="catalogue-heading" className="text-lg font-semibold text-brand-navy">
          Feature catalogue
        </h2>
        <p className="text-sm text-muted-foreground">Free defaults change only through a database migration with the owner&apos;s approval.</p>
        <div className="overflow-x-auto rounded-xl border">
          <table className="w-full text-left text-sm">
            <caption className="sr-only">Features and their free defaults</caption>
            <thead className="bg-secondary/60 text-xs uppercase tracking-wide text-muted-foreground">
              <tr>
                <th scope="col" className="px-4 py-3">Feature</th>
                <th scope="col" className="px-4 py-3">For</th>
                <th scope="col" className="px-4 py-3">Free</th>
                <th scope="col" className="px-4 py-3">Highest grant</th>
              </tr>
            </thead>
            <tbody className="divide-y align-top">
              {overview.catalogue.map((c) => (
                <tr key={c.code}>
                  <td className="px-4 py-3">
                    {c.name}
                    <span className="block text-xs text-muted-foreground">{c.description}</span>
                  </td>
                  <td className="px-4 py-3">{c.subject === "organisation" ? "Organisations" : "People"}</td>
                  <td className="px-4 py-3 tabular-nums">{valueText(c.free_value, c.unit, c.period)}</td>
                  <td className="px-4 py-3 tabular-nums">
                    {c.max_value} {periodText(c.period)}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </section>
    </>
  );
}
