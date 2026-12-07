"use client";

import { useRouter } from "next/navigation";
import { useState } from "react";

import { lusakaDay } from "@/components/employer/repost-actions";
import { Field, FormMessage } from "@/components/forms/form-parts";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { ApiError, api, describeError } from "@/lib/api-client";
import type { ApplicationStatus, Interview, InterviewMode } from "@/lib/auth/types";
import { INTERVIEW_MODES, INTERVIEW_STATUS, MY_INTERVIEW_STATUS, interviewTime, isOpenInterview } from "@/lib/job-alerts";

const errorText = (e: unknown) => (e instanceof ApiError ? (Object.values(e.errors)[0]?.[0] ?? e.message) : describeError(e));

function Details({ interview, mine }: { interview: Interview; mine: boolean }) {
  const mode = INTERVIEW_MODES.find((m) => m.value === interview.mode)?.label;
  return (
    <div className="space-y-1 text-sm">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <p className="font-medium text-brand-navy">{interviewTime(interview)}</p>
        <Badge variant={interview.status === "cancelled" ? "destructive" : "outline"}>
          {(mine ? MY_INTERVIEW_STATUS : INTERVIEW_STATUS)[interview.status]}
        </Badge>
      </div>
      <p>
        {mode}
        {interview.mode === "in_person" && interview.location ? `: ${interview.location}` : ""}
        {interview.mode === "phone" ? (mine ? ": the organisation will call you" : ": you call the applicant") : ""}
      </p>
      {interview.mode === "video" && interview.video_link && isOpenInterview(interview) && (
        <p>
          <a href={interview.video_link} target="_blank" rel="noopener noreferrer" className="inline-flex min-h-11 items-center break-all text-primary underline underline-offset-2">
            Video call link
          </a>
        </p>
      )}
      {interview.note && <p className="whitespace-pre-line">Note: {interview.note}</p>}
      {interview.applicant_message && interview.status !== "accepted" && (
        <p className="rounded-md border-l-4 border-amber-500 bg-secondary p-2">
          {mine ? "Your message" : "The applicant's message"}: {interview.applicant_message}
        </p>
      )}
      {interview.cancel_reason && <p>Reason: {interview.cancel_reason}</p>}
    </div>
  );
}

/**
 * The organisation's interview section (M3.9.3, D-128 J6): propose a time for a shortlisted
 * application, propose a new time, or cancel with a reason.
 */
