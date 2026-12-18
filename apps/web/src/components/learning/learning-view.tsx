"use client";

import { CheckCircle2Icon, CircleIcon, ExternalLinkIcon, FileTextIcon, PlayCircleIcon } from "lucide-react";
import { useState } from "react";

import { FormMessage } from "@/components/forms/form-parts";
import { CertificatePanel } from "@/components/learning/certificate-panel";
import { LearningReportPanel } from "@/components/learning/learning-safety";
import { PlainText } from "@/components/learning/course-preview";
import { ProgressBar } from "@/components/learning/my-learning";
import { Badge } from "@/components/ui/badge";
import { Button, buttonVariants } from "@/components/ui/button";
import { api, describeError } from "@/lib/api-client";
import { ITEM_KIND_LABEL, LEVEL_LABEL, quizRules } from "@/lib/courses";
import { accessNotice, allItems, API_ENROLMENTS, attemptHref, ENROLMENT_STATUS_LABEL, learningViewHref, quizStanding, type Enrolment, type LearnerItem, type QuizAttempt } from "@/lib/enrolments";
import { goTo } from "@/lib/navigation";

const link = "inline-flex min-h-11 items-center gap-2 text-sm text-primary underline underline-offset-2";

function siteOf(url: string): string {
  try {
    return new URL(url).hostname.replace(/^www\./, "");
  } catch {
    return url;
  }
}

/**
 * The learning view (M8.6 A4 to A7, A9, A10): the course's items in order, each with "Mark as done". Opening a file
 * or a link never marks it done (A4); the server works out progress and completion (A6). First data comes from the
 * server page (D-166); every action returns the whole enrolment.
 */
