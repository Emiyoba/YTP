import type { Metadata } from "next";
import Link from "next/link";
import { Suspense } from "react";

import { AccessDenied, WorkspaceGate, WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { EntitlementsNav } from "@/components/entitlements/entitlements-nav";
import { AgreementForm } from "@/components/entitlements/staff-forms";
import { FinanceNav } from "@/components/finance/finance-nav";
import { FormMessage } from "@/components/forms/form-parts";
import { Badge } from "@/components/ui/badge";
import { adminGet, first } from "@/lib/auth/admin-data";
import { hasPermission } from "@/lib/auth/routing";
import type { SessionUser } from "@/lib/auth/types";
import { AGREEMENT_STATUS_LABEL, lastDay, lusakaDate, valueText, type EntitlementsOverview, type StaffAgreement, type StaffRequest } from "@/lib/entitlements";

export const metadata: Metadata = { title: "Partner agreements" };

/**
 * Partner agreements (M5a §1.2, D-139): each signed agreement, approved by a second person; one
 * approval covers the organisations added to it within its terms (E8). With ?request=, staff pick
 * the agreement that answers an organisation's request.
 */
export default function AgreementsPage({ searchParams }: PageProps<"/app/admin/finance/entitlements/agreements">) {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceGate workspace="admin" path="/app/admin/finance/entitlements/agreements">
        {(user) => (hasPermission(user, "entitlements.view") ? <Agreements user={user} searchParams={searchParams} /> : <AccessDenied what="finance" />)}
      </WorkspaceGate>
    </Suspense>
  );
}

async function Agreements({ user, searchParams }: { user: SessionUser; searchParams: Promise<Record<string, string | string[] | undefined>> }) {
  const requestId = first((await searchParams).request);
  const [overview, list, requests] = await Promise.all([
    adminGet<{ data: EntitlementsOverview }>("/admin/entitlements"),
    adminGet<{ data: StaffAgreement[] }>("/admin/entitlements/agreements"),
    requestId ? adminGet<{ data: StaffRequest[] }>("/admin/entitlements/requests?status=open") : Promise.resolve(null),
  ]);
  if (overview.status === "forbidden") return <AccessDenied what="finance" />;
  const answering = requestId && requests?.status === "ok" ? requests.data.data.find((r) => r.id === requestId) : undefined;

  return (
    <>
      <WorkspaceHeading title="Partner agreements" intro="Signed agreements with partners such as IAZ or a sponsor. Organisations get the agreed limits only while they are covered." />
      <div className="mx-auto w-full max-w-6xl space-y-6 px-4 py-8 sm:px-6">
        <FinanceNav user={user} current="allowances" />
        <EntitlementsNav current="agreements" />
        {overview.status !== "ok" || list.status !== "ok" ? (
          <FormMessage tone="error">The agreements could not be loaded.</FormMessage>
        ) : (
          <>
            {answering && (
              <FormMessage tone="info">
                Choose a running agreement covering {answering.feature_name} to give {answering.organisation.name} a place, answering its request.
              </FormMessage>
            )}
            {list.data.data.length === 0 ? (
              <p className="text-sm text-muted-foreground">No agreement has been recorded yet.</p>
            ) : (
              <ul className="space-y-3">
                {list.data.data
                  .filter((a) => !answering || (a.status === "approved" && !a.ended && !a.cancellation && a.terms.some((t) => t.feature === answering.feature)))
                  .map((a) => (
                    <li key={a.id} className="space-y-1 rounded-xl border p-4 text-sm">
                      <div className="flex flex-wrap items-center justify-between gap-2">
                        <Link
                          href={`/app/admin/finance/entitlements/agreements/${a.id}${answering ? `?request=${answering.id}` : ""}`}
                          className="inline-flex min-h-11 items-center font-medium text-primary hover:underline"
                        >
                          {a.reference}: {a.partner_name}
                        </Link>
                        <Badge variant="outline">
                          {a.cancellation && a.status === "approved" ? "Cancellation asked" : a.status === "approved" && a.ended ? "Ended" : AGREEMENT_STATUS_LABEL[a.status]}
                        </Badge>
                      </div>
                      <p className="text-muted-foreground">
                        {lusakaDate(a.starts_at)} to {lastDay(a.ends_at)} · {a.organisations_covered} of at most {a.max_organisations} organisations ·{" "}
                        {a.terms.map((t) => `${t.name}: ${valueText(t.value, t.unit, t.period)}`).join("; ")}
                      </p>
                    </li>
                  ))}
              </ul>
            )}
            {!answering && overview.data.data.you.can_manage && (
              <section aria-labelledby="new-agreement-heading" className="max-w-3xl space-y-3">
                <h2 id="new-agreement-heading" className="text-lg font-semibold text-brand-navy">
                  Record a signed agreement
                </h2>
                <AgreementForm catalogue={overview.data.data.catalogue} />
              </section>
            )}
          </>
        )}
      </div>
    </>
  );
}
