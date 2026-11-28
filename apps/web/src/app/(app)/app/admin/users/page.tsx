import type { Metadata } from "next";
import Link from "next/link";
import { Suspense } from "react";

import { AccessDenied, WorkspaceGate, WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { FormMessage } from "@/components/forms/form-parts";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { adminGet, first, formatDate, query } from "@/lib/auth/admin-data";
import { hasPermission } from "@/lib/auth/routing";
import type { AdminRole, AdminUser, Paginated } from "@/lib/auth/types";

export const metadata: Metadata = { title: "Users" };

export default function AdminUsersPage({ searchParams }: PageProps<"/app/admin/users">) {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceGate workspace="admin" path="/app/admin/users">
        {(user) => (hasPermission(user, "users.view") ? <UserList searchParams={searchParams} /> : <AccessDenied what="user management" />)}
      </WorkspaceGate>
    </Suspense>
  );
}

async function UserList({ searchParams }: { searchParams: PageProps<"/app/admin/users">["searchParams"] }) {
  const params = await searchParams;
  const filters = {
    search: first(params.search),
    role: first(params.role),
    status: first(params.status),
    page: first(params.page),
  };

  const [users, roles] = await Promise.all([
    adminGet<Paginated<AdminUser>>(`/admin/users${query(filters)}`),
    adminGet<{ data: AdminRole[] }>("/admin/roles"),
  ]);

  if (users.status === "forbidden") return <AccessDenied what="user management" />;

  return (
    <>
      <WorkspaceHeading title="Users" intro="Search accounts by name or email, and filter by role or status." />
      <div className="mx-auto w-full max-w-6xl space-y-6 px-4 py-8 sm:px-6">
        <form role="search" aria-label="Filter users" className="grid gap-3 rounded-xl border bg-card p-4 sm:grid-cols-[1fr_auto_auto_auto] sm:items-end">
          <div className="space-y-1.5">
            <Label htmlFor="search">Name or email</Label>
            <Input id="search" name="search" defaultValue={filters.search} className="h-9" />
          </div>
          <div className="space-y-1.5">
            <Label htmlFor="role">Role</Label>
            <select id="role" name="role" defaultValue={filters.role ?? ""} className="h-9 rounded-md border bg-background px-2 text-sm">
              <option value="">Any role</option>
              {roles.status === "ok" && roles.data.data.map((r) => <option key={r.slug} value={r.slug}>{r.name}</option>)}
            </select>
          </div>
          <div className="space-y-1.5">
            <Label htmlFor="status">Status</Label>
            <select id="status" name="status" defaultValue={filters.status ?? ""} className="h-9 rounded-md border bg-background px-2 text-sm">
              <option value="">Any status</option>
              <option value="active">Active</option>
              <option value="suspended">Suspended</option>
            </select>
          </div>
          <Button type="submit">Search</Button>
        </form>

        {users.status !== "ok" ? (
          <FormMessage tone="error">The user list could not be loaded. Try again shortly.</FormMessage>
        ) : users.data.data.length === 0 ? (
          <p className="text-muted-foreground">No users match these filters.</p>
        ) : (
          <>
            <p className="text-sm text-muted-foreground">
              {users.data.meta.total} {users.data.meta.total === 1 ? "account" : "accounts"} found.
            </p>
            <div className="overflow-x-auto rounded-xl border">
              <table className="w-full text-left text-sm">
                <thead className="bg-secondary/60 text-xs uppercase tracking-wide text-muted-foreground">
                  <tr>
                    <th scope="col" className="px-4 py-3">Name</th>
                    <th scope="col" className="px-4 py-3">Email</th>
                    <th scope="col" className="px-4 py-3">Roles</th>
                    <th scope="col" className="px-4 py-3">Status</th>
                    <th scope="col" className="px-4 py-3">Last login</th>
                  </tr>
                </thead>
                <tbody className="divide-y">
                  {users.data.data.map((u) => (
                    <tr key={u.id}>
                      <td className="px-4 py-3">
                        <Link href={`/app/admin/users/${u.id}`} className="font-medium text-primary hover:underline">
                          {u.full_name}
                        </Link>
                      </td>
                      <td className="px-4 py-3">
                        {u.email}
                        {!u.email_verified && <span className="ml-2 text-xs text-muted-foreground">(unconfirmed)</span>}
                      </td>
                      <td className="px-4 py-3">{u.roles.map((r) => r.name).join(", ") || "—"}</td>
                      <td className="px-4 py-3">
                        <Badge variant={u.status === "suspended" ? "destructive" : "outline"}>
                          {u.status === "suspended" ? "Suspended" : "Active"}
                        </Badge>
                      </td>
                      <td className="px-4 py-3">{formatDate(u.last_login_at)}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
            <Pagination current={users.data.meta.current_page} last={users.data.meta.last_page} filters={filters} />
          </>
        )}
      </div>
    </>
  );
}

function Pagination({ current, last, filters }: { current: number; last: number; filters: Record<string, string | undefined> }) {
  if (last <= 1) return null;
  const link = (page: number) => `/app/admin/users${query({ ...filters, page: String(page) })}`;
  return (
    <nav aria-label="Pagination" className="flex items-center justify-between text-sm">
      {current > 1 ? <Link href={link(current - 1)} className="text-primary hover:underline">Previous</Link> : <span />}
      <span className="text-muted-foreground">Page {current} of {last}</span>
      {current < last ? <Link href={link(current + 1)} className="text-primary hover:underline">Next</Link> : <span />}
    </nav>
  );
}
