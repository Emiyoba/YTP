import type { Metadata } from "next";
import { notFound } from "next/navigation";
import { Suspense } from "react";

import {
  WorkspaceHeading,
  WorkspaceLoading,
} from "@/components/app/workspace-shell";
import { FormMessage } from "@/components/forms/form-parts";
import { SessionDetailView } from "@/components/mentorship/session-detail";
import { adminGet } from "@/lib/auth/admin-data";
import { requireUser } from "@/lib/auth/session";
import type { PrivateNote, SessionDetail } from "@/lib/mentorship";

export const metadata: Metadata = { title: "Mentorship session" };

/** One mentorship session, for its participants (M7.5a §4.4, D-161). */
export default function SessionPage({
  params,
}: PageProps<"/app/mentorship/sessions/[id]">) {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <Session params={params} />
    </Suspense>
  );
}

async function Session({
  params,
}: {
  params: PageProps<"/app/mentorship/sessions/[id]">["params"];
}) {
  const { id } = await params;
  if (!/^[0-9a-f-]{36}$/i.test(id)) notFound();
  await requireUser({ next: `/app/mentorship/sessions/${id}` });
  const [session, zone, notes] = await Promise.all([
    adminGet<{ data: SessionDetail }>(
      `/mentorship/sessions/${encodeURIComponent(id)}`,
    ),
    adminGet<{ data: { time_zone: string } }>("/me/time-zone"),
    adminGet<{ data: PrivateNote[] }>(
      `/mentorship/private-notes?session=${encodeURIComponent(id)}`,
    ),
  ]);
  if (session.status === "not_found") notFound();

  return (
    <>
      <WorkspaceHeading
        title="Mentorship session"
        intro="Sessions are online only, through the meeting link shown here."
      />
      <div className="mx-auto w-full max-w-3xl px-4 py-8 sm:px-6">
        {session.status === "ok" ? (
          <SessionDetailView
            initial={session.data.data}
            timeZone={
              zone.status === "ok" ? zone.data.data.time_zone : "Africa/Lusaka"
            }
            privateNotes={notes.status === "ok" ? notes.data.data : null}
          />
        ) : (
          <FormMessage tone="error">
            This session could not be loaded. Please reload the page.
          </FormMessage>
        )}
      </div>
    </>
  );
}
