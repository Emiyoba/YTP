import Link from "next/link";

import { WorkspaceHeading } from "@/components/app/workspace-shell";
import { FormMessage } from "@/components/forms/form-parts";
import { buttonVariants } from "@/components/ui/button";
import { adminGet, formatDate, query } from "@/lib/auth/admin-data";
import {
  CREDIT_TYPE_LABELS,
  STATUS_LABELS,
  signedCredits,
  walletPath,
  type Page,
  type PaymentSummary,
  type Wallet,
} from "@/lib/payments";
import { cn } from "@/lib/utils";

/**
 * The person's wallet (M4.6, D-122): balance, what credits are and are not, credit history and payment
 * history. Shared by the Talent and Employer workspaces. Read only: nothing here changes a balance.
 */
export async function WalletView({ workspace, page }: { workspace: "talent" | "employer"; page?: string }) {
  const base = walletPath(workspace);
  const [wallet, payments] = await Promise.all([
    adminGet<{ data: Wallet; meta: Page }>(`/me/credits${query({ page })}`),
    adminGet<{ data: PaymentSummary[]; meta: Page }>("/me/payments"),
  ]);

  return (
    <>
      <WorkspaceHeading title="Credits and payments" intro="Your credit balance, what you bought and how you used your credits." />
      <div className="mx-auto w-full max-w-5xl space-y-8 px-4 py-8 sm:px-6">
        {wallet.status !== "ok" ? (
          <FormMessage tone="error">Your credits could not be loaded. Please try again.</FormMessage>
        ) : (
          <>
            <section aria-labelledby="balance-heading" className="flex flex-col gap-4 rounded-xl border bg-card p-6 sm:flex-row sm:items-center sm:justify-between">
              <div>
                <h2 id="balance-heading" className="text-sm font-medium text-muted-foreground">
                  Your balance
                </h2>
                <p className="mt-1 text-3xl font-semibold text-brand-navy">
                  {wallet.data.data.balance} {wallet.data.data.balance === 1 ? "credit" : "credits"}
                </p>
                <p className="mt-2 max-w-xl text-sm text-muted-foreground">{wallet.data.data.about}</p>
              </div>
              <Link href={`${base}/buy`} className={cn(buttonVariants(), "min-h-11 px-5")}>
                Buy credits
              </Link>
            </section>

            <section aria-labelledby="history-heading" className="space-y-3">
              <h2 id="history-heading" className="text-lg font-semibold text-brand-navy">
                Credit history
              </h2>
              {wallet.data.data.history.length === 0 ? (
                <p className="text-muted-foreground">No credits yet. Credits you buy or are given appear here.</p>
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
                      {wallet.data.data.history.map((e) => (
                        <tr key={e.id}>
                          <td className="whitespace-nowrap px-4 py-3">{formatDate(e.at)}</td>
                          <td className="px-4 py-3">{CREDIT_TYPE_LABELS[e.type] ?? e.type}</td>
                          <td className="max-w-sm break-words px-4 py-3">{e.reason}</td>
                          <td className={cn("px-4 py-3 text-right font-medium tabular-nums", e.amount > 0 ? "text-emerald-800" : "text-red-800")}>
                            {signedCredits(e.amount)}
                          </td>
                          <td className="px-4 py-3 text-right tabular-nums">{e.balance_after}</td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              )}
              {wallet.data.meta.last_page > 1 && (
                <nav aria-label="Credit history pages" className="flex items-center justify-between text-sm">
                  {wallet.data.meta.current_page > 1 ? (
                    <Link href={`${base}${query({ page: String(wallet.data.meta.current_page - 1) })}`} className="inline-flex min-h-11 items-center text-primary hover:underline">
                      Newer
                    </Link>
                  ) : (
                    <span />
                  )}
                  <span className="text-muted-foreground">
                    Page {wallet.data.meta.current_page} of {wallet.data.meta.last_page}
                  </span>
                  {wallet.data.meta.current_page < wallet.data.meta.last_page ? (
                    <Link href={`${base}${query({ page: String(wallet.data.meta.current_page + 1) })}`} className="inline-flex min-h-11 items-center text-primary hover:underline">
                      Older
                    </Link>
                  ) : (
                    <span />
                  )}
                </nav>
              )}
            </section>
          </>
        )}

        <section aria-labelledby="payments-heading" className="space-y-3">
          <h2 id="payments-heading" className="text-lg font-semibold text-brand-navy">
            Payments
          </h2>
          {payments.status !== "ok" ? (
            <FormMessage tone="error">Your payments could not be loaded. Please try again.</FormMessage>
          ) : payments.data.data.length === 0 ? (
            <p className="text-muted-foreground">You have not made any payments.</p>
          ) : (
            <ul className="divide-y rounded-xl border">
              {payments.data.data.map((p) => (
                <li key={p.id}>
                  <Link href={`${base}/payments/${p.id}`} className="flex min-h-11 flex-wrap items-center justify-between gap-2 px-4 py-3 hover:bg-secondary/40">
                    <span>
                      <span className="block font-medium">{p.details.package_name ?? "Payment"}</span>
                      <span className="block text-xs text-muted-foreground">
                        {p.reference} · {formatDate(p.created_at)}
                      </span>
                    </span>
                    <span className="text-right">
                      <span className="block font-medium tabular-nums">{p.display_amount}</span>
                      <span className="block text-xs text-muted-foreground">{STATUS_LABELS[p.status]}</span>
                    </span>
                  </Link>
                </li>
              ))}
            </ul>
          )}
        </section>
      </div>
    </>
  );
}