export function InterviewPanel({ base, status, interviews }: { base: string; status: ApplicationStatus; interviews: Interview[] }) {
  const router = useRouter();
  const current = interviews.find(isOpenInterview) ?? null;
  const past = interviews.filter((i) => i !== current);
  const [proposing, setProposing] = useState(false);
  const [cancelling, setCancelling] = useState(false);
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState<{ tone: "success" | "error"; text: string } | null>(null);
  const [form, setForm] = useState({ date: "", time: "10:00", duration_minutes: "30", mode: "video" as InterviewMode, location: "", video_link: "", note: "" });
  const [reason, setReason] = useState("");
  const set = (key: keyof typeof form) => (e: { target: { value: string } }) => setForm((f) => ({ ...f, [key]: e.target.value }));

  if (status !== "shortlisted" && interviews.length === 0) return null;

  async function run(action: () => Promise<unknown>, success: string) {
    setBusy(true);
    setMessage(null);
    try {
      await action();
      setMessage({ tone: "success", text: success });
      setProposing(false);
      setCancelling(false);
      router.refresh();
    } catch (e) {
      setMessage({ tone: "error", text: errorText(e) });
    } finally {
      setBusy(false);
    }
  }

  return (
    <section aria-labelledby="interview-heading" className="space-y-4 rounded-xl border bg-card p-5">
      <h2 id="interview-heading" className="font-semibold text-brand-navy">
        Interview
      </h2>
      <div role="status" aria-live="polite" aria-label="Interview messages">
        {message && <FormMessage tone={message.tone}>{message.text}</FormMessage>}
      </div>
      {current ? <Details interview={current} mine={false} /> : status === "shortlisted" && <p className="text-sm">No interview arranged yet.</p>}

      {status === "shortlisted" && !proposing && !cancelling && (
        <div className="flex flex-wrap gap-2">
          <Button type="button" className="min-h-11" onClick={() => setProposing(true)}>
            {current ? "Propose a new time" : "Propose an interview"}
          </Button>
          {current && (
            <Button type="button" variant="outline" className="min-h-11 text-red-800" onClick={() => setCancelling(true)}>
              Cancel the interview
            </Button>
          )}
        </div>
      )}

      {proposing && (
        <form
          aria-label="Interview proposal"
          className="space-y-3"
          onSubmit={(e) => {
            e.preventDefault();
            void run(
              () =>
                api.post(`${base}/interviews`, {
                  date: form.date,
                  time: form.time,
                  duration_minutes: Number(form.duration_minutes),
                  mode: form.mode,
                  location: form.mode === "in_person" ? form.location : null,
                  video_link: form.mode === "video" ? form.video_link : null,
                  note: form.note || null,
                }),
              current ? "New time proposed. The applicant has been told." : "Interview proposed. The applicant has been told.",
            );
          }}
        >
          <div className="grid gap-3 sm:grid-cols-3">
            <Field id="interview-date" label="Date" type="date" required inputClassName="h-11" min={lusakaDay(0)} max={lusakaDay(180)} value={form.date} onChange={set("date")} />
            <Field id="interview-time" label="Time (Lusaka)" type="time" required inputClassName="h-11" value={form.time} onChange={set("time")} />
            <Field id="interview-length" label="Length in minutes" type="number" required min={15} max={240} step={5} inputClassName="h-11" value={form.duration_minutes} onChange={set("duration_minutes")} />
          </div>
          <fieldset className="space-y-2">
            <legend className="text-sm font-medium">How</legend>
            <div className="flex flex-wrap gap-4">
              {INTERVIEW_MODES.map((m) => (
                <label key={m.value} className="flex min-h-11 items-center gap-2 text-sm">
                  <input type="radio" name="interview-mode" value={m.value} checked={form.mode === m.value} onChange={() => setForm((f) => ({ ...f, mode: m.value }))} className="size-5" />
                  {m.label}
                </label>
              ))}
            </div>
          </fieldset>
          {form.mode === "in_person" && <Field id="interview-location" label="Place" required maxLength={200} inputClassName="h-11" value={form.location} onChange={set("location")} />}
          {form.mode === "video" && (
            <Field id="interview-link" label="Video call link" type="url" required maxLength={500} placeholder="https://" inputClassName="h-11" value={form.video_link} onChange={set("video_link")} />
          )}
          {form.mode === "phone" && <p className="text-sm text-muted-foreground">You call the applicant, using the contact details in their application.</p>}
          <div className="space-y-1.5">
            <label htmlFor="interview-note" className="text-sm font-medium">
              Note for the applicant (optional)
            </label>
            <textarea id="interview-note" maxLength={1000} rows={3} value={form.note} onChange={set("note")} className="w-full rounded-md border bg-background p-3 text-sm" />
          </div>
          <div className="flex flex-wrap gap-2">
            <Button type="submit" className="min-h-11" disabled={busy}>
              Send the proposal
            </Button>
            <Button type="button" variant="outline" className="min-h-11" onClick={() => setProposing(false)}>
              Back
            </Button>
          </div>
        </form>
      )}

      {cancelling && current && (
        <form
          aria-label="Interview cancellation"
          className="space-y-3"
          onSubmit={(e) => {
            e.preventDefault();
            void run(() => api.post(`${base}/interviews/${current.id}/cancel`, { reason }), "Interview cancelled. The applicant has been told.");
          }}
        >
          <div className="space-y-1.5">
            <label htmlFor="interview-cancel-reason" className="text-sm font-medium">
              Reason (the applicant sees it)
            </label>
            <textarea id="interview-cancel-reason" required minLength={2} maxLength={500} rows={2} value={reason} onChange={(e) => setReason(e.target.value)} className="w-full rounded-md border bg-background p-3 text-sm" />
          </div>
          <div className="flex flex-wrap gap-2">
            <Button type="submit" variant="destructive" className="min-h-11 text-red-800" disabled={busy || reason.trim().length < 2}>
              Cancel the interview
            </Button>
            <Button type="button" variant="outline" className="min-h-11" onClick={() => setCancelling(false)}>
              Back
            </Button>
          </div>
        </form>
      )}

      {past.length > 0 && <History interviews={past} mine={false} />}
    </section>
  );
}

