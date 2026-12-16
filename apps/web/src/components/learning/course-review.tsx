"use client";

import Link from "next/link";
import { useState } from "react";

import { FormMessage } from "@/components/forms/form-parts";
import { useCourseAction } from "@/components/learning/course-action";
import { Button } from "@/components/ui/button";
import { api } from "@/lib/api-client";
import { API_COURSES, EVENT_LABEL, longDate, REASON_LABEL, STATUS_LABEL, type Course, type HistoryEntry } from "@/lib/courses";

/** One line under the tabs saying why the version can't be changed now, and where to act (M8.4). */
export function StatusNotice({ course, href }: { course: Course; href: string }) {
  if (course.editable || course.access !== "write") return null;
  const text: Record<string, string> = {
    submitted: "This version is waiting for YTP review, so it can't be changed.",
    in_review: "A YTP reviewer is reading this version, so it can't be changed.",
    rejected: "YTP did not approve this version. You can start a new version from it.",
    published: "This version is published and can't change. To change the course, start a new version.",
    unpublished: "This version is not published. Publish it again, or start a new version to change it.",
  };
  const message = text[course.version.status];
  if (!message) return null;
  return (
    <FormMessage tone="info">
      {message}{" "}
      <Link href={href} className="font-medium underline underline-offset-2">
        Open the Review tab
      </Link>
    </FormMessage>
  );
}

/**
 * The author's side of review (M8.4 §4.4): what is missing (V2), sending and withdrawing (V3), new versions
 * (V5, V10), unpublishing and publishing again (V11), and the history with the YTP reviewer's messages (V8).
 */
export function CourseReviewPanel({ course, history: initialHistory, onChange }: { course: Course; history: HistoryEntry[]; onChange: (c: Course) => void }) {
  const action = useCourseAction();
  const [history, setHistory] = useState(initialHistory);
  const path = `${API_COURSES}/${course.id}`;

  function step(url: string, body: Record<string, unknown> | undefined, done: string) {
    void action.run(async () => {
      onChange((await api.post<{ data: Course }>(`${path}/${url}`, body)).data);
      setHistory((await api.get<{ data: HistoryEntry[] }>(`${path}/history`)).data);
      return done;
    });
  }

  const status = course.version.status;
  const latestMessage = history.find((h) => h.message && h.version_no === course.version.version_no && (h.event === "changes_requested" || h.event === "rejected"));

  return (
    <div className="space-y-6">
      {action.message && <FormMessage tone={action.message.tone}>{action.message.text}</FormMessage>}
      {action.errors.readiness && <FormMessage tone="error">{action.errors.readiness}</FormMessage>}

      <section aria-labelledby="review-status" className="space-y-3 rounded-xl border bg-card p-4 sm:p-6">
        <h2 id="review-status" className="font-semibold">
          Version {course.version.version_no}: {STATUS_LABEL[status] ?? status}
        </h2>
        {course.version.submitted_at && (status === "submitted" || status === "in_review") && <p className="text-sm">Sent on {longDate(course.version.submitted_at)}. YTP tells you when it has decided.</p>}
        {latestMessage && (status === "changes_requested" || status === "rejected") && (
          <div className="rounded-md border-l-4 border-primary bg-muted/50 p-3 text-sm">
            <p className="font-medium">Message from the YTP reviewer</p>
            <p className="whitespace-pre-line">{latestMessage.message}</p>
          </div>
        )}
        {course.published && <p className="text-sm text-muted-foreground">{publishedLine(course)}</p>}
        {course.published?.status === "published" && (
          <p className="text-sm">
            <Link href={`/learning/${course.slug}`} className="inline-flex min-h-11 items-center text-primary underline underline-offset-2">
              View in the catalogue
            </Link>
          </p>
        )}

        {course.can.submit && (
          <div className="space-y-3">
            {course.readiness.length > 0 ? (
              <>
                <p className="text-sm">Before you can send this version for review:</p>
                <ul aria-label="Still to do" className="list-disc space-y-1 pl-5 text-sm">
                  {course.readiness.map((r, i) => (
                    <li key={`${r.key}-${i}`}>{r.message}</li>
                  ))}
                </ul>
              </>
            ) : (
              <p className="text-sm">Everything YTP needs is in place. Once sent, this version can&apos;t be changed unless you take it back.</p>
            )}
            <Button type="button" className="min-h-11" disabled={action.pending || course.readiness.length > 0} onClick={() => step("submit", { revision: course.version.revision }, "Sent for review.")}>
              Send for review
            </Button>
          </div>
        )}
        <div className="flex flex-wrap gap-3">
          {course.can.withdraw && (
            <Button type="button" variant="outline" className="min-h-11" disabled={action.pending} onClick={() => step("withdraw", undefined, "Taken back from review. You can change it again.")}>
              Take it back from review
            </Button>
          )}
          {course.can.start_version && (
            <Button type="button" className="min-h-11" disabled={action.pending} onClick={() => step("versions", undefined, "A new version is ready to change. Confirm the rights again before you send it.")}>
              Make changes (start version {Math.max(course.version.version_no, course.published?.version_no ?? 0) + 1})
            </Button>
          )}
          {course.can.unpublish && (
            <Button
              type="button"
              variant="outline"
              className="min-h-11"
              disabled={action.pending}
              onClick={() => {
                if (window.confirm("Unpublish this course? New learners won't be able to join it. You can publish it again later.")) step("unpublish", undefined, "Unpublished.");
              }}
            >
              Unpublish
            </Button>
          )}
          {course.can.republish && (
            <Button type="button" variant="outline" className="min-h-11" disabled={action.pending} onClick={() => step("republish", undefined, "Published again.")}>
              Publish again
            </Button>
          )}
        </div>
      </section>

      <section aria-labelledby="review-history" className="space-y-3">
        <h2 id="review-history" className="font-semibold">
          History
        </h2>
        {history.length === 0 ? (
          <p className="text-sm text-muted-foreground">Nothing yet.</p>
        ) : (
          <ol aria-label="Course history" className="divide-y rounded-xl border bg-card">
            {history.map((h) => (
              <li key={h.id} className="space-y-1 p-4 text-sm">
                <p>
                  <span className="font-medium">{EVENT_LABEL[h.event] ?? h.event}</span>
                  {h.reason && ` ${REASON_LABEL[h.reason] ?? ""}`} · version {h.version_no} · {h.by} · {longDate(h.at)}
                </p>
                {h.message && <p className="whitespace-pre-line text-muted-foreground">{h.message}</p>}
              </li>
            ))}
          </ol>
        )}
      </section>
    </div>
  );
}

function publishedLine(course: Course): string {
  const p = course.published!;
  if (p.status === "published") {
    return `Version ${p.version_no} is published${p.published_at ? ` since ${longDate(p.published_at)}` : ""}. Learners will find it when the Learning Centre opens.`;
  }
  if (p.status === "unpublished") return `Version ${p.version_no} is not published. New learners can't join it.`;
  return `Version ${p.version_no} was replaced by a newer version.`;
}