export function LearningView({ initial }: { initial: Enrolment }) {
  const [e, setE] = useState(initial);
  const [busy, setBusy] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [said, setSaid] = useState<string | null>(null);
  const [confirmLeave, setConfirmLeave] = useState(false);
  const base = `${API_ENROLMENTS}/${e.id}`;
  const open = e.access === "full";
  const canMark = open && e.status === "active";
  const done = new Set(e.done_item_ids);
  const notice = accessNotice(e);
  const items = allItems(e.modules);
  const position = new Map(items.map((i, n) => [i.id, n + 1]));

  async function run(key: string, action: () => Promise<{ data: Enrolment }>, message?: (next: Enrolment) => string | null) {
    setBusy(key);
    setError(null);
    setSaid(null);
    try {
      const next = (await action()).data;
      setE(next);
      setSaid(message?.(next) ?? null);
    } catch (err) {
      setError(describeError(err));
    } finally {
      setBusy(null);
    }
  }

  const mark = (item: LearnerItem) =>
    run(item.id, () => api.post(`${base}/items/${item.id}/complete`), (next) => (next.status === "completed" && e.status !== "completed" ? "Well done: you completed this course." : `Marked as done: ${item.title}.`));
  const undo = (item: LearnerItem) => run(item.id, () => api.delete(`${base}/items/${item.id}/complete`), () => `No longer marked as done: ${item.title}.`);
  const leave = () => run("leave", () => api.post(`${base}/withdraw`), () => "You left this course. Your progress is kept if you come back to this version.");

  async function openFile(item: LearnerItem) {
    setBusy(`file-${item.id}`);
    setError(null);
    try {
      const { data } = await api.post<{ data: { url: string } }>(`${base}/items/${item.id}/file-link`);
      window.open(data.url, "_blank", "noopener");
    } catch (err) {
      setError(describeError(err));
    } finally {
      setBusy(null);
    }
  }

  /** M8.7: start an attempt (or carry on with the open one) and open the quiz page. */
  async function startQuiz(item: LearnerItem) {
    setBusy(`quiz-${item.id}`);
    setError(null);
    try {
      const { data } = await api.post<{ data: QuizAttempt }>(`${base}/items/${item.id}/attempts`);
      goTo(attemptHref(e.id, data.id));
    } catch (err) {
      setError(describeError(err));
      setBusy(null);
    }
  }

  const v = e.version;
  return (
    <div className="space-y-6">
      <header className="space-y-2">
        <div className="flex flex-wrap items-center gap-2 text-sm">
          <Badge variant={e.status === "completed" ? "default" : "secondary"}>{ENROLMENT_STATUS_LABEL[e.status]}</Badge>
          <span className="text-muted-foreground">
            {e.course.provider}
            {v.level && ` · ${LEVEL_LABEL[v.level] ?? v.level}`} · version {e.version_no}
          </span>
        </div>
        <ProgressBar percent={e.progress.percent} label="Your progress" />
        <p className="text-sm">
          {e.progress.required === 0 ? "This course has no required items." : `${e.progress.done} of ${e.progress.required} required items done (${e.progress.percent}%).`}
          {e.status === "completed" && " You completed this course."}
        </p>
        {notice && <FormMessage tone="info">{notice}</FormMessage>}
        {e.access === "left" && (
          // A plain link (full load): a copy of the course page kept from earlier would still say Continue.
          <a href={`/app/learning/${e.course.slug}`} className={link}>
            Go to the course page to enrol again
          </a>
        )}
        {canMark && e.continue_item_id && (
          <a href={`#item-${e.continue_item_id}`} className={buttonVariants({ className: "min-h-11" })}>
            Continue with item {position.get(e.continue_item_id)} of {items.length}
          </a>
        )}
      </header>

      {/* M8.8 (L1, L12): the certificate or record of a completed course. */}
      {e.status === "completed" && <CertificatePanel enrolmentId={e.id} certificate={e.certificate} canGet={e.can_get} defaultName={e.default_name} reload={learningViewHref(e.id)} />}

      <div className="space-y-2">
        {said && <FormMessage tone="success">{said}</FormMessage>}
        {error && <FormMessage tone="error">{error}</FormMessage>}
      </div>

      {e.modules.map((m, mi) => (
        <section key={m.id} aria-label={`Module ${mi + 1}: ${m.title}`} className="space-y-3">
          <h2 className="text-lg font-semibold break-words text-brand-navy">
            Module {mi + 1}: {m.title}
          </h2>
          {m.summary && <p className="text-sm text-muted-foreground">{m.summary}</p>}
          {m.lessons.map((l) => (
            <div key={l.id} className="space-y-3 border-l-2 pl-4">
              <h3 className="font-medium break-words">{l.title}</h3>
              {l.summary && <p className="text-sm text-muted-foreground">{l.summary}</p>}
              <ol className="space-y-3">
                {l.items.map((item) => {
                  const isDone = done.has(item.id);
                  return (
                    <li key={item.id} id={`item-${item.id}`} className="scroll-mt-24">
                      <article aria-label={`${ITEM_KIND_LABEL[item.kind]}: ${item.title}`} className="space-y-3 rounded-lg border bg-card p-4">
                        <div className="flex flex-wrap items-baseline justify-between gap-2">
                          <h4 className="flex items-center gap-2 font-medium break-words">
                            {isDone ? <CheckCircle2Icon aria-hidden className="size-4 shrink-0 text-primary" /> : <CircleIcon aria-hidden className="size-4 shrink-0 text-muted-foreground" />}
                            {item.title}
                          </h4>
                          <span className="text-xs text-muted-foreground">
                            {ITEM_KIND_LABEL[item.kind]} · {item.required ? "Required" : "Optional"}
                            {isDone && " · Done"}
                          </span>
                        </div>
                        {open && <ItemBody item={item} busy={busy === `file-${item.id}`} onFile={() => openFile(item)} />}
                        {item.kind === "quiz" && item.quiz && <QuizActions enrolment={e.id} item={item} canStart={canMark} busy={busy === `quiz-${item.id}`} disabled={busy !== null} onStart={() => startQuiz(item)} />}
                        {canMark && item.kind !== "quiz" && (
                          <div>
                            {isDone ? (
                              <Button type="button" variant="outline" className="min-h-11" aria-label={`Undo: ${item.title}`} disabled={busy !== null} onClick={() => undo(item)}>
                                Undo
                              </Button>
                            ) : (
                              <Button type="button" className="min-h-11" aria-label={`Mark as done: ${item.title}`} disabled={busy !== null} onClick={() => mark(item)}>
                                {busy === item.id ? "Saving…" : "Mark as done"}
                              </Button>
                            )}
                          </div>
                        )}
                      </article>
                    </li>
                  );
                })}
              </ol>
            </div>
          ))}
        </section>
      ))}

      {e.report_targets && (
        <LearningReportPanel
          courseId={e.report_targets.course_id}
          providerId={e.report_targets.provider_id}
          providerName={e.course.provider}
          items={items.map((i) => ({ id: i.id, title: i.title }))}
        />
      )}

      {e.status === "active" && (
        <section aria-labelledby="leave-heading" className="space-y-2 rounded-xl border p-4">
          <h2 id="leave-heading" className="font-semibold">
            Leave this course
          </h2>
          <p className="text-sm text-muted-foreground">You can come back later. If the course hasn&apos;t changed, your progress is still there.</p>
          {confirmLeave ? (
            <div className="flex flex-wrap gap-2">
              <Button type="button" variant="destructive" className="min-h-11" disabled={busy !== null} onClick={leave}>
                Yes, leave the course
              </Button>
              <Button type="button" variant="outline" className="min-h-11" onClick={() => setConfirmLeave(false)}>
                Stay
              </Button>
            </div>
          ) : (
            <Button type="button" variant="outline" className="min-h-11" onClick={() => setConfirmLeave(true)}>
              Leave the course
            </Button>
          )}
        </section>
      )}
    </div>
  );
}

