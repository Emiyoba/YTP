import type { Metadata } from "next";
import { Suspense } from "react";

import { NotificationsView } from "@/components/app/notifications-page";
import { WorkspaceLoading } from "@/components/app/workspace-shell";
import { first } from "@/lib/auth/admin-data";

export const metadata: Metadata = { title: "Notifications" };

/** Talent workspace notifications (M3.8, D-113). The workspace layout checks access. */
export default function TalentNotificationsPage({ searchParams }: PageProps<"/app/talent/notifications">) {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <List searchParams={searchParams} />
    </Suspense>
  );
}

async function List({ searchParams }: { searchParams: PageProps<"/app/talent/notifications">["searchParams"] }) {
  const params = await searchParams;
  return <NotificationsView workspace="talent" page={first(params.page)} />;
}
