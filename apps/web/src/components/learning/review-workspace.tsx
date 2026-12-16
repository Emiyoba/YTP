"use client";

import { useState, type FormEvent } from "react";

import { FormMessage } from "@/components/forms/form-parts";
import { useCourseAction } from "@/components/learning/course-action";
import { CoursePreview } from "@/components/learning/course-preview";
import { Button } from "@/components/ui/button";
import { Label } from "@/components/ui/label";
import { api } from "@/lib/api-client";
import { API_REVIEWS, EVENT_LABEL, longDate, REASON_LABEL, SCAN_LABEL, STATUS_LABEL, type CourseItem, type ReviewDetail } from "@/lib/courses";

const CHANGE_LABEL = { added: "Added", removed: "Removed", changed: "Changed", moved: "Moved" } as const;
const PART_LABEL = { module: "Module", lesson: "Lesson", item: "Item" } as const;

/**
 * One version under review (M8.4 §4.4): the course as learners will see it, its files, the rights declaration,
 * "What changed" (V14), the history, and the reviewer's actions (V1, V7 to V9). First data from the server page.
 */
export function ReviewWorkspace({ initial }: { initial: ReviewDetail }) {
  const [d, setD] = useState(initial);
  const [decided, setDecided] = useState<string | null>(null);
  const action = useCourseAction();
  const v = d.version;
  const files = d.modules.flatMap((m) => m.lessons.flatMap((l) => l.items.filter((i): i is CourseItem & { file: NonNullable<CourseItem["file"]> } => i.file !== null)));

  function move(url: string, body: Record<string, unknown> | undefined, done: string) {
    void action.run(async () => {
      setD((await api.post<{ data: ReviewDetail }>(`${API_REVIEWS}/${d.id}/${url}`, body)).data);
      return done;
    });
  }

  async function openFile(documentId: string) {
    const link = await api.post<{ data: { url: string } }>(`${API_REVIEWS}/${d.id}/files/${documentId}/link`);
    window.open(link.data.url, "_blank", "noopener,noreferrer");
  }

  const canAct = d.conflict === null && !d.paused;
  return (
    <div className="space-y-8">
      <section aria-labelledby="review-state" className="space-y-3 rounded-xl border bg-card p-4 sm:p-6">
        <h2 id="review-state" className="font-semibold">
          Version {v.version_no}: {STATUS_LABEL[v.status] ?? v.status}
        </h2>
        <p className="text-sm text-muted-foreground">
          {d.provider.public_name} ({d.provider.kind === "trainer" ? "individual trainer" : "organisation"}) · sent {longDate(v.submitted_at)}
          {d.reviewer && ` · ${d.mine ? "you have it" : `with ${d.reviewer}`}`}
        </p>
        {action.message && <FormMessage tone={action.message.tone}>{action.message.text}</FormMessage>}
        {decided && <FormMessage tone="success">{decided}</FormMessage>}
        {d.conflict && <FormMessage tone="info">{d.conflict} Another reviewer must review it.</FormMessage>}
        {d.paused && <FormMessage tone="info">The provider is suspended, so this course is paused. It continues if the provider is reinstated.</FormMessage>}
        {canAct && (
          <div className="flex flex-wrap gap-3">
            {v.status === "submitted" && (
              <Button type="button" className="min-h-11" disabled={action.pending} onClick={() => move("claim", undefined, "You have this course now.")}>
                Take this course
              </Button>
            )}
            {v.status === "in_review" && d.mine && (
              <Button type="button" variant="outline" className="min-h-11" disabled={action.pending} onClick={() => move("release", undefined, "Given back to the queue.")}>
                Give it back
              </Button>
            )}
            {v.status === "in_review" && !d.mine && (
              <Button
                type="button"
                variant="outline"
                className="min-h-11"
                disabled={action.pending}
                onClick={() => {
                  if (window.confirm(`Take this course over from ${d.reviewer ?? "the other reviewer"}? This is recorded.`)) move("take-over", undefined, "You have this course now.");
                }}
              >
                Take it over
              </Button>
            )}
          </div>
        )}
      </section>

      {d.changes && (
        <section aria-labelledby="review-changes" className="space-y-2 rounded-xl border bg-card p-4 sm:p-6">
          <h2 id="review-changes" className="font-semibold">
            What changed since version {d.changes.base_version_no}
          </h2>
          {d.changes.fields.length === 0 && d.changes.parts.length === 0 ? (
            <p className="text-sm">Nothing changed.</p>
          ) : (
            <ul aria-label="Changes" className="list-disc space-y-1 pl-5 text-sm">
              {d.changes.fields.length > 0 && <li>Course page: {d.changes.fields.join(", ")}</li>}
              {d.changes.parts.map((p, i) => (
                <li key={i}>
                  {CHANGE_LABEL[p.change]}: {PART_LABEL[p.part].toLowerCase()} &ldquo;{p.title}&rdquo;
                </li>
              ))}
            </ul>
          )}
        </section>
      )}

      <section aria-labelledby="review-rights" className="space-y-2 rounded-xl border bg-card p-4 sm:p-6">
        <h2 id="review-rights" className="font-semibold">
          Rights declaration
        </h2>
        <p className="text-sm">
          {v.rights.confirmed ? `Confirmed${d.rights_confirmed_by ? ` by ${d.rights_confirmed_by}` : ""} on ${longDate(v.rights.confirmed_at)}.` : "Not confirmed."}
        </p>
        <p className="text-sm whitespace-pre-line text-muted-foreground">{v.rights.third_party_material ? `Material from others: ${v.rights.third_party_material}` : "No material from others named."}</p>
      </section>

      {files.length > 0 && (
        <section aria-labelledby="review-files" className="space-y-2">
          <h2 id="review-files" className="font-semibold">
            Files
          </h2>
          <ul aria-label="Course files" className="divide-y rounded-xl border bg-card">
            {files.map((i) => (
              <li key={i.id} className="flex flex-wrap items-center justify-between gap-2 p-4 text-sm">
                <span className="min-w-0 break-words">
                  {i.title}: {i.file.name ?? "file"} · {SCAN_LABEL[i.file.scan_status]}
                </span>
                {i.file.scan_status === "clean" && (
                  <Button type="button" variant="outline" className="min-h-11" onClick={() => void openFile(i.file.document_id)}>
                    Open {i.file.name ?? "the file"}
                  </Button>
                )}
              </li>
            ))}
          </ul>
        </section>
      )}

      <section aria-labelledby="review-course" className="space-y-3">
        <h2 id="review-course" className="font-semibold">
          The course as learners will see it
        </h2>
        <div className="rounded-xl border p-4 sm:p-6">
          <CoursePreview course={d} notice={null} />
        </div>
      </section>

      {canAct && v.status === "in_review" && d.mine && <Decision
          d={d}
          onDone={(next, text) => {
            setDecided(text);
            setD(next);
          }}
        />}

      <section aria-labelledby="review-history" className="space-y-2">
        <h2 id="review-history" className="font-semibold">
          History
        </h2>
        <ol aria-label="Review history" className="divide-y rounded-xl border bg-card">
          {d.history.map((h) => (
            <li key={h.id} className="space-y-1 p-4 text-sm">
              <p>
                <span className="font-medium">{EVENT_LABEL[h.event] ?? h.event}</span>
                {h.reason && ` ${REASON_LABEL[h.reason] ?? ""}`} · version {h.version_no} · {h.by} · {longDate(h.at)}
              </p>
              {h.message && <p className="whitespace-pre-line text-muted-foreground">{h.message}</p>}
            </li>
          ))}
        </ol>
      </section>
    </div>
  );
}

