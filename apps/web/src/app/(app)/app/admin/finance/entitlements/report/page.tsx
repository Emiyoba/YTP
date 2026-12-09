import type { Metadata } from "next";
import { Suspense } from "react";

import { AccessDenied, WorkspaceGate, WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { EntitlementsNav } from "@/components/entitlements/entitlements-nav";
import { ReportDownload } from "@/components/entitlements/staff-forms";
import { FinanceNav } from "@/components/finance/finance-nav";
import { FormMessage } from "@/components/forms/form-parts";
import { adminGet, first, query } from "@/lib/auth/admin-data";
import { hasPermission } from "@/lib/auth/routing";
import type { SessionUser } from "@/lib/auth/types";
import { AGREEMENT_STATUS_LABEL, lastDay, lusakaDate, lusakaDay, type UsageReport } from "@/lib/entitlements";

export const metadata: Metadata = { title: "Allowances usage report" };

/**
 * The usage report (M5a §1.3, D-139, E10): where limits are reached, organisations' requests and what
 * each partner agreement produced. Organisations and counts only, never a young person.
 */
export default function ReportPage({ searchParams }: PageProps<"/app/admin/finance/entitlements/report">) {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceGate workspace="admin" path="/app/admin/finance/entitlements/report">
        {(user) => (hasPermission(user, "entitlements.view") ? <Report user={user} searchParams={searchParams} /> : <AccessDenied what="finance" />)}
      </WorkspaceGate>
    </Suspense>
  );
}

const DAY = /^\d{4}-\d{2}-\d{2}$/;

async function Report({ user, searchParams }: { user: SessionUser; searchParams: Promise<Record<string, string | string[] | undefined>> }) {
  const raw = await searchParams;
  const from = DAY.test(first(raw.from) ?? "") ? first(raw.from) : undefined;
  const to = DAY.test(first(raw.to) ?? "") ? first(raw.to) : undefined;
  const result = await adminGet<{ data: UsageReport }>(`/admin/entitlements/report${query({ from, to })}`);
  if (result.status === "forbidden") return <AccessDenied what="finance" />;

  return (
    <>
      <WorkspaceHeading title="Usage report" intro="Organisations and counts only. The last 30 days unless you choose a period." />
      <div className="mx-auto w-full max-w-6xl space-y-6 px-4 py-8 sm:px-6">
        <FinanceNav user={user} current="allowances" />
        <EntitlementsNav current="report" />
        <form method="get" action="/app/admin/finance/entitlements/report" aria-label="Choose the period" className="flex flex-wrap items-end gap-3">
          <div className="space-y-1.5">
            <label htmlFor="report-from" className="text-sm font-medium">
              From
            </label>
            <input id="report-from" name="from" type="date" defaultValue={from ?? lusakaDay(-30)} className="h-11 rounded-md border bg-background px-3 text-sm" />
          </div>
          <div className="space-y-1.5">
            <label htmlFor="report-to" className="text-sm font-medium">
              To
            </label>
            <input id="report-to" name="to" type="date" defaultValue={to ?? lusakaDay(0)} className="h-11 rounded-md border bg-background px-3 text-sm" />
          </div>
          <button type="submit" className="min-h-11 rounded-md border px-4 text-sm hover:bg-secondary/60">
            Show
          </button>
          <ReportDownload from={from} to={to} />
        </form>
        {result.status !== "ok" ? (
          <FormMessage tone="error">The report could not be produced. Choose a period of one day to one year.</FormMessage>
        ) : (
          <ReportBody report={result.data.data} />
        )}
      </div>
    </>
  );
}

