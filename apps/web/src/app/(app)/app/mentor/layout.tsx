import { Suspense } from "react";

import { WorkspaceFrame, WorkspaceLoading } from "@/components/app/workspace-shell";
import { mentorNav } from "@/lib/workspace-nav";

/** Mentor workspace frame (U2, D-211): sidebar and phone menu beside every page here. Access stays with each page. */
export default function MentorLayout({ children }: LayoutProps<"/app/mentor">) {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceFrame workspace="mentor" label="Mentor workspace" items={() => mentorNav}>
        {children}
      </WorkspaceFrame>
    </Suspense>
  );
}
