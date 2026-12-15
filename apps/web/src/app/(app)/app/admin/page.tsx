import { BadgeCheckIcon, ChevronRightIcon, UserCheckIcon } from "lucide-react";
import type { Metadata } from "next";
import Link from "next/link";
import { Suspense } from "react";

import { PlannedFeatures, WorkspaceGate, WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { StatTile } from "@/components/ui/stat-tile";
import { adminTools, type AdminTool } from "@/lib/admin-tools";
import { adminGet } from "@/lib/auth/admin-data";
import { hasPermission } from "@/lib/auth/routing";
import type { Paginated, SessionUser } from "@/lib/auth/types";

export const metadata: Metadata = { title: "YTP Administration" };

export default function AdminWorkspacePage() {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceGate workspace="admin" path="/app/admin">
        {(user) => (
          <>
            <WorkspaceHeading
              title="YTP Administration"
              intro={<>Welcome, {user.first_name}. What waits for staff is counted first; your tools are listed below.</>}
            />
            <div className="mx-auto w-full max-w-6xl space-y-8 px-4 pt-10 sm:px-6">
              <Suspense fallback={null}>
                <Waiting user={user} />
              </Suspense>
              <Tools tools={adminTools(user)} />
            </div>
            <PlannedFeatures
              items={[
                { title: "Marketplace moderation", description: "Review marketplace listings." },
                { title: "Reports and analytics", description: "Platform reporting based on real usage data." },
              ]}
            />
          </>
        )}
      </WorkspaceGate>
    </Suspense>
  );
}

/**
 * U7b (D-220, V3): "Waiting for staff", only from list endpoints that already return a total, and only for staff
 * who have that tool. Queues whose lists carry no total (opportunity reports, safeguarding reports) get no tile.
 */
async function Waiting({ user }: { user: SessionUser }) {
  const total = async (path: string) => {
    const result = await adminGet<Paginated<unknown>>(path);
    return result.status === "ok" ? result.data.meta.total : null;
  };
  const [organisations, roles] = await Promise.all([
    hasPermission(user, "organisations.verify") ? total("/admin/organisations?status=pending") : Promise.resolve(undefined),
    hasPermission(user, "role_requests.review") ? total("/admin/role-requests?status=pending") : Promise.resolve(undefined),
  ]);
  if (organisations === undefined && roles === undefined) return null;

  return (
    <section aria-labelledby="waiting-heading" className="space-y-3">
      <h2 id="waiting-heading" className="text-lg font-semibold text-brand-navy">
        Waiting for staff
      </h2>
      <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        {organisations !== undefined && (
          <StatTile
            href="/app/admin/organisations?status=pending"
            label="Organisations to verify"
            value={organisations ?? "—"}
            hint={organisations === null ? "Could not be counted just now" : organisations > 0 ? "Waiting for review" : "None waiting"}
            icon={<BadgeCheckIcon />}
            attention={!!organisations}
          />
        )}
        {roles !== undefined && (
          <StatTile
            href="/app/admin/role-requests?status=pending"
            label="Role applications to review"
            value={roles ?? "—"}
            hint={roles === null ? "Could not be counted just now" : roles > 0 ? "Employer, Mentor and Partner requests" : "None waiting"}
            icon={<UserCheckIcon />}
            attention={!!roles}
          />
        )}
      </div>
    </section>
  );
}

/** U7b: the tools as a compact list, grouped like the sidebar, instead of one large card each. */
function Tools({ tools }: { tools: AdminTool[] }) {
  const groups = [...new Set(tools.map((t) => t.group))];

  return (
    <section aria-label="Administration tools" className="space-y-3">
      <h2 className="text-lg font-semibold text-brand-navy">Your tools</h2>
      <div className="grid items-start gap-6 md:grid-cols-2">
        {groups.map((group) => (
          <div key={group} className="rounded-xl border bg-card">
            <h3 className="border-b px-4 py-3 text-xs font-semibold tracking-wider text-muted-foreground uppercase">{group}</h3>
            <ul className="divide-y">
              {tools
                .filter((t) => t.group === group)
                .map((tool) => (
                  <li key={tool.href}>
                    <Link href={tool.href} className="flex min-h-11 items-center gap-3 px-4 py-3 transition-colors hover:bg-secondary">
                      <span className="min-w-0 flex-1">
                        <span className="block text-sm font-medium text-brand-navy">{tool.title}</span>
                        <span className="block text-xs text-muted-foreground">{tool.description}</span>
                      </span>
                      <ChevronRightIcon aria-hidden="true" className="size-4 shrink-0 text-muted-foreground" />
                    </Link>
                  </li>
                ))}
            </ul>
          </div>
        ))}
      </div>
    </section>
  );
}