function ItemBody({ item, busy, onFile }: { item: LearnerItem; busy: boolean; onFile: () => void }) {
  // M8.10 (N8): content withheld; finishing is never blocked.
  if (item.hidden_by_ytp) return <p className="text-sm text-muted-foreground">YTP has hidden this item while it is checked. You can still mark it as done.</p>;
  if (item.kind === "text") return item.body ? <PlainText text={item.body} /> : null;
  if (item.kind === "file" && item.file) {
    return (
      <div className="space-y-1">
        <p className="flex items-center gap-2 text-sm">
          <FileTextIcon aria-hidden className="size-4 shrink-0" />
          <span className="break-all">{item.file.name ?? "File"}</span>
        </p>
        {item.file.available ? (
          <Button type="button" variant="outline" className="min-h-11" aria-label={`${item.file.mode === "download" ? "Download the file" : "Open the file"}: ${item.title}`} disabled={busy} onClick={onFile}>
            {item.file.mode === "download" ? "Download the file" : "Open the file"}
          </Button>
        ) : (
          <p className="text-sm text-muted-foreground">This file can&apos;t be opened at the moment.</p>
        )}
      </div>
    );
  }
  if ((item.kind === "video" || item.kind === "link") && item.url) {
    return (
      <>
        {item.summary && <PlainText text={item.summary} />}
        <a href={item.url} target="_blank" rel={item.kind === "link" ? "noopener noreferrer nofollow" : "noopener noreferrer"} className={link}>
          {item.kind === "video" ? <PlayCircleIcon aria-hidden className="size-4" /> : <ExternalLinkIcon aria-hidden className="size-4" />}
          {item.kind === "video" ? `Watch on ${item.video_host ?? siteOf(item.url)} (opens another website)` : `Opens another website: ${siteOf(item.url)}`}
        </a>
      </>
    );
  }
  return null;
}

/** M8.7 (K5 to K7, K9): a quiz's rules, the learner's standing, and Start, Continue or the last result. */
function QuizActions({ enrolment, item, canStart, busy, disabled, onStart }: { enrolment: string; item: LearnerItem; canStart: boolean; busy: boolean; disabled: boolean; onStart: () => void }) {
  const q = item.quiz!;
  const canTry = canStart && !q.passed && !q.out_of_attempts && q.questions > 0;
  const label = q.open_attempt_id ? "Continue the quiz" : q.attempts_used > 0 ? "Try again" : "Start the quiz";
  return (
    <div className="space-y-2">
      <p className="text-sm">
        {quizRules(q)} · {q.questions === 1 ? "1 question" : `${q.questions} questions`}
      </p>
      <p className="text-sm font-medium">{quizStanding(q)}</p>
      <div className="flex flex-wrap gap-2">
        {canTry && (
          <Button type="button" className="min-h-11" aria-label={`${label}: ${item.title}`} disabled={disabled} onClick={onStart}>
            {busy ? "Opening…" : label}
          </Button>
        )}
        {q.last_attempt_id && (
          // A plain link (full load), like the rest of the learning pages.
          <a href={attemptHref(enrolment, q.last_attempt_id)} className={link} aria-label={`See your last result: ${item.title}`}>
            See your last result
          </a>
        )}
      </div>
    </div>
  );
}
