import { Suspense } from "react";

import { WorkspaceFrame, WorkspaceLoading } from "@/components/app/workspace-shell";
import { clientNav } from "@/lib/workspace-nav";

/** Client workspace frame (U2, D-211): sidebar and phone menu beside every page here. Access stays with each page. */
export default function ClientLayout({ children }: LayoutProps<"/app/client">) {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceFrame workspace="client" label="Client workspace" items={() => clientNav}>
        {children}
      </WorkspaceFrame>
    </Suspense>
  );
}
