"use client";

import Link from "next/link";
import { useState, type FormEvent } from "react";

import { FormMessage } from "@/components/forms/form-parts";
import { Button } from "@/components/ui/button";
import { ApiError, api, describeError } from "@/lib/api-client";
import {
  CHECKIN_LABEL,
  FEEDBACK_SCORE_LABEL,
  MONITORING_COUNT_LABEL,
  shortDate,
  shortDateTime,
  type CheckinAnswer,
  type FeedbackScore,
  type FeedbackSummary,
  type MonitoringOverview,
  type MonitoringSettings,
  type OpenCheckin,
  type PendingFeedback,
} from "@/lib/mentorship";

import { Section } from "./mentee-mentorship";

type Result = { tone: "success" | "error"; text: string } | null;
const area = "w-full rounded-md border bg-background px-3 py-2 text-sm";
const SCORES: FeedbackScore[] = ["useful", "respectful", "relevant", "reliable"];

function firstError(e: unknown): string {
  if (e instanceof ApiError && e.status === 422) {
    for (const f of ["useful", "respectful", "relevant", "reliable", "objectives_met", "comment", "answer", "note", "nudge_days", "flag_days", "checkin_days", "session", "mentorship"]) {
      const msg = e.field(f);
      if (msg) return msg;
    }
    return "Please check the form.";
  }
  return describeError(e);
}

/* Transparency (T16) ----------------------------------------------------------------------------------------- */

/** Plain words on what YTP monitors and who sees it. [Legal]: the lawful-basis wording is to be checked. */
export function MonitoringTransparency({ role }: { role: "mentor" | "mentee" }) {
  return (
    <aside aria-label="What YTP monitors" className="rounded-lg border bg-muted/40 p-4 text-sm">
      <h2 className="font-semibold">What YTP monitors</h2>
      <ul className="mt-2 list-disc space-y-1 pl-5">
        <li>YTP counts when something last happened in a mentorship (a message, session, milestone or note), never what was written. After a quiet spell both of you get a friendly reminder.</li>
        {role === "mentee" ? (
          <li>Every few weeks YTP asks you how your mentorship is going. Only the YTP team reads your answer, never your mentor. You can skip it.</li>
        ) : (
          <li>Every few weeks YTP asks mentees how their mentorship is going. Only the YTP team reads the answers.</li>
        )}
        <li>Feedback after sessions is private. The person it is about never sees individual answers or comments; mentors see only averages once several mentees have answered.</li>
        <li>YTP safeguarding staff can read a mentorship only while a report about it is open, and every opening is recorded. Private notes are never read by anyone but their author.</li>
      </ul>
    </aside>
  );
}

/* Feedback (T10) --------------------------------------------------------------------------------------------- */

function ScoreFields({ prefix }: { prefix: string }) {
  return (
    <>
      {SCORES.map((s) => (
        <fieldset key={s} className="space-y-1">
          <legend className="font-medium">
            {FEEDBACK_SCORE_LABEL[s]} <span className="font-normal text-muted-foreground">(1 = not at all, 5 = very)</span>
          </legend>
          <div className="flex flex-wrap gap-2">
            {[1, 2, 3, 4, 5].map((n) => (
              <label key={n} className="flex min-h-11 min-w-11 items-center justify-center gap-1 rounded-md border px-2">
                <input type="radio" name={`${prefix}-${s}`} value={n} required className="size-4" aria-label={`${n} for ${FEEDBACK_SCORE_LABEL[s]}`} />
                <span aria-hidden="true">{n}</span>
              </label>
            ))}
          </div>
        </fieldset>
      ))}
    </>
  );
}

function readScores(f: FormData, prefix: string): Record<FeedbackScore, number> {
  return Object.fromEntries(SCORES.map((s) => [s, Number(f.get(`${prefix}-${s}`))])) as Record<FeedbackScore, number>;
}

