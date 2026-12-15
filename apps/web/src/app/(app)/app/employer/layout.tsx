import { Suspense } from "react";

import { WorkspaceFrame, WorkspaceLoading } from "@/components/app/workspace-shell";
import { paymentsEnabled } from "@/lib/payments";
import { employerNavFor } from "@/lib/workspace-nav";

/** Employer workspace frame (U2, D-211): sidebar and phone menu beside every page here. Access stays with each page. */
export default function EmployerLayout({ children }: LayoutProps<"/app/employer">) {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceFrame workspace="employer" label="Employer workspace" items={(user) => employerNavFor(paymentsEnabled(user))} context="organisation">
        {children}
      </WorkspaceFrame>
    </Suspense>
  );
}
