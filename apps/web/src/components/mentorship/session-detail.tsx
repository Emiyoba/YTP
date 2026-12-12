"use client";

import Link from "next/link";
import { useState, type FormEvent } from "react";

import { FormMessage } from "@/components/forms/form-parts";
import { Button } from "@/components/ui/button";
import { publicApiBaseUrl } from "@/lib/api";
import { api as client } from "@/lib/api-client";
import {
  SESSION_DURATIONS,
  fromLocalInput,
  sessionLabel,
  zonedTime,
  type PrivateNote,
  type SessionDetail,
} from "@/lib/mentorship";

import { Section } from "./mentee-mentorship";
import { useWork } from "./mentorship-work";
import { PrivateNotes, SessionTools } from "./mentorship-tools";
import { ReportButton } from "./report-button";

const input = "h-11 w-full rounded-md border bg-background px-3 text-sm";

/** One session for a participant (M7.5a §4.4, D-161). The meeting link is shown only here, to participants who accepted. */
export function SessionDetailView({
  initial,
  timeZone,
  privateNotes,
}: {
  initial: SessionDetail;
  timeZone: string;
  privateNotes: PrivateNote[] | null;
}) {
  const [s, setS] = useState(initial);
  const { result, pending, errors, run } = useWork();
  const [note, setNote] = useState("");
  const zone = timeZone.replace(/_/g, " ");
  const call = (action: string, body: Record<string, unknown>, done: string) =>
    void run(async () => {
      setS(
        (
          await client.post<{ data: SessionDetail }>(
            `/mentorship/sessions/${s.id}/${action}`,
            body,
          )
        ).data,
      );
      setNote("");
      return done;
    });

  function reschedule(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const data = new FormData(event.currentTarget);
    const local = String(data.get("starts_at") ?? "");
    call(
      "reschedule",
      {
        starts_at: local ? fromLocalInput(local, timeZone) : "",
        duration_minutes: Number(data.get("duration_minutes")),
        note: note || null,
      },
      "New time sent for confirmation.",
    );
  }
  function setLink(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const value = String(
      new FormData(event.currentTarget).get("meeting_link") ?? "",
    ).trim();
    void run(async () => {
      setS(
        (
          await client.put<{ data: SessionDetail }>(
            `/mentorship/sessions/${s.id}/link`,
            { meeting_link: value || null },
          )
        ).data,
      );
      return value ? "Meeting link saved." : "Meeting link removed.";
    });
  }
  function calendar() {
    void run(async () => {
      const res = await fetch(
        `${publicApiBaseUrl()}/mentorship/sessions/${s.id}/calendar.ics`,
        { credentials: "include" },
      );
      if (!res.ok) throw new Error("The calendar file could not be made.");
      const url = URL.createObjectURL(await res.blob());
      const link = document.createElement("a");
      link.href = url;
      link.download = "ytp-mentorship-session.ics";
      link.click();
      URL.revokeObjectURL(url);
      return null;
    });
  }

  return (
    <div className="space-y-6">
      <Section
        id="session"
        title={s.title}
        description={
          <>
            {s.mentorship ? <>With {s.mentorship.other} · </> : null}
            {s.programme ? <>{s.programme.title ?? "Programme"} · </> : null}
            {sessionLabel(s)}
          </>
        }
      >
        {result && (
          <div className="mb-4">
            <FormMessage tone={result.tone}>{result.text}</FormMessage>
          </div>
        )}
        {s.reminder_failed && (
          <div className="mb-4">
            <FormMessage tone="error">
              We could not email you a reminder for this session. Note the time here, and check that your email address in your account is right.
            </FormMessage>
          </div>
        )}
        <dl className="grid gap-2 text-sm sm:grid-cols-[9rem_1fr]">
          <dt className="font-medium">When</dt>
          <dd>
            {zonedTime(s.starts_at, timeZone)} · {s.duration_minutes} minutes
          </dd>
          {s.reschedule && (
            <>
              <dt className="font-medium">New time asked</dt>
              <dd>
                {zonedTime(s.reschedule.starts_at, timeZone)} ·{" "}
                {s.reschedule.duration_minutes} minutes
                {s.reschedule.by_you ? " (by you)" : ""}
              </dd>
            </>
          )}
          {s.objectives && (
            <>
              <dt className="font-medium">To cover</dt>
              <dd className="break-words whitespace-pre-line">
                {s.objectives}
              </dd>
            </>
          )}
          <dt className="font-medium">People</dt>
          <dd>
            {s.participants
              .map(
                (p) =>
                  `${p.you ? "You" : p.name} (${p.role === "organiser" ? (s.kind === "programme" ? "organiser" : "mentor") : s.kind === "programme" ? "participant" : "mentee"}${p.response === "invited" ? ", not yet confirmed" : p.response === "declined" ? ", declined" : ""})`,
              )
              .join(", ")}
            {s.names_hidden && (
              <span className="block text-muted-foreground">
                {s.attending ?? 0} people have accepted. Other participants&apos; names are not shown, and they do not see yours.
              </span>
            )}
          </dd>
          {s.cancellation?.reason && (
            <>
              <dt className="font-medium">Reason given</dt>
              <dd className="break-words">{s.cancellation.reason}</dd>
            </>
          )}
          {s.dispute_note && (
            <>
              <dt className="font-medium">Dispute</dt>
              <dd className="break-words">{s.dispute_note}</dd>
            </>
          )}
        </dl>

        <div className="mt-5 rounded-lg border p-4 text-sm">
          <h3 className="font-medium">Meeting link</h3>
          {s.meeting_link ? (
            <p className="mt-2">
              <a
                href={s.meeting_link}
                target="_blank"
                rel="noopener noreferrer"
                className="inline-flex min-h-11 items-center break-all text-primary underline underline-offset-2"
              >
                Join on {s.provider ?? "the meeting service"} (opens in a new
                tab)
              </a>
            </p>
          ) : (
            <p className="mt-2 text-muted-foreground">
              {s.has_link
                ? "Confirm the session to see the meeting link."
                : s.organiser_is_you
                  ? "Add the link to your online meeting below."
                  : s.kind === "programme" ? "The organiser adds the meeting link before the session." : "Your mentor adds the meeting link before the session."}
            </p>
          )}
          <p className="mt-2">
            Sessions are online only. Never arrange to meet in person or share
            an address.
          </p>
          {s.can.includes("link") && (
            <form
              aria-label="Session meeting link"
              onSubmit={setLink}
              className="mt-3 space-y-2"
              noValidate
            >
              <label htmlFor="meeting-link" className="block font-medium">
                Link to your Google Meet, Zoom or Teams meeting
              </label>
              <input
                id="meeting-link"
                name="meeting_link"
                type="url"
                inputMode="url"
                className={input}
                maxLength={500}
                defaultValue={s.meeting_link ?? ""}
                placeholder="https://"
              />
              {errors?.field("meeting_link") && (
                <p className="text-destructive">
                  {errors.field("meeting_link")}
                </p>
              )}
              <Button type="submit" className="min-h-11" disabled={pending}>
                Save link
              </Button>
            </form>
          )}
        </div>

        <div className="mt-5 flex flex-wrap gap-3">
          {s.can.includes("accept") && (
            <Button
              type="button"
              className="min-h-11"
              disabled={pending}
              onClick={() =>
                call(
                  "respond",
                  { accept: true },
                  s.kind === "programme" ? "You have accepted. The meeting link shows here once the organiser adds it." : "You have accepted. The meeting link shows here once the mentor adds it.",
                )
              }
            >
              Accept the invitation
            </Button>
          )}
          {s.can.includes("confirm") && (
            <Button
              type="button"
              className="min-h-11"
              disabled={pending}
              onClick={() => call("confirm", {}, "Session confirmed.")}
            >
              Confirm this time
            </Button>
          )}
          {s.can.includes("accept-reschedule") && (
            <Button
              type="button"
              className="min-h-11"
              disabled={pending}
              onClick={() =>
                call(
                  "accept-reschedule",
                  {},
                  "The session has moved to the new time.",
                )
              }
            >
              Accept the new time
            </Button>
          )}
          {s.can.includes("decline-reschedule") && (
            <Button
              type="button"
              variant="outline"
              className="min-h-11"
              disabled={pending}
              onClick={() =>
                call("decline-reschedule", {}, "The session keeps its time.")
              }
            >
              {s.reschedule?.by_you
                ? "Withdraw the new time"
                : "Keep the original time"}
            </Button>
          )}
          {s.status !== "cancelled" && (
            <Button
              type="button"
              variant="outline"
              className="min-h-11"
              disabled={pending}
              onClick={calendar}
            >
              Add to my calendar
            </Button>
          )}
        </div>

        {(s.can.includes("decline") ||
          s.can.includes("cancel") ||
          s.can.includes("dispute")) && (
          <div className="mt-5 space-y-2 text-sm">
            <label htmlFor="session-note" className="block font-medium">
              {s.can.includes("dispute")
                ? "What happened (needed to dispute)"
                : "Reason (optional)"}
            </label>
            <input
              id="session-note"
              className={input}
              maxLength={s.can.includes("dispute") ? 500 : 300}
              value={note}
              onChange={(e) => setNote(e.target.value)}
            />
            {errors?.field("note") && (
              <p className="text-destructive">{errors.field("note")}</p>
            )}
            <div className="flex flex-wrap gap-3">
              {s.can.includes("decline") && (
                <Button
                  type="button"
                  variant="outline"
                  className="min-h-11"
                  disabled={pending}
                  onClick={() =>
                    s.kind !== "one_to_one"
                      ? call(
                          "respond",
                          { accept: false },
                          s.kind === "group" ? "You will not take part in this group session." : "You will not take part in this session.",
                        )
                      : call(
                          "decline",
                          { note: note || null },
                          "You declined the proposed time.",
                        )
                  }
                >
                  {s.kind !== "one_to_one" ? "Decline the invitation" : "Decline this time"}
                </Button>
              )}
              {s.can.includes("cancel") && (
                <Button
                  type="button"
                  variant="outline"
                  className="min-h-11"
                  disabled={pending}
                  onClick={() =>
                    call(
                      "cancel",
                      { reason: note || null },
                      "The session is cancelled.",
                    )
                  }
                >
                  Cancel session
                </Button>
              )}
              {s.can.includes("dispute") && (
                <Button
                  type="button"
                  variant="outline"
                  className="min-h-11"
                  disabled={pending}
                  onClick={() =>
                    call("dispute", { note }, "Your dispute is recorded.")
                  }
                >
                  Dispute the outcome
                </Button>
              )}
            </div>
          </div>
        )}

        {s.can.includes("outcome") && (
          <div className="mt-5 space-y-2 text-sm">
            <p className="font-medium">Did the session take place?</p>
            <div className="flex flex-wrap gap-3">
              <Button
                type="button"
                className="min-h-11"
                disabled={pending}
                onClick={() =>
                  call(
                    "outcome",
                    { outcome: "completed" },
                    "Recorded as taken place.",
                  )
                }
              >
                Yes, it took place
              </Button>
              <Button
                type="button"
                variant="outline"
                className="min-h-11"
                disabled={pending}
                onClick={() =>
                  call("outcome", { outcome: "missed" }, "Recorded as missed.")
                }
              >
                No, it was missed
              </Button>
            </div>
          </div>
        )}

        {s.can.includes("reschedule") && (
          <details className="mt-5 text-sm">
            <summary className="inline-flex min-h-11 cursor-pointer items-center">
              Ask for a new time
            </summary>
            <form
              aria-label="New session time"
              onSubmit={reschedule}
              className="mt-2 space-y-3"
              noValidate
            >
              <div className="grid gap-3 sm:grid-cols-2">
                <div className="space-y-1">
                  <label htmlFor="new-start" className="font-medium">
                    New start ({zone})
                  </label>
                  <input
                    id="new-start"
                    name="starts_at"
                    type="datetime-local"
                    className={input}
                  />
                  {errors?.field("starts_at") && (
                    <p className="text-destructive">
                      {errors.field("starts_at")}
                    </p>
                  )}
                </div>
                <div className="space-y-1">
                  <label htmlFor="new-length" className="font-medium">
                    Length
                  </label>
                  <select
                    id="new-length"
                    name="duration_minutes"
                    className={input}
                    defaultValue={String(s.duration_minutes)}
                  >
                    {SESSION_DURATIONS.map((d) => (
                      <option key={d} value={d}>
                        {d} minutes
                      </option>
                    ))}
                  </select>
                </div>
              </div>
              <Button type="submit" className="min-h-11" disabled={pending}>
                Send new time
              </Button>
            </form>
          </details>
        )}

        {s.mentorship && (
          <p className="mt-5 text-sm">
            <Link
              href={`/app/mentorship/m/${s.mentorship.id}`}
              className="inline-flex min-h-11 items-center text-primary underline underline-offset-2"
            >
              Back to the mentorship with {s.mentorship.other}
            </Link>
          </p>
        )}
      </Section>
      <SessionTools session={s} onChange={setS} timeZone={timeZone} />
      <PrivateNotes target={{ session_id: s.id }} initial={privateNotes} />
      <ReportButton targetType="session" targetId={s.id} what="this session" />
    </div>
  );
}
