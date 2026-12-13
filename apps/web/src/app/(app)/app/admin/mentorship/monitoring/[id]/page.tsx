import type { Metadata } from "next";
import Link from "next/link";
import { Suspense } from "react";

import { AccessDenied, WorkspaceGate, WorkspaceHeading, WorkspaceLoading } from "@/components/app/workspace-shell";
import { FormMessage } from "@/components/forms/form-parts";
import { adminGet } from "@/lib/auth/admin-data";
import { hasPermission } from "@/lib/auth/routing";
import { CHECKIN_LABEL, MENTORSHIP_STATUS_LABEL, shortDate, type CheckinAnswer } from "@/lib/mentorship";

export const metadata: Metadata = { title: "Mentorship monitoring detail" };

type Detail = {
  mentor: string;
  mentee: string;
  programme: string | null;
  status: string;
  started_at: string | null;
  ended_at: string | null;
  sessions: Record<string, number>;
  milestones: Record<string, number>;
  last_activity_at: string | null;
  nudged_at: string | null;
  flagged_at: string | null;
  checkins: { id: string; due_at: string | null; state: CheckinAnswer | "open" | "closed"; comment: string | null; follow_up_note: string | null; followed_up_at: string | null }[];
  feedback_answers: number;
};

/** One mentorship's monitoring detail (M7.9b, T14): states, counts, dates and check-in answers. The API records each opening. */
export default function MonitoringDetailPage({ params }: PageProps<"/app/admin/mentorship/monitoring/[id]">) {
  return (
    <Suspense fallback={<WorkspaceLoading />}>
      <WorkspaceGate workspace="admin" path="/app/admin/mentorship/monitoring">
        {(user) => (hasPermission(user, "mentorship.monitor") ? <View params={params} /> : <AccessDenied what="mentorship monitoring" />)}
      </WorkspaceGate>
    </Suspense>
  );
}

const counts = (r: Record<string, number>) =>
  Object.entries(r).length === 0 ? "None" : Object.entries(r).map(([k, n]) => `${k.replace(/_/g, " ")}: ${n}`).join(" · ");

async function View({ params }: { params: PageProps<"/app/admin/mentorship/monitoring/[id]">["params"] }) {
  const { id } = await params;
  const result = /^[0-9a-f-]{36}$/i.test(id) ? await adminGet<{ data: Detail }>(`/admin/mentorship/monitoring/mentorships/${id}`) : null;
  if (result?.status === "forbidden") return <AccessDenied what="mentorship monitoring" />;
  const d = result?.status === "ok" ? result.data.data : null;
  return (
    <>
      <WorkspaceHeading title="Mentorship monitoring detail" intro="States, counts and dates only. Your opening of this page has been recorded." />
      <div className="mx-auto w-full max-w-3xl space-y-6 px-4 py-8 text-sm sm:px-6">
        {d ? (
          <>
            <dl className="grid gap-2 sm:grid-cols-[12rem_1fr]">
              <dt className="font-medium">Mentor</dt>
              <dd>{d.mentor}</dd>
              <dt className="font-medium">Mentee</dt>
              <dd>{d.mentee}</dd>
              <dt className="font-medium">Programme</dt>
              <dd>{d.programme ?? "Individual mentorship"}</dd>
              <dt className="font-medium">State</dt>
              <dd>{MENTORSHIP_STATUS_LABEL[d.status as keyof typeof MENTORSHIP_STATUS_LABEL] ?? d.status}</dd>
              <dt className="font-medium">Started</dt>
              <dd>{shortDate(d.started_at)}</dd>
              <dt className="font-medium">Last activity</dt>
              <dd>{d.last_activity_at ? shortDate(d.last_activity_at) : "Not yet counted"}</dd>
              <dt className="font-medium">Nudged / flagged</dt>
              <dd>
                {d.nudged_at ? `Nudged ${shortDate(d.nudged_at)}` : "Not nudged"} · {d.flagged_at ? `Flagged ${shortDate(d.flagged_at)}` : "Not flagged"}
              </dd>
              <dt className="font-medium">Sessions</dt>
              <dd>{counts(d.sessions)}</dd>
              <dt className="font-medium">Milestones</dt>
              <dd>{counts(d.milestones)}</dd>
              <dt className="font-medium">Feedback answers</dt>
              <dd>{d.feedback_answers}</dd>
            </dl>
            <section aria-labelledby="checkins-heading">
              <h2 id="checkins-heading" className="font-semibold">
                Check-ins
              </h2>
              {d.checkins.length === 0 ? (
                <p className="mt-2">None yet.</p>
              ) : (
                <ul className="mt-2 space-y-2">
                  {d.checkins.map((c) => (
                    <li key={c.id} className="rounded-md border p-3">
                      {shortDate(c.due_at)} · {c.state === "open" ? "Waiting" : c.state === "closed" ? "Not answered" : CHECKIN_LABEL[c.state]}
                      {c.comment && <p className="break-words">&ldquo;{c.comment}&rdquo;</p>}
                      {c.follow_up_note && <p className="text-muted-foreground">Follow-up {shortDate(c.followed_up_at)}: {c.follow_up_note}</p>}
                    </li>
                  ))}
                </ul>
              )}
            </section>
          </>
        ) : (
          <FormMessage tone="error">This mentorship could not be found.</FormMessage>
        )}
        <Link href="/app/admin/mentorship/monitoring" className="inline-flex min-h-11 items-center text-primary underline underline-offset-2">
          Back to mentorship monitoring
        </Link>
      </div>
    </>
  );
}
