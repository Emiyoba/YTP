import type { Metadata } from "next";
import Link from "next/link";
import { Suspense } from "react";

import { AccessDenied, WorkspaceGate, WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { FormMessage } from "@/components/forms/form-parts";
import { Button } from "@/components/ui/button";
import { Label } from "@/components/ui/label";
import { adminGet, first, formatDate, query } from "@/lib/auth/admin-data";
import { hasPermission } from "@/lib/auth/routing";
import type { RegistryAccessEntry } from "@/lib/auth/types";
import { ROLE_LABELS, categoryLabel } from "@/lib/registry";

export const metadata: Metadata = { title: "Registry access log" };

type Log = { data: RegistryAccessEntry[]; meta: { current_page: number; last_page: number; total: number } };

/** The registry access log (M2 Stage 8, D-098): `registry.audit.view` only; each view is itself recorded. */
export default function AccessLogPage({ searchParams }: PageProps<"/app/admin/registry/access-log">) {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceGate workspace="admin" path="/app/admin/registry/access-log">
        {(user) => (hasPermission(user, "registry.audit.view") ? <AccessLog searchParams={searchParams} /> : <AccessDenied what="the registry access log" />)}
      </WorkspaceGate>
    </Suspense>
  );
}

const select = "h-11 w-full rounded-md border bg-background px-2 text-sm";

async function AccessLog({ searchParams }: { searchParams: PageProps<"/app/admin/registry/access-log">["searchParams"] }) {
  const params = await searchParams;
  const filters = {
    resource_type: first(params.resource_type),
    outcome: first(params.outcome),
    subject_user_id: first(params.subject_user_id),
    actor_id: first(params.actor_id),
    page: first(params.page),
  };
  const result = await adminGet<Log>(`/admin/registry/access-log${query(filters)}`);
  if (result.status === "forbidden") return <AccessDenied what="the registry access log" />;
  const pageLink = (page: number) => `/app/admin/registry/access-log${query({ ...filters, page: String(page) })}`;

  return (
    <>
      <WorkspaceHeading
        title="Registry access log"
        intro="Every registry search, profile access and document access, with the staff account, reason and outcome. Viewing this log is recorded."
      />
      <div className="mx-auto w-full max-w-6xl space-y-6 px-4 py-8 sm:px-6">
        <form role="search" aria-label="Filter registry access log" className="grid gap-3 rounded-xl border bg-card p-4 sm:grid-cols-[1fr_1fr_auto] sm:items-end">
          <div className="space-y-1.5">
            <Label htmlFor="resource_type">What was accessed</Label>
            <select id="resource_type" name="resource_type" defaultValue={filters.resource_type ?? ""} className={select}>
              <option value="">Anything</option>
              <option value="search">Searches</option>
              <option value="profile">Profiles</option>
              <option value="document">Documents</option>
            </select>
          </div>
          <div className="space-y-1.5">
            <Label htmlFor="outcome">Outcome</Label>
            <select id="outcome" name="outcome" defaultValue={filters.outcome ?? ""} className={select}>
              <option value="">Any outcome</option>
              <option value="granted">Granted</option>
              <option value="denied">Denied</option>
            </select>
          </div>
          {filters.subject_user_id && <input type="hidden" name="subject_user_id" value={filters.subject_user_id} />}
          <Button type="submit" className="min-h-11">
            Filter
          </Button>
        </form>

        {result.status !== "ok" ? (
          <FormMessage tone="error">The access log could not be loaded. Check the filters and try again.</FormMessage>
        ) : result.data.data.length === 0 ? (
          <p className="text-muted-foreground">No registry access matches these filters.</p>
        ) : (
          <>
            <div className="overflow-x-auto rounded-xl border">
              <table className="w-full text-left text-sm">
                <caption className="sr-only">Registry access log, newest first</caption>
                <thead className="bg-secondary/60 text-xs uppercase tracking-wide text-muted-foreground">
                  <tr>
                    <th scope="col" className="px-4 py-3">When (Lusaka)</th>
                    <th scope="col" className="px-4 py-3">Staff member</th>
                    <th scope="col" className="px-4 py-3">Young person</th>
                    <th scope="col" className="px-4 py-3">Accessed</th>
                    <th scope="col" className="px-4 py-3">Reason</th>
                    <th scope="col" className="px-4 py-3">Outcome</th>
                  </tr>
                </thead>
                <tbody className="divide-y align-top">
                  {result.data.data.map((e) => (
                    <tr key={e.id}>
                      <td className="whitespace-nowrap px-4 py-3">{formatDate(e.created_at)}</td>
                      <td className="px-4 py-3">
                        {e.actor.email ?? "Removed account"}
                        <span className="block text-xs text-muted-foreground">{e.actor_role ? ROLE_LABELS[e.actor_role] : "No registry role"}</span>
                      </td>
                      <td className="px-4 py-3">{e.subject ? (e.subject.name ?? "Removed account") : "—"}</td>
                      <td className="px-4 py-3 capitalize">{e.resource_type}</td>
                      <td className="max-w-sm break-words px-4 py-3">
                        <span className="block text-xs font-medium">{categoryLabel(e.reason_category)}</span>
                        {e.reason ?? "—"}
                      </td>
                      <td className="px-4 py-3">{e.outcome === "granted" ? "Granted" : "Denied"}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
            <nav aria-label="Pagination" className="flex items-center justify-between text-sm">
              {result.data.meta.current_page > 1 ? (
                <Link href={pageLink(result.data.meta.current_page - 1)} className="text-primary hover:underline">
                  Newer
                </Link>
              ) : (
                <span />
              )}
              <span className="text-muted-foreground">
                Page {result.data.meta.current_page} of {result.data.meta.last_page}
              </span>
              {result.data.meta.current_page < result.data.meta.last_page ? (
                <Link href={pageLink(result.data.meta.current_page + 1)} className="text-primary hover:underline">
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
