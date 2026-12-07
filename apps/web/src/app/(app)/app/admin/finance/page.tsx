import type { Metadata } from "next";
import Link from "next/link";
import { Suspense } from "react";

import { AccessDenied, WorkspaceGate, WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { FinanceNav } from "@/components/finance/finance-nav";
import { FormMessage } from "@/components/forms/form-parts";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { adminGet, first, formatDate, query } from "@/lib/auth/admin-data";
import { hasPermission } from "@/lib/auth/routing";
import type { SessionUser } from "@/lib/auth/types";
import type { StaffPayment } from "@/lib/finance";
import { STATUS_LABELS, type Page } from "@/lib/payments";

export const metadata: Metadata = { title: "Finance" };

/** Finance: payment search (M4.6, D-122). `payments.view_all` only. */
export default function FinancePage({ searchParams }: PageProps<"/app/admin/finance">) {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceGate workspace="admin" path="/app/admin/finance">
        {(user) => (hasPermission(user, "payments.view_all") ? <Payments user={user} searchParams={searchParams} /> : <AccessDenied what="finance" />)}
      </WorkspaceGate>
    </Suspense>
  );
}

const select = "h-11 w-full rounded-md border bg-background px-2 text-sm";

async function Payments({ user, searchParams }: { user: SessionUser; searchParams: PageProps<"/app/admin/finance">["searchParams"] }) {
  const params = await searchParams;
  const filters = { q: first(params.q), status: first(params.status), flagged: first(params.flagged), page: first(params.page) };
  const result = await adminGet<{ data: StaffPayment[]; meta: Page }>(`/admin/finance/payments${query(filters)}`);
  if (result.status === "forbidden") return <AccessDenied what="finance" />;
  const pageLink = (page: number) => `/app/admin/finance${query({ ...filters, page: String(page) })}`;

  return (
    <>
      <WorkspaceHeading title="Finance" intro="Search payments by reference, a person's email or name, or status. Provider data is never shown or stored." />
      <div className="mx-auto w-full max-w-6xl space-y-6 px-4 py-8 sm:px-6">
        <FinanceNav user={user} current="payments" />
        <form role="search" aria-label="Search payments" className="grid gap-3 rounded-xl border bg-card p-4 sm:grid-cols-[2fr_1fr_auto_auto] sm:items-end">
          <div className="space-y-1.5">
            <Label htmlFor="q">Reference, email or name</Label>
            <Input id="q" name="q" defaultValue={filters.q ?? ""} className="h-11" />
          </div>
          <div className="space-y-1.5">
            <Label htmlFor="status">Status</Label>
            <select id="status" name="status" defaultValue={filters.status ?? ""} className={select}>
              <option value="">Any status</option>
              {Object.entries(STATUS_LABELS).map(([value, label]) => (
                <option key={value} value={value}>
                  {label}
                </option>
              ))}
            </select>
          </div>
          <label className="flex min-h-11 items-center gap-2 text-sm">
            <input type="checkbox" name="flagged" value="1" defaultChecked={filters.flagged === "1"} className="size-4" />
            Flagged only
          </label>
          <Button type="submit" className="min-h-11">
            Search
          </Button>
        </form>

        {result.status !== "ok" ? (
          <FormMessage tone="error">Payments could not be loaded. Check the search and try again.</FormMessage>
        ) : result.data.data.length === 0 ? (
          <p className="text-muted-foreground">No payments match.</p>
        ) : (
          <>
            <div className="overflow-x-auto rounded-xl border">
              <table className="w-full text-left text-sm">
                <caption className="sr-only">Payments, newest first</caption>
                <thead className="bg-secondary/60 text-xs uppercase tracking-wide text-muted-foreground">
                  <tr>
                    <th scope="col" className="px-4 py-3">Reference</th>
                    <th scope="col" className="px-4 py-3">Person</th>
                    <th scope="col" className="px-4 py-3">Amount</th>
                    <th scope="col" className="px-4 py-3">Status</th>
                    <th scope="col" className="px-4 py-3">Started (Lusaka)</th>
                  </tr>
                </thead>
                <tbody className="divide-y align-top">
                  {result.data.data.map((p) => (
                    <tr key={p.id}>
                      <td className="px-4 py-3">
                        <Link href={`/app/admin/finance/payments/${p.id}`} className="inline-flex min-h-11 items-center font-mono text-primary hover:underline">
                          {p.reference}
                        </Link>
                      </td>
                      <td className="px-4 py-3">
                        {p.person ? (
                          <>
                            {p.person.name}
                            <span className="block text-xs text-muted-foreground">{p.person.email}</span>
                          </>
                        ) : (
                          "Removed account"
                        )}
                      </td>
                      <td className="px-4 py-3 tabular-nums">{p.display_amount}</td>
                      <td className="px-4 py-3">
                        {STATUS_LABELS[p.status]}
                        {p.flagged_at && <span className="block text-xs font-medium text-red-800">Flagged: {p.flag_reason}</span>}
                      </td>
                      <td className="whitespace-nowrap px-4 py-3">{formatDate(p.created_at)}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
            <nav aria-label="Pagination" className="flex items-center justify-between text-sm">
              {result.data.meta.current_page > 1 ? (
                <Link href={pageLink(result.data.meta.current_page - 1)} className="inline-flex min-h-11 items-center text-primary hover:underline">
                  Newer
                </Link>
              ) : (
                <span />
              )}
              <span className="text-muted-foreground">
                Page {result.data.meta.current_page} of {result.data.meta.last_page}
              </span>
              {result.data.meta.current_page < result.data.meta.last_page ? (
                <Link href={pageLink(result.data.meta.current_page + 1)} className="inline-flex min-h-11 items-center text-primary hover:underline">
                  Older
                </Link>
              ) : (
                <span />
              )}
            </nav>
          </>
        )}
      </div>
    </>
  );
}
