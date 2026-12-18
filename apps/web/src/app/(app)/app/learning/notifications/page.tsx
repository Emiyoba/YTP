import type { Metadata } from "next";
import { Suspense } from "react";

import { NotificationsView } from "@/components/app/notifications-page";
import { WorkspaceLoading } from "@/components/app/workspace-shell";
import { FormMessage } from "@/components/forms/form-parts";
import { LearningNoticePreferencesForm } from "@/components/learning/learning-safety";
import { adminGet, first } from "@/lib/auth/admin-data";
import { requireUser } from "@/lib/auth/session";
import type { LearningNoticePreferences } from "@/lib/learning-safety";

export const metadata: Metadata = { title: "Learning notifications" };

/** The learning notification list and "Emails about learning" (M8.10, N1, N2, D-262), for anyone signed in. */
export default function LearningNotificationsPage({ searchParams }: PageProps<"/app/learning/notifications">) {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <List searchParams={searchParams} />
    </Suspense>
  );
}

async function List({ searchParams }: { searchParams: PageProps<"/app/learning/notifications">["searchParams"] }) {
  const params = await searchParams;
  await requireUser({ next: "/app/learning/notifications" });
  const preferences = await adminGet<{ data: LearningNoticePreferences }>("/learning/notice-preferences");

  return (
    <NotificationsView
      workspace="learning"
      page={first(params.page)}
      after={
        preferences.status === "ok" ? (
          <LearningNoticePreferencesForm initial={preferences.data.data} />
        ) : (
          <FormMessage tone="error">Your email choices could not be loaded. Try again shortly.</FormMessage>
        )
      }
    />
  );
}