/** Private feedback after completed sessions and at the end of a mentorship, loaded by the server page. */
export function MentorshipFeedbackPanel({ mentorshipId, initial, other }: { mentorshipId: string; initial: PendingFeedback; other: string }) {
  const [pending, setPending] = useState(initial);
  const [busy, setBusy] = useState(false);
  const [result, setResult] = useState<Result>(null);
  const [openId, setOpenId] = useState<string | null>(null);

  async function submit(e: FormEvent<HTMLFormElement>, target: { session?: string }) {
    e.preventDefault();
    const f = new FormData(e.currentTarget);
    const prefix = target.session ?? "end";
    const body = { ...readScores(f, prefix), comment: String(f.get(`${prefix}-comment`) ?? "").trim() || null, ...(target.session ? {} : { objectives_met: f.get("end-objectives") }) };
    setBusy(true);
    setResult(null);
    try {
      await api.post(target.session ? `/mentorship/sessions/${target.session}/feedback` : `/mentorship/mentorships/${mentorshipId}/feedback`, body);
      setPending(await api.get<{ data: PendingFeedback }>(`/mentorship/mentorships/${mentorshipId}/feedback`).then((r) => r.data));
      setOpenId(null);
      setResult({ tone: "success", text: `Thank you. Your feedback is private: ${other} will not see it.` });
    } catch (err) {
      setResult({ tone: "error", text: firstError(err) });
    } finally {
      setBusy(false);
    }
  }

  if (pending.sessions.length === 0 && !pending.end && !result) return null;
  return (
    <Section id="feedback" title="Private feedback" description={`Optional and private: ${other} never sees your answers or comments. It helps YTP keep mentorship safe and useful.`}>
      {result && (
        <div className="mb-4">
          <FormMessage tone={result.tone}>{result.text}</FormMessage>
        </div>
      )}
      <ul className="space-y-3 text-sm">
        {pending.sessions.map((s) => (
          <li key={s.id} className="rounded-lg border p-4">
            <p className="font-medium">
              {s.title} · {shortDateTime(s.starts_at)}
            </p>
            {openId === s.id ? (
              <form aria-label={`Feedback on the session of ${shortDateTime(s.starts_at)}`} className="mt-3 space-y-3" onSubmit={(e) => submit(e, { session: s.id })}>
                <ScoreFields prefix={s.id} />
                <label htmlFor={`${s.id}-comment`} className="block font-medium">
                  Anything else (optional)
                </label>
                <textarea id={`${s.id}-comment`} name={`${s.id}-comment`} maxLength={1000} className={`${area} min-h-20`} />
                <Button type="submit" className="min-h-11" disabled={busy}>
                  Send feedback
                </Button>
              </form>
            ) : (
              <Button type="button" variant="outline" className="mt-2 min-h-11" onClick={() => setOpenId(s.id)}>
                Give feedback on {s.title}
              </Button>
            )}
          </li>
        ))}
        {pending.end && (
          <li className="rounded-lg border p-4">
            <p className="font-medium">The whole mentorship</p>
            {openId === "end" ? (
              <form aria-label="Feedback on the whole mentorship" className="mt-3 space-y-3" onSubmit={(e) => submit(e, {})}>
                <ScoreFields prefix="end" />
                <fieldset className="space-y-1">
                  <legend className="font-medium">Were the objectives met?</legend>
                  <div className="flex flex-wrap gap-2">
                    {(["yes", "partly", "no"] as const).map((v) => (
                      <label key={v} className="flex min-h-11 items-center gap-2 rounded-md border px-3">
                        <input type="radio" name="end-objectives" value={v} required className="size-4" /> {v === "yes" ? "Yes" : v === "partly" ? "Partly" : "No"}
                      </label>
                    ))}
                  </div>
                </fieldset>
                <label htmlFor="end-comment" className="block font-medium">
                  Anything else (optional)
                </label>
                <textarea id="end-comment" name="end-comment" maxLength={1000} className={`${area} min-h-20`} />
                <Button type="submit" className="min-h-11" disabled={busy}>
                  Send feedback
                </Button>
              </form>
            ) : (
              <Button type="button" variant="outline" className="mt-2 min-h-11" onClick={() => setOpenId("end")}>
                Give feedback on the whole mentorship
              </Button>
            )}
          </li>
        )}
      </ul>
    </Section>
  );
}

/** The mentor's own summary: averages only, after enough mentees answered (T10). */
export function FeedbackSummaryCard({ summary }: { summary: FeedbackSummary }) {
  return (
    <Section id="feedback-summary" title="Feedback from your mentees" description="Averages of private feedback from mentees, 1 to 5. Individual answers and comments are never shown.">
      {summary.shown && summary.averages ? (
        <>
          <dl className="grid gap-2 text-sm sm:grid-cols-2">
            {SCORES.map((s) => (
              <div key={s} className="rounded-md border p-3">
                <dt className="text-muted-foreground">{FEEDBACK_SCORE_LABEL[s]}</dt>
                <dd className="text-lg font-semibold">{summary.averages![s].toFixed(1)}</dd>
              </div>
            ))}
          </dl>
          <p className="mt-2 text-sm text-muted-foreground">From {summary.answers} answers.</p>
        </>
      ) : (
        <p className="text-sm">
          A summary appears once at least {summary.needs.answers} answers from {summary.needs.people} different mentees have come in, so nobody can tell who said what.
        </p>
      )}
    </Section>
  );
}

