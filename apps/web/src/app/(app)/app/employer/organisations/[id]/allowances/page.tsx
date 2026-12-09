import type { Metadata } from "next";
import Link from "next/link";
import { notFound } from "next/navigation";
import { Suspense } from "react";

import { WorkspaceGate, WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { OrganisationNav } from "@/components/employer/organisation-nav";
import { AskForMoreForm, WithdrawRequestButton } from "@/components/entitlements/ask-for-more";
import { FormMessage } from "@/components/forms/form-parts";
import { Badge } from "@/components/ui/badge";
import { adminGet } from "@/lib/auth/admin-data";
import {
  REQUEST_STATUS_LABEL,
  SOURCE_LABEL,
  allowanceReason,
  lastDay,
  lusakaDate,
  valueText,
  type OrganisationAllowances,
} from "@/lib/entitlements";

export const metadata: Metadata = { title: "Allowances" };

/**
 * What the organisation may use (M5a §1.4, D-139): each limit, why it is what it is and until when,
 * higher limits it holds, and its requests for more. Read only, except asking and withdrawing.
 */
export default function AllowancesPage({ params }: PageProps<"/app/employer/organisations/[id]/allowances">) {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceGate workspace="employer" path="/app/employer">
        {() => <Allowances params={params} />}
      </WorkspaceGate>
    </Suspense>
  );
}

async function Allowances({ params }: { params: PageProps<"/app/employer/organisations/[id]/allowances">["params"] }) {
  const { id } = await params;
  if (!/^[0-9a-f-]{36}$/i.test(id)) notFound();
  const result = await adminGet<{ data: OrganisationAllowances }>(`/employer/organisations/${encodeURIComponent(id)}/allowances`);
  if (result.status === "not_found") notFound();
  if (result.status !== "ok") {
    return (
      <div className="mx-auto w-full max-w-3xl px-4 py-8 sm:px-6">
        <FormMessage tone="error">The allowances could not be loaded. Try again shortly.</FormMessage>
      </div>
    );
  }
  const data = result.data.data;

  return (
    <>
      <WorkspaceHeading
        title={data.organisation.name}
        intro={
          <Link href="/app/employer" className="text-primary underline underline-offset-2">
            Back to your organisations
          </Link>
        }
      />
      <div className="mx-auto w-full max-w-3xl space-y-8 px-4 py-8 sm:px-6">
        <OrganisationNav id={id} current="allowances" />
        <section aria-labelledby="limits-heading" className="space-y-4">
          <h2 id="limits-heading" className="text-lg font-semibold text-brand-navy">
            Your limits
          </h2>
          <p className="text-sm text-muted-foreground">
            Every organisation has the same free limits. YTP can raise one for a time, for example through a partner programme.
          </p>
          {data.features.map((f) => {
            const open = data.requests.find((r) => r.id === f.open_request);
            return (
              <article key={f.feature} aria-labelledby={`f-${f.feature}`} className="space-y-3 rounded-xl border bg-card p-4">
                <h3 id={`f-${f.feature}`} className="font-medium">
                  {f.name}
                </h3>
                <p className="text-2xl font-semibold tabular-nums text-brand-navy">{valueText(f.value, f.unit, f.period)}</p>
                <p className="text-sm">{allowanceReason(f)}</p>
                <p className="text-sm text-muted-foreground">{f.description}</p>
                {data.organisation.suspended ? null : open ? (
                  <div className="space-y-2 rounded-lg border bg-secondary/40 p-3 text-sm">
                    <p>
                      <span className="font-medium">A request is waiting for YTP</span> (sent by {open.asked_by ?? "a former member"} on {lusakaDate(open.created_at)}).
                      Your organisation&apos;s owners and the person who asked will be told the outcome.
                    </p>
                    {open.yours && <WithdrawRequestButton organisationId={id} requestId={open.id} />}
                  </div>
                ) : f.requests_left === 0 ? (
                  <p className="text-sm">
                    Your organisation has asked {data.limits.requests_per_window} times in the last {data.limits.window_days} days. You can ask again later.
                  </p>
                ) : (
                  <AskForMoreForm organisationId={id} feature={f.feature} name={f.name} unit={f.unit} current={f.value} max={f.max_value} />
                )}
              </article>
            );
          })}
        </section>

        {data.holdings.length > 0 && (
          <section aria-labelledby="holdings-heading" className="space-y-3">
            <h2 id="holdings-heading" className="text-lg font-semibold text-brand-navy">
              Higher limits you hold
            </h2>
            <ul className="divide-y rounded-xl border text-sm">
              {data.holdings.map((h) => (
                <li key={h.id} className="space-y-1 px-4 py-3">
                  <p className="font-medium">
                    {h.feature_name}: {valueText(h.value, h.unit, h.period)}
                  </p>
                  <p className="text-muted-foreground">
                    {h.started ? "" : `From ${lusakaDate(h.starts_at)} `}until {lastDay(h.ends_at)} · {SOURCE_LABEL[h.source]}
                    {h.agreement ? ` (${h.agreement.partner_name})` : ""}
                  </p>
                </li>
              ))}
            </ul>
          </section>
        )}

        <section aria-labelledby="requests-heading" className="space-y-3">
          <h2 id="requests-heading" className="text-lg font-semibold text-brand-navy">
            Requests for more
          </h2>
          {data.requests.length === 0 ? (
            <p className="text-sm text-muted-foreground">Your organisation has not asked for more yet.</p>
          ) : (
            <ul className="divide-y rounded-xl border text-sm">
              {data.requests.map((r) => (
                <li key={r.id} className="space-y-1 px-4 py-3">
                  <div className="flex flex-wrap items-center justify-between gap-2">
                    <span className="font-medium">
                      {r.feature_name}
                      {r.value_asked ? `: asked for ${r.value_asked}` : ""}
                    </span>
                    <Badge variant="outline">{REQUEST_STATUS_LABEL[r.status]}</Badge>
                  </div>
                  <p className="text-muted-foreground">
                    {lusakaDate(r.created_at)} by {r.asked_by ?? "a former member"}
                  </p>
                  <p className="break-words">{r.reason}</p>
                  {r.status === "granted" && r.grant && (
                    <p>
                      Granted: {r.grant.value} until {lastDay(r.grant.ends_at)}.
                    </p>
                  )}
                  {r.status === "declined" && r.message && <p className="break-words">YTP&apos;s message: {r.message}</p>}
                </li>
              ))}
            </ul>
          )}
        </section>
      </div>
    </>
  );
}
