import type { Metadata } from "next";
import { Suspense } from "react";

import { NotificationsView } from "@/components/app/notifications-page";
import { WorkspaceLoading } from "@/components/app/workspace-shell";
import { FormMessage } from "@/components/forms/form-parts";
import { MentorshipNoticePreferences } from "@/components/mentorship/notice-preferences";
import { adminGet, first } from "@/lib/auth/admin-data";
import { requireUser } from "@/lib/auth/session";
import type { NoticePreferences } from "@/lib/mentorship";

export const metadata: Metadata = { title: "Mentorship notifications" };

/** The mentorship notification list and "Emails about mentorship" (M7.8a, M7_8_PLAN Q2, Q3, D-189), for anyone signed in. */
export default function MentorshipNotificationsPage({ searchParams }: PageProps<"/app/mentorship/notifications">) {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <List searchParams={searchParams} />
    </Suspense>
  );
}

async function List({ searchParams }: { searchParams: PageProps<"/app/mentorship/notifications">["searchParams"] }) {
  const params = await searchParams;
  await requireUser({ next: "/app/mentorship/notifications" });
  const preferences = await adminGet<{ data: NoticePreferences }>("/mentorship/notice-preferences");

  return (
    <NotificationsView
      workspace="mentorship"
      page={first(params.page)}
      after={
        preferences.status === "ok" ? (
          <MentorshipNoticePreferences initial={preferences.data.data} />
        ) : (
          <FormMessage tone="error">Your email choices could not be loaded. Try again shortly.</FormMessage>
        )
      }
    />
  );
}
