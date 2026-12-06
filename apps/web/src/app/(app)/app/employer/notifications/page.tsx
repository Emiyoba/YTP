import type { Metadata } from "next";
import { Suspense } from "react";

import { NotificationsView } from "@/components/app/notifications-page";
import { WorkspaceGate, WorkspaceLoading } from "@/components/app/workspace-shell";
import { first } from "@/lib/auth/admin-data";

export const metadata: Metadata = { title: "Notifications" };

/** Employer workspace notifications (M3.8, D-113). */
export default function EmployerNotificationsPage({ searchParams }: PageProps<"/app/employer/notifications">) {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceGate workspace="employer" path="/app/employer/notifications">
        {() => <List searchParams={searchParams} />}
      </WorkspaceGate>
    </Suspense>
  );
}

async function List({ searchParams }: { searchParams: PageProps<"/app/employer/notifications">["searchParams"] }) {
  const params = await searchParams;
  return <NotificationsView workspace="employer" page={first(params.page)} />;
}
