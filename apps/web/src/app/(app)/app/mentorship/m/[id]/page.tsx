import type { Metadata } from "next";
import Link from "next/link";
import { notFound } from "next/navigation";
import { Suspense } from "react";

import {
  WorkspaceHeading,
  WorkspaceLoading,
} from "@/components/app/workspace-shell";
import { FormMessage } from "@/components/forms/form-parts";
import { MentorshipWorkView } from "@/components/mentorship/mentorship-work";
import { adminGet } from "@/lib/auth/admin-data";
import { requireUser } from "@/lib/auth/session";
import type {
  LibraryOptions,
  MentorshipSummary,
  MessageThread,
  MentorshipWork,
  PrivateNote,
  TimelineItem,
} from "@/lib/mentorship";

export const metadata: Metadata = { title: "Mentorship" };

/** One mentorship, for its mentor and mentee (M7.5a and M7.5b, D-161; M7.6a materials and evidence, D-170). */
export default function MentorshipPage({
  params,
}: PageProps<"/app/mentorship/m/[id]">) {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <Work params={params} />
    </Suspense>
  );
}

async function Work({
  params,
}: {
  params: PageProps<"/app/mentorship/m/[id]">["params"];
}) {
  const { id } = await params;
  if (!/^[0-9a-f-]{36}$/i.test(id)) notFound();
  await requireUser({ next: `/app/mentorship/m/${id}` });
  const key = encodeURIComponent(id);
  // M7.8b: loading the conversation here also marks it read for the viewer (D-189, Q11).
  const [work, zone, notes, timeline, messages] = await Promise.all([
    adminGet<{ data: MentorshipWork }>(`/mentorship/mentorships/${key}`),
    adminGet<{ data: { time_zone: string } }>("/me/time-zone"),
    adminGet<{ data: PrivateNote[] }>(`/mentorship/private-notes?mentorship=${key}`),
    adminGet<{ data: TimelineItem[] }>(`/mentorship/mentorships/${key}/timeline`),
    adminGet<{ data: MessageThread }>(`/mentorship/mentorships/${key}/messages`),
  ]);
  // The summary exists only once the mentorship has ended (M7.5b, D-166).
  const summary =
    work.status === "ok" && work.data.data.tools.includes("summary")
      ? await adminGet<{ data: MentorshipSummary }>(`/mentorship/mentorships/${key}/summary`)
      : null;
  // M7.6a, M7.6b: what the mentor may still share or assign here: their own items and modules and, for a
  // mentorship that came through an organisation they are affiliated with, the organisation's (D-170, N9).
  const options =
    work.status === "ok" && work.data.data.role === "mentor"
      ? await adminGet<{ data: LibraryOptions }>(`/mentorship/mentorships/${key}/library-options`)
      : null;
  if (work.status === "not_found") notFound();

  return (
    <>
      <WorkspaceHeading
        title={
          work.status === "ok"
            ? `Mentorship with ${work.data.data.other}`
            : "Mentorship"
        }
        intro={
          <Link
            href={
              work.status === "ok" && work.data.data.role === "mentor"
                ? "/app/mentor"
                : "/app/mentorship"
            }
            className="text-primary underline underline-offset-2"
          >
            Back to mentorship
          </Link>
        }
      />
      <div className="mx-auto w-full max-w-3xl px-4 py-8 sm:px-6">
        {work.status === "ok" ? (
          <MentorshipWorkView
            initial={work.data.data}
            timeZone={
              zone.status === "ok" ? zone.data.data.time_zone : "Africa/Lusaka"
            }
            tools={{
              privateNotes: notes.status === "ok" ? notes.data.data : null,
              timeline: timeline.status === "ok" ? timeline.data.data : null,
              summary: summary?.status === "ok" ? summary.data.data : null,
              options: options?.status === "ok" ? options.data.data : null,
              messages: messages.status === "ok" ? messages.data.data : null,
            }}
          />
        ) : (
          <FormMessage tone="error">
            This mentorship could not be loaded. Please reload the page.
          </FormMessage>
        )}
      </div>
    </>
  );
}
