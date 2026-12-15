import type { Metadata } from "next";
import Link from "next/link";
import { notFound } from "next/navigation";
import { Suspense } from "react";

import { WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { FormMessage } from "@/components/forms/form-parts";
import { MentorshipFeedbackPanel, MonitoringTransparency } from "@/components/mentorship/mentorship-monitoring";
import { WorkHashForward } from "@/components/mentorship/mentorship-tabs";
import { MentorshipWorkView } from "@/components/mentorship/mentorship-work";
import { TabLinks } from "@/components/ui/tab-links";
import { adminGet } from "@/lib/auth/admin-data";
import { requireUser } from "@/lib/auth/session";
import type { LibraryOptions, MentorshipSummary, MessageThread, MentorshipWork, PendingFeedback, PrivateNote, TimelineItem } from "@/lib/mentorship";
import { WORK_TABS, workTab, workTabHref, type WorkTab } from "@/lib/mentorship-tabs";

export const metadata: Metadata = { title: "Mentorship" };

/**
 * One mentorship, for its mentor and mentee (M7.5a and M7.5b, D-161; M7.6a materials and evidence, D-170).
 * U6b (D-220): in tabs, each with its own address (`?tab=`), loading only what that tab shows.
 */
export default function MentorshipPage({ params, searchParams }: PageProps<"/app/mentorship/m/[id]">) {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <Work params={params} searchParams={searchParams} />
    </Suspense>
  );
}

async function Work({ params, searchParams }: Pick<PageProps<"/app/mentorship/m/[id]">, "params" | "searchParams">) {
  const { id } = await params;
  if (!/^[0-9a-f-]{36}$/i.test(id)) notFound();
  const tab = workTab((await searchParams).tab);
  await requireUser({ next: workTabHref(id, tab) });
  const key = encodeURIComponent(id);
  const want = <T,>(on: boolean, path: string) => (on ? adminGet<T>(path) : Promise.resolve(null));

  const [work, zone, notes, timeline, messages, feedback] = await Promise.all([
    adminGet<{ data: MentorshipWork }>(`/mentorship/mentorships/${key}`),
    adminGet<{ data: { time_zone: string } }>("/me/time-zone"),
    want<{ data: PrivateNote[] }>(tab === "notes", `/mentorship/private-notes?mentorship=${key}`),
    want<{ data: TimelineItem[] }>(tab === "timeline", `/mentorship/mentorships/${key}/timeline`),
    // M7.8b: loading the conversation marks it read for the viewer (D-189, Q11), so only on the Messages tab.
    want<{ data: MessageThread }>(tab === "messages", `/mentorship/mentorships/${key}/messages`),
    // M7.9b (T10): the private feedback still open to the viewer.
    want<{ data: PendingFeedback }>(tab === "overview", `/mentorship/mentorships/${key}/feedback`),
  ]);
  if (work.status === "not_found") notFound();
  const w = work.status === "ok" ? work.data.data : null;
  // The summary exists only once the mentorship has ended (M7.5b, D-166).
  const summary = w && tab === "overview" && w.tools.includes("summary") ? await adminGet<{ data: MentorshipSummary }>(`/mentorship/mentorships/${key}/summary`) : null;
  // M7.6a, M7.6b: what the mentor may still share or assign here (D-170, N9).
  const options = w && tab === "materials" && w.role === "mentor" ? await adminGet<{ data: LibraryOptions }>(`/mentorship/mentorships/${key}/library-options`) : null;
  const ok = <T,>(r: { status: string; data?: T } | null): T | null => (r && r.status === "ok" ? (r.data as T) : null);

  return (
    <>
      <WorkHashForward mentorshipId={id} />
      <WorkspaceHeading
        title={w ? `Mentorship with ${w.other}` : "Mentorship"}
        intro={
          <Link href={w?.role === "mentor" ? "/app/mentor/requests" : "/app/mentorship/mentorships"} className="text-primary underline underline-offset-2">
            Back to mentorships
          </Link>
        }
      />
      <div className="mx-auto w-full max-w-4xl space-y-6 px-4 py-6 sm:px-6">
        {w ? (
          <>
            <TabLinks
              label="Parts of this mentorship"
              tabs={WORK_TABS.map((t) => ({ href: workTabHref(id, t.id as WorkTab), label: t.label, current: t.id === tab }))}
            />
            <MentorshipWorkView
              key={tab}
              tab={tab}
              initial={w}
              timeZone={zone.status === "ok" ? zone.data.data.time_zone : "Africa/Lusaka"}
              tools={{
                privateNotes: ok<{ data: PrivateNote[] }>(notes)?.data ?? null,
                timeline: ok<{ data: TimelineItem[] }>(timeline)?.data ?? null,
                summary: ok<{ data: MentorshipSummary }>(summary)?.data ?? null,
                options: ok<{ data: LibraryOptions }>(options)?.data ?? null,
                messages: ok<{ data: MessageThread }>(messages)?.data ?? null,
              }}
            />
            {tab === "overview" && feedback?.status === "ok" && <MentorshipFeedbackPanel mentorshipId={w.id} initial={feedback.data.data} other={w.other} />}
            {tab === "overview" && <MonitoringTransparency role={w.role === "mentor" ? "mentor" : "mentee"} />}
          </>
        ) : (
          <FormMessage tone="error">This mentorship could not be loaded. Please reload the page.</FormMessage>
        )}
      </div>
    </>
  );
}