/** V1, V8, V9: approve and publish with the checklist, ask for changes, or reject. */
function Decision({ d, onDone }: { d: ReviewDetail; onDone: (d: ReviewDetail, message: string) => void }) {
  const action = useCourseAction();
  const [choice, setChoice] = useState<"approve" | "request-changes" | "reject">("approve");

  function submit(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const f = new FormData(e.currentTarget);
    const message = String(f.get("review-message") ?? "").trim();
    const body =
      choice === "approve"
        ? { checklist: Object.fromEntries(d.checklist.map((c) => [c.key, f.get(`check-${c.key}`) === "on"])), message: message === "" ? null : message }
        : { message };
    void action.run(async () => {
      const next = (await api.post<{ data: ReviewDetail }>(`${API_REVIEWS}/${d.id}/${choice}`, body)).data;
      // The form goes away with the decision, so the page keeps the confirmation (as in M8.2).
      onDone(next, choice === "approve" ? "Approved and published. The provider has been told." : choice === "reject" ? "Rejected. The provider has been told." : "Changes asked for. The provider has been told.");
    });
  }

  return (
    <form aria-label="Review decision" onSubmit={submit} className="space-y-4 rounded-xl border bg-card p-4 sm:p-6" noValidate>
      <h2 className="font-semibold">Your decision</h2>
      {action.message && <FormMessage tone={action.message.tone}>{action.message.text}</FormMessage>}
      <fieldset className="space-y-1">
        <legend className="mb-1 text-sm font-medium">Decision</legend>
        {(
          [
            ["approve", "Approve and publish"],
            ["request-changes", "Ask for changes"],
            ["reject", "Reject"],
          ] as const
        ).map(([value, label]) => (
          <label key={value} className="flex min-h-11 items-center gap-2 text-sm">
            <input type="radio" name="decision" value={value} checked={choice === value} onChange={() => setChoice(value)} className="size-5" />
            {label}
          </label>
        ))}
      </fieldset>
      {choice === "approve" && (
        <fieldset className="space-y-1">
          <legend className="mb-1 text-sm font-medium">Before approving, confirm each point (wording waiting for legal advice)</legend>
          {d.checklist.map((c) => (
            <label key={c.key} className="flex min-h-11 items-start gap-2 text-sm">
              <input type="checkbox" name={`check-${c.key}`} className="mt-0.5 size-5 shrink-0" />
              <span>{c.label}</span>
            </label>
          ))}
          {action.errors.checklist && <p className="text-sm text-destructive">{action.errors.checklist}</p>}
        </fieldset>
      )}
      <div className="space-y-1.5">
        <Label htmlFor="review-message">{choice === "approve" ? "Message to the provider (optional)" : "What the provider should know (required)"}</Label>
        <textarea id="review-message" name="review-message" rows={5} maxLength={2000} className="w-full rounded-md border bg-background px-3 py-2 text-sm" aria-describedby="review-message-hint" />
        <p id="review-message-hint" className="text-xs text-muted-foreground">
          The provider sees this signed &ldquo;YTP reviewer&rdquo;, not your name. {choice === "approve" ? "" : "At least 20 characters."}
        </p>
        {action.errors.message && <p className="text-sm text-destructive">{action.errors.message}</p>}
      </div>
      <Button type="submit" className="min-h-11" disabled={action.pending}>
        {choice === "approve" ? "Approve and publish" : choice === "reject" ? "Reject this version" : "Ask for changes"}
      </Button>
    </form>
  );
}