/* Check-ins (T12) -------------------------------------------------------------------------------------------- */

export function CheckinCards({ initial }: { initial: OpenCheckin[] }) {
  const [rows, setRows] = useState(initial);
  const [busy, setBusy] = useState(false);
  const [result, setResult] = useState<Result>(null);

  async function send(id: string, answer: CheckinAnswer | null, comment: string | null) {
    setBusy(true);
    setResult(null);
    try {
      await api.post(`/mentorship/check-ins/${id}`, { answer, comment });
      setRows((r) => r.filter((c) => c.id !== id));
      setResult({
        tone: "success",
        text: answer === null ? "Skipped. YTP will ask again in a few weeks." : "Thank you. Only the YTP team reads your answer.",
      });
    } catch (err) {
      setResult({ tone: "error", text: firstError(err) });
    } finally {
      setBusy(false);
    }
  }

  function submit(e: FormEvent<HTMLFormElement>, id: string) {
    e.preventDefault();
    const f = new FormData(e.currentTarget);
    void send(id, f.get(`answer-${id}`) as CheckinAnswer, String(f.get(`comment-${id}`) ?? "").trim() || null);
  }

  if (rows.length === 0 && !result) return null;
  return (
    <Section id="check-ins" title="How is your mentorship going?" description="Only the YTP team reads your answer, never your mentor. You can skip it.">
      {result && (
        <div className="mb-4">
          <FormMessage tone={result.tone}>{result.text}</FormMessage>
        </div>
      )}
      <ul className="space-y-3 text-sm">
        {rows.map((c) => (
          <li key={c.id}>
            <form aria-label={`Check-in about your mentorship with ${c.mentor}`} className="space-y-3 rounded-lg border p-4" onSubmit={(e) => submit(e, c.id)}>
              <fieldset>
                <legend className="mb-1 font-medium">Your mentorship with {c.mentor}</legend>
                <div className="flex flex-wrap gap-2">
                  {(Object.keys(CHECKIN_LABEL) as CheckinAnswer[]).map((a) => (
                    <label key={a} className="flex min-h-11 items-center gap-2 rounded-md border px-3">
                      <input type="radio" name={`answer-${c.id}`} value={a} required className="size-4" /> {CHECKIN_LABEL[a]}
                    </label>
                  ))}
                </div>
              </fieldset>
              <label htmlFor={`comment-${c.id}`} className="block font-medium">
                Anything to add (optional)
              </label>
              <textarea id={`comment-${c.id}`} name={`comment-${c.id}`} maxLength={500} className={`${area} min-h-20`} />
              <p className="text-muted-foreground">If you feel unsafe, use &quot;Report&quot; on the mentorship page instead: the safeguarding team reads every report.</p>
              <div className="flex flex-wrap gap-3">
                <Button type="submit" className="min-h-11" disabled={busy}>
                  Send answer
                </Button>
                <Button type="button" variant="outline" className="min-h-11" disabled={busy} onClick={() => void send(c.id, null, null)}>
                  Skip this time
                </Button>
              </div>
            </form>
          </li>
        ))}
      </ul>
    </Section>
  );
}

/* Staff: monitoring (T14) and settings (T15) ------------------------------------------------------------------- */

