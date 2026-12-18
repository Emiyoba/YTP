import type { ReactNode } from "react";

import { NotificationList, NotificationsPanel } from "@/components/app/notifications";
import { WorkspaceHeading } from "@/components/app/workspace-shell";
import { FormMessage } from "@/components/forms/form-parts";
import type { NotificationWorkspace } from "@/lib/auth/types";
import { getNotifications } from "@/lib/notifications";

const INTRO: Record<NotificationWorkspace, string> = {
  talent: "Updates on your applications and invitations to apply. They are also sent to your email address. Only you can see this list.",
  employer:
    "Updates for the organisations you manage: verification, new applications, closing postings and YTP notices. They are also sent by email. Only you can see this list.",
  mentorship:
    "Updates on your mentorships, sessions, materials and programmes, as a mentor and as a mentee. They are also emailed unless you turn email off below. Only you can see this list.",
  learning:
    "Updates on the courses you take or provide: enrolments, progress, certificates, cohort invitations and YTP decisions. Most are also emailed unless you turn email off below. Only you can see this list.",
};

/** The notification list page of one workspace (M3.8, D-113). Server Component; render inside the workspace's access check. */
export async function NotificationsView({
  workspace,
  page,
  after,
}: {
  workspace: NotificationWorkspace;
  page: string | undefined;
  /** M7.8a: shown below the list, for example the mentorship email choices. */
  after?: ReactNode;
}) {
  const n = Math.max(1, Number.parseInt(page ?? "1", 10) || 1);
  const result = await getNotifications(workspace, n);
  const basePath = `/app/${workspace}/notifications`;

  return (
    <>
      <WorkspaceHeading title="Notifications" intro={INTRO[workspace]} />
      <div className="mx-auto w-full max-w-4xl px-4 py-8 sm:px-6">
        {result.status === "ok" ? (
          <NotificationList key={`${workspace}-${n}`} workspace={workspace} initial={result.data} basePath={basePath} />
        ) : (
          <FormMessage tone="error">Your notifications could not be loaded. Try again shortly.</FormMessage>
        )}
        {after}
      </div>
    </>
  );
}

/** Overview panel; nothing when the list cannot be read. */
export async function NotificationsOverview({ workspace }: { workspace: NotificationWorkspace }) {
  const result = await getNotifications(workspace);
  return result.status === "ok" ? <NotificationsPanel data={result.data} href={`/app/${workspace}/notifications`} /> : null;
}
