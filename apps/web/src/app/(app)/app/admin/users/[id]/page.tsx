import type { Metadata } from "next";
import Link from "next/link";
import { notFound } from "next/navigation";
import { Suspense } from "react";

import { AdminUserActions } from "@/components/app/admin-user-actions";
import { AccessDenied, WorkspaceGate, WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { FormMessage } from "@/components/forms/form-parts";
import { adminGet, formatDate } from "@/lib/auth/admin-data";
import { hasPermission } from "@/lib/auth/routing";
import type { AdminRole, AdminUser } from "@/lib/auth/types";

export const metadata: Metadata = { title: "User account" };

export default function AdminUserPage({ params }: PageProps<"/app/admin/users/[id]">) {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceGate workspace="admin" path="/app/admin/users">
        {(user) => (hasPermission(user, "users.view") ? <UserDetail params={params} /> : <AccessDenied what="user management" />)}
      </WorkspaceGate>
    </Suspense>
  );
}

async function UserDetail({ params }: { params: PageProps<"/app/admin/users/[id]">["params"] }) {
  const { id } = await params;
  if (!/^[0-9a-f-]{36}$/i.test(id)) notFound();

  const [result, roles] = await Promise.all([
    adminGet<{ data: AdminUser }>(`/admin/users/${id}`),
    adminGet<{ data: AdminRole[] }>("/admin/roles"),
  ]);

  if (result.status === "not_found") notFound();
  if (result.status === "forbidden") return <AccessDenied what="this account" />;
  if (result.status !== "ok" || roles.status !== "ok") {
    return <div className="mx-auto w-full max-w-3xl px-4 py-10"><FormMessage tone="error">This account could not be loaded.</FormMessage></div>;
  }

  const user = result.data.data;
  const details: [string, string][] = [
    ["Email", `${user.email}${user.email_verified ? "" : " (unconfirmed)"}`],
    ["Status", user.status === "suspended" ? `Suspended since ${formatDate(user.suspended_at)}` : "Active"],
    ["Roles", user.roles.map((r) => r.name).join(", ") || "None"],
    ["Registered", formatDate(user.created_at)],
    ["Last login", formatDate(user.last_login_at)],
  ];

  return (
    <>
      <WorkspaceHeading
        title={user.full_name}
        intro={<Link href="/app/admin/users" className="text-primary hover:underline">← Back to users</Link>}
      />
      <div className="mx-auto grid w-full max-w-3xl gap-6 px-4 py-8 sm:px-6">
        <dl className="grid gap-3 rounded-xl border bg-card p-5 sm:grid-cols-[10rem_1fr]">
          {details.map(([term, value]) => (
            <div key={term} className="contents">
              <dt className="text-sm font-medium text-muted-foreground">{term}</dt>
              <dd className="text-sm">{value}</dd>
            </div>
          ))}
        </dl>
        <AdminUserActions user={user} roles={roles.data.data} />
      </div>
    </>
  );
}