export function MonitoringScreen({ initial }: { initial: MonitoringOverview }) {
  const [data, setData] = useState(initial);
  const [busy, setBusy] = useState(false);
  const [result, setResult] = useState<Result>(null);

  async function followUp(e: FormEvent<HTMLFormElement>, id: string) {
    e.preventDefault();
    const note = String(new FormData(e.currentTarget).get("follow_up_note") ?? "").trim();
    setBusy(true);
    setResult(null);
    try {
      setData((await api.post<{ data: MonitoringOverview }>(`/admin/mentorship/monitoring/check-ins/${id}/follow-up`, { note })).data);
      setResult({ tone: "success", text: "Follow-up recorded. The mentee has been sent a message on how to report a concern." });
    } catch (err) {
      setResult({ tone: "error", text: firstError(err) });
    } finally {
      setBusy(false);
    }
  }

  return (
    <div className="space-y-6">
      <Section id="counts" title="Mentorship at a glance" description="Counts and states only. Nothing here shows what anyone wrote.">
        <dl className="grid gap-2 text-sm sm:grid-cols-3">
          {(Object.keys(MONITORING_COUNT_LABEL) as (keyof MonitoringOverview["counts"])[]).map((k) => (
            <div key={k} className="rounded-md border p-3">
              <dt className="text-muted-foreground">{MONITORING_COUNT_LABEL[k]}</dt>
              <dd className="text-lg font-semibold">{data.counts[k]}</dd>
            </div>
          ))}
        </dl>
      </Section>

      <Section id="checkin-alerts" title="Check-in alerts" description="Mentees who said their mentorship is not going well. Record a follow-up once you have contacted them.">
        {result && (
          <div className="mb-4">
            <FormMessage tone={result.tone}>{result.text}</FormMessage>
          </div>
        )}
        {data.checkin_alerts.length === 0 ? (
          <p className="text-sm">No check-in alerts.</p>
        ) : (
          <ul className="space-y-3 text-sm">
            {data.checkin_alerts.map((a) => (
              <li key={a.id}>
                <article aria-label={`Check-in alert from ${a.mentee}`} className="space-y-2 rounded-lg border p-4">
                  <p className="font-medium">
                    {a.mentee} (mentee) with {a.mentor} · {a.answered_at ? shortDateTime(a.answered_at) : ""}
                  </p>
                  {a.comment && <p className="break-words">&ldquo;{a.comment}&rdquo;</p>}
                  <Link href={`/app/admin/mentorship/monitoring/${a.mentorship_id}`} className="inline-flex min-h-11 items-center text-primary underline underline-offset-2">
                    Monitoring detail for {a.mentee}
                  </Link>
                  <form aria-label={`Record a follow-up for ${a.mentee}`} className="space-y-2" onSubmit={(e) => followUp(e, a.id)}>
                    <label htmlFor={`follow-${a.id}`} className="block font-medium">
                      What you did
                    </label>
                    <textarea id={`follow-${a.id}`} name="follow_up_note" required maxLength={500} className={`${area} min-h-16`} />
                    <Button type="submit" className="min-h-11" disabled={busy}>
                      Record follow-up
                    </Button>
                  </form>
                </article>
              </li>
            ))}
          </ul>
        )}
      </Section>

      <Section id="flagged" title="Quiet individual mentorships" description="Active mentorships outside programmes with no activity for longer than the flag setting. Programme managers see their own.">
        {data.flagged.length === 0 ? (
          <p className="text-sm">No flagged mentorships.</p>
        ) : (
          <ul className="space-y-2 text-sm">
            {data.flagged.map((f) => (
              <li key={f.id} className="rounded-md border p-3">
                {f.mentor} (mentor) and {f.mentee} (mentee) · last activity {shortDate(f.last_activity_at)} · flagged {shortDate(f.flagged_at)}
                <div>
                  <Link href={`/app/admin/mentorship/monitoring/${f.id}`} className="inline-flex min-h-11 items-center text-primary underline underline-offset-2">
                    Monitoring detail: {f.mentor} and {f.mentee}
                  </Link>
                </div>
              </li>
            ))}
          </ul>
        )}
      </Section>
    </div>
  );
}

export function MonitoringSettingsForm({ initial }: { initial: MonitoringSettings }) {
  const [values, setValues] = useState(initial);
  const [busy, setBusy] = useState(false);
  const [result, setResult] = useState<Result>(null);
  const fields: { key: keyof MonitoringSettings; label: string; min: number; max: number }[] = [
    { key: "nudge_days", label: "Nudge after (days without activity)", min: 7, max: 60 },
    { key: "flag_days", label: "Flag after (days without activity)", min: 14, max: 120 },
    { key: "checkin_days", label: "Ask mentees to check in every (days)", min: 14, max: 90 },
  ];

  async function save(e: FormEvent) {
    e.preventDefault();
    setBusy(true);
    setResult(null);
    try {
      setValues((await api.put<{ data: MonitoringSettings }>("/admin/mentorship/settings", values)).data);
      setResult({ tone: "success", text: "Settings saved. They apply from the next daily round." });
    } catch (err) {
      setResult({ tone: "error", text: firstError(err) });
    } finally {
      setBusy(false);
    }
  }

  return (
    <form aria-label="Monitoring thresholds" className="space-y-4 text-sm" onSubmit={save}>
      {result && <FormMessage tone={result.tone}>{result.text}</FormMessage>}
      {fields.map((f) => (
        <div key={f.key} className="space-y-1">
          <label htmlFor={f.key} className="font-medium">
            {f.label}
          </label>
          <input
            id={f.key}
            type="number"
            min={f.min}
            max={f.max}
            required
            value={values[f.key]}
            onChange={(e) => setValues({ ...values, [f.key]: Number(e.target.value) })}
            className="h-11 w-32 rounded-md border bg-background px-3"
          />
          <p className="text-muted-foreground">
            {f.min} to {f.max}.
          </p>
        </div>
      ))}
      <p className="text-muted-foreground">Flag days must be more than nudge days.</p>
      <Button type="submit" className="min-h-11" disabled={busy}>
        Save settings
      </Button>
    </form>
  );
}
