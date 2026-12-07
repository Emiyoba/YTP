import type { Metadata } from "next";
import Link from "next/link";
import { notFound } from "next/navigation";
import { Suspense } from "react";

import { AccessDenied, WorkspaceGate, WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { NoteAction } from "@/components/finance/note-action";
import { PriceChangeForm } from "@/components/finance/price-forms";
import { FormMessage } from "@/components/forms/form-parts";
import { adminGet, formatDate } from "@/lib/auth/admin-data";
import type { SessionUser } from "@/lib/auth/types";
import { CURRENCY_NAMES, maySeePrices, type StaffPackageList } from "@/lib/finance";

export const metadata: Metadata = { title: "Package" };

/**
 * One package (M4.8, D-124): current prices, full price history (who set each price and when), a form to
 * propose a change, and the emergency stop that takes the package off sale at once (P2).
 */
export default function PackagePage({ params }: PageProps<"/app/admin/finance/packages/[id]">) {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceGate workspace="admin" path="/app/admin/finance/packages">
        {(user) => (maySeePrices(user) ? <Detail user={user} params={params} /> : <AccessDenied what="finance" />)}
      </WorkspaceGate>
    </Suspense>
  );
}

async function Detail({ params }: { user: SessionUser; params: PageProps<"/app/admin/finance/packages/[id]">["params"] }) {
  const { id } = await params;
  if (!/^[0-9a-f-]{36}$/i.test(id)) notFound();
  const result = await adminGet<StaffPackageList>("/admin/finance/packages");
  if (result.status === "forbidden") return <AccessDenied what="finance" />;
  if (result.status !== "ok") return <FormMessage tone="error">This package could not be loaded.</FormMessage>;
  const p = result.data.data.find((x) => x.id === id);
  if (!p) notFound();

  return (
    <>
      <WorkspaceHeading title={p.name} intro={<Link href="/app/admin/finance/packages" className="inline-flex min-h-11 items-center text-primary hover:underline">Back to packages and prices</Link>} />
      <div className="mx-auto grid w-full max-w-6xl gap-6 px-4 py-8 sm:px-6 lg:grid-cols-[3fr_2fr]">
        <div className="space-y-6">
          <section aria-labelledby="summary-heading" className="rounded-xl border bg-card p-5">
            <h2 id="summary-heading" className="text-lg font-semibold text-brand-navy">
              Summary
            </h2>
            <dl className="mt-3 grid gap-3 text-sm sm:grid-cols-2">
              <div>
                <dt className="text-muted-foreground">Code</dt>
                <dd className="font-mono">{p.code}</dd>
              </div>
              <div>
                <dt className="text-muted-foreground">Credits</dt>
                <dd>{p.credits}</dd>
              </div>
              {(["ZMW", "USD"] as const).map((c) => (
                <div key={c}>
                  <dt className="text-muted-foreground">{CURRENCY_NAMES[c]}</dt>
                  <dd>{p.prices[c] ? `${p.prices[c].display} (${p.prices[c].per_credit_display} per credit), since ${formatDate(p.prices[c].since)}` : "No price"}</dd>
                </div>
              ))}
              <div>
                <dt className="text-muted-foreground">On sale</dt>
                <dd>{p.on_sale ? "Yes, buyers can see it" : "No, buyers cannot see it"}</dd>
              </div>
              <div>
                <dt className="text-muted-foreground">Open requests</dt>
                <dd>
                  {p.open_requests > 0 ? (
                    <Link href="/app/admin/finance/requests" className="text-primary hover:underline">
                      {p.open_requests} waiting for approval
                    </Link>
                  ) : (
                    "None"
                  )}
                </dd>
              </div>
            </dl>
          </section>

          <section aria-labelledby="history-heading" className="space-y-3">
            <h2 id="history-heading" className="text-lg font-semibold text-brand-navy">
              Price history
            </h2>
            <div className="overflow-x-auto rounded-xl border">
              <table className="w-full text-left text-sm">
                <caption className="sr-only">Every price this package has had, newest first</caption>
                <thead className="bg-secondary/60 text-xs uppercase tracking-wide text-muted-foreground">
                  <tr>
                    <th scope="col" className="px-4 py-3">Price</th>
                    <th scope="col" className="px-4 py-3">From (Lusaka)</th>
                    <th scope="col" className="px-4 py-3">Until</th>
                    <th scope="col" className="px-4 py-3">Approved by</th>
                  </tr>
                </thead>
                <tbody className="divide-y">
                  {p.history.map((h) => (
                    <tr key={h.id}>
                      <td className="px-4 py-3 tabular-nums">{h.display}</td>
                      <td className="whitespace-nowrap px-4 py-3">{formatDate(h.valid_from)}</td>
                      <td className="whitespace-nowrap px-4 py-3">{h.valid_until ? formatDate(h.valid_until) : "Current"}</td>
                      <td className="px-4 py-3">{h.set_by ?? "Set up by a developer"}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          </section>
        </div>

        {result.data.you_can_request && (
          <div className="space-y-6">
            <PriceChangeForm pkg={p} limits={result.data.limits} />
            {p.on_sale && (
              <NoteAction
                path={`/admin/finance/packages/${p.id}/withdraw`}
                title="Take off sale now"
                submitLabel="Take off sale"
                noteLabel="Why it is taken off sale"
                noteHint="For an emergency, such as a wrong price. It takes effect at once; putting it back on sale needs a second person."
                confirmText="I understand buyers stop seeing this package at once"
                variant="destructive"
                doneMessage="Taken off sale. Buyers no longer see this package."
              />
            )}
          </div>
        )}
      </div>
    </>
  );
}
