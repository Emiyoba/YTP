import { Suspense } from "react";

import { WorkspaceFrame, WorkspaceLoading } from "@/components/app/workspace-shell";
import { adminNavFor } from "@/lib/admin-tools";

/** Administration frame (U2, D-211): sidebar and phone menu beside every page here. Access stays with each page. */
export default function AdminLayout({ children }: LayoutProps<"/app/admin">) {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceFrame workspace="admin" label="Administration" items={adminNavFor}>
        {children}
      </WorkspaceFrame>
    </Suspense>
  );
}
