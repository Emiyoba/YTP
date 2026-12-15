import { Suspense } from "react";

import { AreaFrame, WorkspaceLoading } from "@/components/app/workspace-shell";
import { canAccessWorkspace } from "@/lib/auth/routing";
import { mentorshipAreaNav } from "@/lib/workspace-nav";

/**
 * The mentorship area every signed-in account has (U6, D-220): a sidebar and phone menu with the mentee pages,
 * beside every page here, including one mentorship and its sessions. Access stays with each page.
 */
export default function MentorshipLayout({ children }: LayoutProps<"/app/mentorship">) {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <AreaFrame label="Mentorship" items={(user) => mentorshipAreaNav(canAccessWorkspace(user, "mentor"))}>
        {children}
      </AreaFrame>
    </Suspense>
  );
}
