import Link from "next/link";
import type { ReactNode } from "react";

import { Badge } from "@/components/ui/badge";
import { buttonVariants } from "@/components/ui/button";
import { canAccessWorkspace } from "@/lib/auth/routing";
import { requireUser } from "@/lib/auth/session";
import type { SessionUser, WorkspaceSlug } from "@/lib/auth/types";

/** Shown when a signed-in user opens a workspace they have no role for. */
export function AccessDenied({ what = "this workspace" }: { what?: string }) {
  return (
    <section role="alert" className="mx-auto w-full max-w-xl px-4 py-16 text-center sm:px-6">
      <p className="text-sm font-semibold uppercase tracking-wider text-destructive">Access denied</p>
      <h1 className="mt-2 text-2xl font-bold text-brand-navy">You do not have access to {what}</h1>
      <p className="mt-3 text-muted-foreground">
        If you think you should, contact a YTP administrator to review your account roles.
      </p>
      <Link href="/app" className={buttonVariants({ size: "lg", className: "mt-6 h-10 px-5" })}>
        Go to my workspace
      </Link>
    </section>
  );
}

export function WorkspaceHeading({ title, intro }: { title: string; intro: ReactNode }) {
  return (
    <div className="border-b bg-secondary/40">
      <div className="mx-auto w-full max-w-6xl px-4 py-8 sm:px-6">
        <h1 className="text-2xl font-bold tracking-tight text-brand-navy sm:text-3xl">{title}</h1>
        <div className="mt-2 max-w-2xl text-muted-foreground">{intro}</div>
      </div>
    </div>
  );
}

/**
 * Loads the user and checks workspace access server-side, then renders the
 * workspace. Must be rendered inside <Suspense>.
 */
export async function WorkspaceGate({
  workspace,
  path,
  children,
}: {
  workspace: WorkspaceSlug;
  path: string;
  children: (user: SessionUser) => ReactNode;
}) {
  const user = await requireUser({ next: path });
  if (!canAccessWorkspace(user, workspace)) return <AccessDenied />;
  return <>{children(user)}</>;
}

/** Honest list of what this workspace will offer. No invented numbers (D-010). */
export function PlannedFeatures({ items }: { items: { title: string; description: string }[] }) {
  if (items.length === 0) return null;
  return (
    <section aria-labelledby="planned-heading" className="mx-auto w-full max-w-6xl px-4 py-10 sm:px-6">
      <h2 id="planned-heading" className="text-lg font-semibold text-brand-navy">
        What this workspace will offer
      </h2>
      <ul className="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        {items.map((item) => (
          <li key={item.title} className="rounded-xl border bg-card p-5">
            <div className="flex items-start justify-between gap-3">
              <h3 className="font-medium">{item.title}</h3>
              <Badge variant="outline">Coming soon</Badge>
            </div>
            <p className="mt-2 text-sm text-muted-foreground">{item.description}</p>
          </li>
        ))}
      </ul>
    </section>
  );
}

export function WorkspaceLoading() {
  return <p className="mx-auto w-full max-w-6xl px-4 py-10 text-muted-foreground sm:px-6">Loading your workspace…</p>;
}
