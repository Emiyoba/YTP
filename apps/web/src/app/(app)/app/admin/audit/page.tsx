import type { Metadata } from "next";
import Link from "next/link";
import { Suspense } from "react";

import { AccessDenied, WorkspaceGate, WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { FormMessage } from "@/components/forms/form-parts";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { adminGet, first, formatDate, query } from "@/lib/auth/admin-data";
import { hasPermission } from "@/lib/auth/routing";
import type { AuditEntry, Paginated } from "@/lib/auth/types";

export const metadata: Metadata = { title: "Audit log" };

export default function AuditPage({ searchParams }: PageProps<"/app/admin/audit">) {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceGate workspace="admin" path="/app/admin/audit">
        {(user) => (hasPermission(user, "audit.view") ? <AuditList searchParams={searchParams} /> : <AccessDenied what="the audit log" />)}
      </WorkspaceGate>
    </Suspense>
  );
}

function summarise(entry: AuditEntry): string {
  const parts: string[] = [];
  if (entry.before || entry.after) parts.push(`${JSON.stringify(entry.before ?? {})} → ${JSON.stringify(entry.after ?? {})}`);
  if (entry.metadata) parts.push(JSON.stringify(entry.metadata));
  return parts.join(" · ") || "—";
}

async function AuditList({ searchParams }: { searchParams: PageProps<"/app/admin/audit">["searchParams"] }) {
  const params = await searchParams;
  const filters = { action: first(params.action), subject_id: first(params.subject_id), outcome: first(params.outcome), page: first(params.page) };
  const result = await adminGet<Paginated<AuditEntry>>(`/admin/audit-logs${query(filters)}`);

  if (result.status === "forbidden") return <AccessDenied what="the audit log" />;

  return (
    <>
      <WorkspaceHeading title="Audit log" intro="Append-only record of sign-ins, account changes and administrative actions. Newest first." />
      <div className="mx-auto w-full max-w-6xl space-y-6 px-4 py-8 sm:px-6">
        <form role="search" aria-label="Filter audit log" className="grid gap-3 rounded-xl border bg-card p-4 sm:grid-cols-[1fr_1fr_1fr_auto] sm:items-end">
          <div className="space-y-1.5">
            <Label htmlFor="action">Action starts with</Label>
            <Input id="action" name="action" placeholder="e.g. auth. or admin." defaultValue={filters.action} className="h-9" />
          </div>
          <div className="space-y-1.5">
            <Label htmlFor="subject_id">Account ID</Label>
            <Input id="subject_id" name="subject_id" defaultValue={filters.subject_id} className="h-9" />
          </div>
          <div className="space-y-1.5">
            <Label htmlFor="outcome">Outcome</Label>
            <select id="outcome" name="outcome" defaultValue={filters.outcome ?? ""} className="h-9 w-full rounded-md border bg-background px-2 text-sm">
              <option value="">Any outcome</option>
              <option value="granted">Granted</option>
              <option value="denied">Denied</option>
            </select>
          </div>
          <Button type="submit">Filter</Button>
        </form>

        {result.status !== "ok" ? (
          <FormMessage tone="error">The audit log could not be loaded. Check the filters and try again.</FormMessage>
        ) : result.data.data.length === 0 ? (
          <p className="text-muted-foreground">No entries match these filters.</p>
        ) : (
          <>
            <div className="overflow-x-auto rounded-xl border">
              <table className="w-full text-left text-sm">
                <thead className="bg-secondary/60 text-xs uppercase tracking-wide text-muted-foreground">
                  <tr>
                    <th scope="col" className="px-4 py-3">When (Lusaka)</th>
                    <th scope="col" className="px-4 py-3">Action</th>
                    <th scope="col" className="px-4 py-3">By</th>
                    <th scope="col" className="px-4 py-3">Account</th>
                    <th scope="col" className="px-4 py-3">Details</th>
                    <th scope="col" className="px-4 py-3">IP</th>
                  </tr>
                </thead>
                <tbody className="divide-y align-top">
                  {result.data.data.map((e) => (
                    <tr key={e.id}>
                      <td className="whitespace-nowrap px-4 py-3">{formatDate(e.created_at)}</td>
                      <td className="px-4 py-3 font-mono text-xs">{e.action}</td>
                      <td className="px-4 py-3">{e.actor ? (e.actor.email ?? "Removed account") : "System"}</td>
                      <td className="px-4 py-3">
                        {e.subject_type === "User" && e.subject_id ? (
                          <Link href={`/app/admin/users/${e.subject_id}`} className="text-primary hover:underline">View</Link>
                        ) : "—"}
                      </td>
                      <td className="max-w-md break-words px-4 py-3 font-mono text-xs text-muted-foreground">{summarise(e)}</td>
                      <td className="px-4 py-3 font-mono text-xs">{e.ip_address ?? "—"}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
            <nav aria-label="Pagination" className="flex items-center justify-between text-sm">
              {result.data.meta.current_page > 1 ? (
                <Link href={`/app/admin/audit${query({ ...filters, page: String(result.data.meta.current_page - 1) })}`} className="text-primary hover:underline">Newer</Link>
              ) : <span />}
              <span className="text-muted-foreground">Page {result.data.meta.current_page} of {result.data.meta.last_page}</span>
              {result.data.meta.current_page < result.data.meta.last_page ? (
                <Link href={`/app/admin/audit${query({ ...filters, page: String(result.data.meta.current_page + 1) })}`} className="text-primary hover:underline">Older</Link>
              ) : <span />}
            </nav>
          </>
        )}
      </div>
    </>
  );
}
