import type { Metadata } from "next";
import Link from "next/link";
import { Suspense } from "react";

import { AccessDenied, WorkspaceGate, WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { FinanceNav } from "@/components/finance/finance-nav";
import { NewPackageForm } from "@/components/finance/price-forms";
import { FormMessage } from "@/components/forms/form-parts";
import { adminGet } from "@/lib/auth/admin-data";
import type { SessionUser } from "@/lib/auth/types";
import { maySeePrices, type StaffPackageList } from "@/lib/finance";

export const metadata: Metadata = { title: "Packages and prices" };

/**
 * Packages and prices (M4.8, D-124; P1–P6): every package, on sale or not, with its current kwacha and
 * dollar prices and the price per credit. Changes and new packages are requests for a second person.
 */
export default function PackagesPage() {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceGate workspace="admin" path="/app/admin/finance/packages">
        {(user) => (maySeePrices(user) ? <Packages user={user} /> : <AccessDenied what="finance" />)}
      </WorkspaceGate>
    </Suspense>
  );
}

async function Packages({ user }: { user: SessionUser }) {
  const result = await adminGet<StaffPackageList>("/admin/finance/packages");
  if (result.status === "forbidden") return <AccessDenied what="finance" />;

  return (
    <>
      <WorkspaceHeading
        title="Packages and prices"
        intro="One fixed price per currency: kwacha for Zambia, US dollars elsewhere. A change takes effect when another finance staff member approves it; payments already started keep their price."
      />
      <div className="mx-auto w-full max-w-6xl space-y-8 px-4 py-8 sm:px-6">
        <FinanceNav user={user} current="packages" />
        {result.status !== "ok" ? (
          <FormMessage tone="error">Packages could not be loaded.</FormMessage>
        ) : (
          <>
            {result.data.data.length === 0 ? (
              <p className="text-muted-foreground">There are no packages yet.</p>
            ) : (
              <div className="overflow-x-auto rounded-xl border">
                <table className="w-full text-left text-sm">
                  <caption className="sr-only">Credit packages, smallest first</caption>
                  <thead className="bg-secondary/60 text-xs uppercase tracking-wide text-muted-foreground">
                    <tr>
                      <th scope="col" className="px-4 py-3">Package</th>
                      <th scope="col" className="px-4 py-3">Credits</th>
                      <th scope="col" className="px-4 py-3">Kwacha</th>
                      <th scope="col" className="px-4 py-3">US dollars</th>
                      <th scope="col" className="px-4 py-3">On sale</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y align-top">
                    {result.data.data.map((p) => (
                      <tr key={p.id}>
                        <td className="px-4 py-3">
                          <Link href={`/app/admin/finance/packages/${p.id}`} className="inline-flex min-h-11 items-center text-primary hover:underline">
                            {p.name}
                          </Link>
                          <span className="block font-mono text-xs text-muted-foreground">{p.code}</span>
                          {p.open_requests > 0 && <span className="block text-xs font-medium">{p.open_requests} open request{p.open_requests === 1 ? "" : "s"}</span>}
                        </td>
                        <td className="px-4 py-3 tabular-nums">{p.credits}</td>
                        {(["ZMW", "USD"] as const).map((c) => (
                          <td key={c} className="px-4 py-3 tabular-nums">
                            {p.prices[c] ? (
                              <>
                                {p.prices[c].display}
                                <span className="block text-xs text-muted-foreground">{p.prices[c].per_credit_display} per credit</span>
                              </>
                            ) : (
                              "No price"
                            )}
                          </td>
                        ))}
                        <td className="px-4 py-3">{p.on_sale ? "On sale" : <span className="font-medium text-red-800">Off sale</span>}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )}
            {result.data.you_can_request && (
              <section aria-labelledby="new-heading" className="max-w-3xl space-y-3">
                <h2 id="new-heading" className="text-lg font-semibold text-brand-navy">
                  Propose a new package
                </h2>
                <NewPackageForm limits={result.data.limits} />
              </section>
            )}
          </>
        )}
      </div>
    </>
  );
}
