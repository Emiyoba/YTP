import { Suspense } from "react";

import { WorkspaceFrame, WorkspaceLoading } from "@/components/app/workspace-shell";
import { partnerNav } from "@/lib/workspace-nav";

/** Training Partner workspace frame (U2, D-211): sidebar and phone menu beside every page here. Access stays with each page. */
export default function PartnerLayout({ children }: LayoutProps<"/app/partner">) {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceFrame workspace="partner" label="Training Partner workspace" items={() => partnerNav}>
        {children}
      </WorkspaceFrame>
    </Suspense>
  );
}
