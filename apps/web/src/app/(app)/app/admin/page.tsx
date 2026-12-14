import type { Metadata } from "next";
import Link from "next/link";
import { Suspense } from "react";

import { PlannedFeatures, WorkspaceGate, WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { adminTools } from "@/lib/admin-tools";

export const metadata: Metadata = { title: "YTP Administration" };

export default function AdminWorkspacePage() {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceGate workspace="admin" path="/app/admin">
        {(user) => {
          const tools = adminTools(user);

          return (
            <>
              <WorkspaceHeading
                title="YTP Administration"
                intro={<>Welcome, {user.first_name}. Tools available to your role are listed below.</>}
              />
              <section aria-label="Administration tools" className="mx-auto w-full max-w-6xl px-4 pt-10 sm:px-6">
                <ul className="grid gap-4 sm:grid-cols-2">
                  {tools.map((tool) => (
                    <li key={tool.href}>
                      <Link
                        href={tool.href}
                        className="block rounded-xl border bg-card p-5 transition-colors hover:border-primary"
                      >
                        <h2 className="font-semibold text-brand-navy">{tool.title}</h2>
                        <p className="mt-1 text-sm text-muted-foreground">{tool.description}</p>
                      </Link>
                    </li>
                  ))}
                </ul>
              </section>
              <PlannedFeatures
                items={[
                  { title: "Marketplace moderation", description: "Review marketplace listings." },
                  { title: "Reports and analytics", description: "Platform reporting based on real usage data." },
                ]}
              />
            </>
          );
        }}
      </WorkspaceGate>
    </Suspense>
  );
}