function ReportBody({ report }: { report: UsageReport }) {
  const q = report.requests;
  return (
    <>
      <p className="text-sm text-muted-foreground">
        {lusakaDate(report.from)} to {lusakaDate(report.to)}
      </p>
      <section aria-labelledby="limits-heading" className="space-y-3">
        <h2 id="limits-heading" className="text-lg font-semibold text-brand-navy">
          Limits reached
        </h2>
        {report.limits_reached.length === 0 ? (
          <p className="text-sm text-muted-foreground">No organisation reached a limit in this period.</p>
        ) : (
          <div className="overflow-x-auto rounded-xl border">
            <table className="w-full text-left text-sm">
              <caption className="sr-only">Organisations refused by a limit, most often first</caption>
              <thead className="bg-secondary/60 text-xs uppercase tracking-wide text-muted-foreground">
                <tr>
                  <th scope="col" className="px-4 py-3">Organisation</th>
                  <th scope="col" className="px-4 py-3">Feature</th>
                  <th scope="col" className="px-4 py-3">Hours refused</th>
                  <th scope="col" className="px-4 py-3">Limit</th>
                  <th scope="col" className="px-4 py-3">Last</th>
                </tr>
              </thead>
              <tbody className="divide-y">
                {report.limits_reached.map((r) => (
                  <tr key={`${r.feature}-${r.organisation.id}`}>
                    <td className="px-4 py-3">{r.organisation.name}</td>
                    <td className="px-4 py-3">{r.feature_name}</td>
                    <td className="px-4 py-3 tabular-nums">{r.hours_refused}</td>
                    <td className="px-4 py-3 tabular-nums">{r.limit}</td>
                    <td className="px-4 py-3">{lusakaDate(r.last_at)}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </section>
      <section aria-labelledby="requests-heading" className="space-y-3">
        <h2 id="requests-heading" className="text-lg font-semibold text-brand-navy">
          Requests for more
        </h2>
        <dl className="grid grid-cols-2 gap-3 text-sm sm:grid-cols-3 lg:grid-cols-6">
          {[
            ["Made", q.made],
            ["Waiting", q.open],
            ["Granted", q.granted],
            ["Not granted", q.declined],
            ["Withdrawn", q.withdrawn],
            ["Median hours to decide", q.median_hours_to_decide ?? "—"],
          ].map(([label, value]) => (
            <div key={String(label)} className="rounded-xl border p-3">
              <dt className="text-muted-foreground">{label}</dt>
              <dd className="text-xl font-semibold tabular-nums">{value}</dd>
            </div>
          ))}
        </dl>
      </section>
      <section aria-labelledby="agreements-heading" className="space-y-3">
        <h2 id="agreements-heading" className="text-lg font-semibold text-brand-navy">
          What each agreement produced
        </h2>
        {report.agreements.length === 0 ? (
          <p className="text-sm text-muted-foreground">No agreement ran in this period.</p>
        ) : (
          <div className="overflow-x-auto rounded-xl border">
            <table className="w-full text-left text-sm">
              <caption className="sr-only">Partner agreements in the period, with invitations sent by the organisations they covered</caption>
              <thead className="bg-secondary/60 text-xs uppercase tracking-wide text-muted-foreground">
                <tr>
                  <th scope="col" className="px-4 py-3">Agreement</th>
                  <th scope="col" className="px-4 py-3">Organisations</th>
                  <th scope="col" className="px-4 py-3">Invitations sent</th>
                  <th scope="col" className="px-4 py-3">Beyond the free limit</th>
                  <th scope="col" className="px-4 py-3">Led to an application</th>
                </tr>
              </thead>
              <tbody className="divide-y">
                {report.agreements.map((a) => (
                  <tr key={a.id}>
                    <td className="px-4 py-3">
                      {a.reference}: {a.partner_name}
                      <span className="block text-xs text-muted-foreground">
                        {AGREEMENT_STATUS_LABEL[a.status]} · {lusakaDate(a.starts_at)} to {lastDay(a.ends_at)}
                      </span>
                    </td>
                    <td className="px-4 py-3 tabular-nums">
                      {a.organisations_covered} of {a.max_organisations}
                    </td>
                    <td className="px-4 py-3 tabular-nums">{a.invitations.sent}</td>
                    <td className="px-4 py-3 tabular-nums">{a.invitations.beyond_free}</td>
                    <td className="px-4 py-3 tabular-nums">{a.invitations.applied}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </section>
    </>
  );
}