function History({ interviews, mine }: { interviews: Interview[]; mine: boolean }) {
  return (
    <details className="text-sm">
      <summary className="inline-flex min-h-11 cursor-pointer items-center font-medium">Earlier proposals ({interviews.length})</summary>
      <ul className="mt-2 space-y-3">
        {interviews.map((i) => (
          <li key={i.id} className="rounded-md border p-3">
            <Details interview={i} mine={mine} />
          </li>
        ))}
      </ul>
    </details>
  );
}

/** The applicant's interview section (M3.9.3, D-128 J6): accept, or ask for another time with a message. */
export function MyInterview({ applicationId, interviews }: { applicationId: string; interviews: Interview[] }) {
  const router = useRouter();
  const current = interviews.find(isOpenInterview) ?? null;
  const past = interviews.filter((i) => i !== current);
  const [asking, setAsking] = useState(false);
  const [text, setText] = useState("");
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState<{ tone: "success" | "error"; text: string } | null>(null);
  if (interviews.length === 0) return null;
  const upcoming = current !== null && new Date(current.starts_at) > new Date();

  async function answer(body: { answer: "accept" | "another_time"; message?: string }, success: string) {
    if (!current) return;
    setBusy(true);
    setMessage(null);
    try {
      await api.post(`/me/applications/${applicationId}/interviews/${current.id}/answer`, body);
      setMessage({ tone: "success", text: success });
      setAsking(false);
      router.refresh();
    } catch (e) {
      setMessage({ tone: "error", text: errorText(e) });
    } finally {
      setBusy(false);
    }
  }

  return (
    <section aria-labelledby="my-interview-heading" className="space-y-4 rounded-xl border bg-card p-5">
      <h2 id="my-interview-heading" className="font-semibold text-brand-navy">
        Interview
      </h2>
      <div role="status" aria-live="polite" aria-label="Interview messages">
        {message && <FormMessage tone={message.tone}>{message.text}</FormMessage>}
      </div>
      {current ? <Details interview={current} mine /> : <p className="text-sm">No interview is arranged at the moment.</p>}

      {current && upcoming && !asking && (current.status === "proposed" || current.status === "accepted") && (
        <div className="flex flex-wrap gap-2">
          {current.status === "proposed" && (
            <Button type="button" className="min-h-11" disabled={busy} onClick={() => void answer({ answer: "accept" }, "You accepted the interview. The organisation has been told.")}>
              Accept
            </Button>
          )}
          <Button type="button" variant="outline" className="min-h-11" disabled={busy} onClick={() => setAsking(true)}>
            Ask for another time
          </Button>
        </div>
      )}
      {current?.status === "change_requested" && <p className="text-sm">The organisation will propose a new time.</p>}

      {asking && (
        <form
          aria-label="Request for another interview time"
          className="space-y-3"
          onSubmit={(e) => {
            e.preventDefault();
            void answer({ answer: "another_time", message: text }, "Your message was sent. The organisation will propose a new time.");
          }}
        >
          <div className="space-y-1.5">
            <label htmlFor="another-time-message" className="text-sm font-medium">
              Which days or times suit you better?
            </label>
            <textarea id="another-time-message" required minLength={2} maxLength={500} rows={3} value={text} onChange={(e) => setText(e.target.value)} className="w-full rounded-md border bg-background p-3 text-sm" />
          </div>
          <div className="flex flex-wrap gap-2">
            <Button type="submit" className="min-h-11" disabled={busy || text.trim().length < 2}>
              Send
            </Button>
            <Button type="button" variant="outline" className="min-h-11" onClick={() => setAsking(false)}>
              Back
            </Button>
          </div>
        </form>
      )}

      {past.length > 0 && <History interviews={past} mine />}
    </section>
  );
}
