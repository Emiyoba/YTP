import { Suspense } from "react";

import { WorkspaceGate, WorkspaceLoading } from "@/components/app/workspace-shell";
import { WorkspaceSidebar } from "@/components/app/workspace-sidebar";
import { paymentsEnabled } from "@/lib/payments";
import { talentNavFor } from "@/lib/talent-nav";

/**
 * Youth (Talent) workspace shell (D-031): persistent sidebar on large screens,
 * drawer on small screens. The header, branding and workspace switcher come
 * from the /app layout and are unchanged.
 *
 * Access is checked server-side here (users without the Talent workspace get
 * "Access denied" and no sidebar); pages that show personal data check again.
 */
export default function TalentLayout({ children }: LayoutProps<"/app/talent">) {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceGate workspace="talent" path="/app/talent">
        {(user) => (
          <div className="flex flex-1 flex-col lg:flex-row">
            <WorkspaceSidebar label="Talent workspace" items={talentNavFor(paymentsEnabled(user))} />
            <div className="flex min-w-0 flex-1 flex-col">{children}</div>
          </div>
        )}
      </WorkspaceGate>
    </Suspense>
  );
}
