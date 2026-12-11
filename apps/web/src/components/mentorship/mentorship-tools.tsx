"use client";

import Link from "next/link";
import { useEffect, useRef, useState, type FormEvent } from "react";

import { FormMessage } from "@/components/forms/form-parts";
import { Button } from "@/components/ui/button";
import { publicApiBaseUrl } from "@/lib/api";
import { api } from "@/lib/api-client";
import {
  GROUP_MAX,
  GROUP_MIN,
  SESSION_DURATIONS,
  actionOwnerLabel,
  fromLocalInput,
  sessionLabel,
  shortDate,
  zonedTime,
  type MentorshipRow,
  type MentorshipSummary,
  type MentorshipWork,
  type PrivateNote,
  type SessionDetail,
  type SessionRow,
  type SharedNoteView,
  type TimelineItem,
} from "@/lib/mentorship";

import { Section } from "./mentee-mentorship";
import { useWork } from "./mentorship-work";

/*
 * M7.5b "Between sessions" (M7_5_PLAN §4.5, D-161): the agenda and shared notes of a session, private
 * notes, action items, reflections, the progress timeline, the end summary and group sessions.
 */

const input = "h-11 w-full rounded-md border bg-background px-3 text-sm";
const area = "w-full rounded-md border bg-background px-3 py-2 text-sm";
const textLink =
  "inline-flex min-h-11 items-center text-sm text-primary underline underline-offset-2";

type SessionPayload = {
  data: SessionDetail;
  online_only_warning?: string | null;
};
type WorkPayload = {
  data: MentorshipWork;
  online_only_warning?: string | null;
};

function Messages({
  result,
  warning,
}: {
  result: { tone: "success" | "error"; text: string } | null;
  warning: string | null;
}) {
  return (
    <>
      {result && (
        <div className="mb-4">
          <FormMessage tone={result.tone}>{result.text}</FormMessage>
        </div>
      )}
      {warning && (
        <div className="mb-4">
          <FormMessage tone="error">{warning}</FormMessage>
        </div>
      )}
    </>
  );
}

/* Agenda and shared notes ------------------------------------------------------------------------- */

export function SessionTools({
  session: s,
  onChange,
  timeZone,
}: {
  session: SessionDetail;
  onChange: (s: SessionDetail) => void;
  timeZone: string;
}) {
  const { result, pending, run } = useWork();
  const [warning, setWarning] = useState<string | null>(null);
  const [item, setItem] = useState("");
  const mine = s.shared_notes.find((n) => n.yours) ?? null;
  const apply = (p: SessionPayload) => {
    onChange(p.data);
    setWarning(p.online_only_warning ?? null);
  };

  function addItem(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    void run(async () => {
      apply(
        await api.post<SessionPayload>(`/mentorship/sessions/${s.id}/agenda`, {
          text: item,
        }),
      );
      setItem("");
      return "Added to the agenda.";
    });
  }
  function tick(id: string, done: boolean) {
    void run(async () => {
      apply(
        await api.post<SessionPayload>(`/mentorship/agenda-items/${id}/tick`, {
          done,
        }),
      );
      return null;
    });
  }
  function remove(id: string) {
    void run(async () => {
      apply(await api.delete<SessionPayload>(`/mentorship/agenda-items/${id}`));
      return "Removed from the agenda.";
    });
  }

  return (
    <Section
      id="session-tools"
      title="Agenda and shared notes"
      description="Everyone taking part in this session sees the agenda and the shared notes."
    >
      <Messages result={result} warning={warning} />
      <h3 className="font-medium">Agenda</h3>
      {s.agenda.length === 0 ? (
        <p className="mt-2 text-sm text-muted-foreground">
          Nothing on the agenda yet.
        </p>
      ) : (
        <ul className="mt-2 space-y-1">
          {s.agenda.map((a) => (
            <li key={a.id} className="flex flex-wrap items-center gap-2">
              <label className="flex min-h-11 flex-1 items-center gap-3 text-sm">
                <input
                  type="checkbox"
                  className="size-5"
                  checked={a.done}
                  disabled={pending || s.status === "cancelled"}
                  onChange={(e) => tick(a.id, e.target.checked)}
                />
                <span className={a.done ? "line-through" : undefined}>
                  {a.text}
                </span>
                <span className="text-muted-foreground">
                  · {a.yours ? "you" : a.author}
                </span>
              </label>
              {a.yours && s.tools.includes("agenda") && (
                <Button
                  type="button"
                  variant="outline"
                  className="min-h-11"
                  disabled={pending}
                  onClick={() => remove(a.id)}
                >
                  Remove “{a.text}”
                </Button>
              )}
            </li>
          ))}
        </ul>
      )}
      {s.tools.includes("agenda") && (
        <form
          aria-label="Add to the agenda"
          className="mt-3 flex flex-wrap items-end gap-3"
          onSubmit={addItem}
        >
          <div className="min-w-0 flex-1">
            <label htmlFor="agenda-text" className="block text-sm font-medium">
              Agenda item
            </label>
            <input
              id="agenda-text"
              className={input}
              required
              minLength={2}
              maxLength={300}
              value={item}
              onChange={(e) => setItem(e.target.value)}
            />
          </div>
          <Button type="submit" className="min-h-11" disabled={pending}>
            Add item
          </Button>
        </form>
      )}

      <h3 className="mt-6 font-medium">Shared notes</h3>
      {s.shared_notes.filter((n) => !n.yours).length === 0 && !mine && (
        <p className="mt-2 text-sm text-muted-foreground">
          {s.tools.includes("note")
            ? "No shared notes yet."
            : "Shared notes can be written once the session has started."}
        </p>
      )}
      <ul className="mt-2 space-y-3">
        {s.shared_notes
          .filter((n) => !n.yours)
          .map((n) => (
            <li key={n.id} className="rounded-lg border p-3 text-sm">
              <p className="font-medium">{n.author}</p>
              <p className="mt-1 break-words whitespace-pre-line">{n.body}</p>
              <p className="mt-1 text-muted-foreground">
                {n.version > 1 ? "Edited · " : ""}
                {zonedTime(n.updated_at, timeZone)}
              </p>
            </li>
          ))}
      </ul>
      {(mine || s.tools.includes("note")) && (
        <OwnSharedNote
          session={s}
          note={mine}
          timeZone={timeZone}
          onSaved={apply}
        />
      )}
    </Section>
  );
}

function OwnSharedNote({
  session: s,
  note,
  timeZone,
  onSaved,
}: {
  session: SessionDetail;
  note: SharedNoteView | null;
  timeZone: string;
  onSaved: (p: SessionPayload) => void;
}) {
  const { result, pending, run } = useWork();
  const [body, setBody] = useState(note?.body ?? "");
  const [versions, setVersions] = useState<
    { version: number; body: string; saved_at: string }[] | null
  >(null);

  function save(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    void run(async () => {
      onSaved(
        await api.put<SessionPayload>(
          `/mentorship/sessions/${s.id}/shared-note`,
          { body },
        ),
      );
      setVersions(null);
      return "Your shared note is saved.";
    });
  }
  function loadVersions(id: string) {
    void run(async () => {
      setVersions(
        (
          await api.get<{
            data: { version: number; body: string; saved_at: string }[];
          }>(`/mentorship/shared-notes/${id}/versions`)
        ).data,
      );
      return null;
    });
  }

  if (note?.locked) {
    return (
      <div className="mt-3 rounded-lg border p-3 text-sm">
        <p className="font-medium">Your shared note</p>
        <p className="mt-1 break-words whitespace-pre-line">{note.body}</p>
        <p className="mt-1 text-muted-foreground">
          Locked 48 hours after you first saved it.
        </p>
      </div>
    );
  }
  return (
    <form
      aria-label="Write your shared note"
      className="mt-3 space-y-2"
      onSubmit={save}
    >
      {result && <FormMessage tone={result.tone}>{result.text}</FormMessage>}
      <label htmlFor="shared-note" className="block text-sm font-medium">
        Your note for everyone in the session
      </label>
      <textarea
        id="shared-note"
        className={area}
        rows={5}
        required
        minLength={2}
        maxLength={4000}
        value={body}
        onChange={(e) => setBody(e.target.value)}
      />
      {note && (
        <p className="text-sm text-muted-foreground">
          You can change it until {zonedTime(note.editable_until, timeZone)}.
          Each save is kept as a version.
        </p>
      )}
      <div className="flex flex-wrap gap-3">
        <Button type="submit" className="min-h-11" disabled={pending}>
          {note ? "Save changes" : "Save note"}
        </Button>
        {note && note.version > 1 && versions === null && (
          <Button
            type="button"
            variant="outline"
            className="min-h-11"
            disabled={pending}
            onClick={() => loadVersions(note.id)}
          >
            Show earlier versions
          </Button>
        )}
      </div>
      {versions && (
        <ol className="space-y-2 text-sm" aria-label="Earlier versions">
          {versions.map((v) => (
            <li key={v.version} className="rounded-lg border p-3">
              <p className="text-muted-foreground">
                Version {v.version} · {zonedTime(v.saved_at, timeZone)}
              </p>
              <p className="mt-1 break-words whitespace-pre-line">{v.body}</p>
            </li>
          ))}
        </ol>
      )}
    </form>
  );
}

/* Private notes (H30) ------------------------------------------------------------------------------ */

/*
 * First data comes from the server page, never from a request on mount: a request still running when the
 * person logs out would write their old session back (D-166).
 */
export function PrivateNotes({
  target,
  initial,
}: {
  target: { mentorship_id: string } | { session_id: string };
  initial: PrivateNote[] | null;
}) {
  const { result, pending, run } = useWork();
  const [notes, setNotes] = useState<PrivateNote[] | null>(initial);
  const [body, setBody] = useState("");
  const [editing, setEditing] = useState<{ id: string; body: string } | null>(
    null,
  );
  const query =
    "mentorship_id" in target
      ? `mentorship=${target.mentorship_id}`
      : `session=${target.session_id}`;
  const load = async () =>
    setNotes(
      (await api.get<{ data: PrivateNote[] }>(`/mentorship/private-notes?${query}`))
        .data,
    );

  function add(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    void run(async () => {
      await api.post("/mentorship/private-notes", { ...target, body });
      setBody("");
      await load();
      return "Private note saved.";
    });
  }
  function update(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!editing) return;
    void run(async () => {
      await api.put(`/mentorship/private-notes/${editing.id}`, {
        body: editing.body,
      });
      setEditing(null);
      await load();
      return "Private note updated.";
    });
  }
  function remove(id: string) {
    void run(async () => {
      await api.delete(`/mentorship/private-notes/${id}`);
      await load();
      return "Private note deleted.";
    });
  }

  return (
    <Section
      id="private-notes"
      title="My private notes"
      description="Only you can see these notes. They are never shown to the other person."
    >
      <Messages result={result} warning={null} />
      {notes === null ? (
        <FormMessage tone="error">
          Your private notes could not be loaded. Please reload the page.
        </FormMessage>
      ) : (
        <ul className="space-y-3">
          {notes.map((n) => (
            <li key={n.id} className="rounded-lg border p-3 text-sm">
              {editing?.id === n.id ? (
                <form
                  aria-label="Change a private note"
                  className="space-y-2"
                  onSubmit={update}
                >
                  <label
                    htmlFor={`private-${n.id}`}
                    className="block font-medium"
                  >
                    Note text
                  </label>
                  <textarea
                    id={`private-${n.id}`}
                    className={area}
                    rows={3}
                    required
                    maxLength={2000}
                    value={editing.body}
                    onChange={(e) =>
                      setEditing({ id: n.id, body: e.target.value })
                    }
                  />
                  <div className="flex flex-wrap gap-3">
                    <Button
                      type="submit"
                      className="min-h-11"
                      disabled={pending}
                    >
                      Save private note
                    </Button>
                    <Button
                      type="button"
                      variant="outline"
                      className="min-h-11"
                      onClick={() => setEditing(null)}
                    >
                      Keep it as it was
                    </Button>
                  </div>
                </form>
              ) : (
                <>
                  <p className="break-words whitespace-pre-line">{n.body}</p>
                  <p className="mt-1 text-muted-foreground">
                    {shortDate(n.updated_at)}
                  </p>
                  <div className="mt-2 flex flex-wrap gap-3">
                    <Button
                      type="button"
                      variant="outline"
                      className="min-h-11"
                      disabled={pending}
                      onClick={() => setEditing({ id: n.id, body: n.body })}
                    >
                      Edit private note
                    </Button>
                    <Button
                      type="button"
                      variant="outline"
                      className="min-h-11"
                      disabled={pending}
                      onClick={() => remove(n.id)}
                    >
                      Delete private note
                    </Button>
                  </div>
                </>
              )}
            </li>
          ))}
        </ul>
      )}
      <form
        aria-label="Add a private note"
        className="mt-4 space-y-2"
        onSubmit={add}
      >
        <label htmlFor="private-note-new" className="block text-sm font-medium">
          New note (only you see it)
        </label>
        <textarea
          id="private-note-new"
          className={area}
          rows={3}
          required
          maxLength={2000}
          value={body}
          onChange={(e) => setBody(e.target.value)}
        />
        <Button type="submit" className="min-h-11" disabled={pending}>
          Save private note
        </Button>
      </form>
    </Section>
  );
}

/* Action items ------------------------------------------------------------------------------------- */

export function ActionItems({
  m,
  onChange,
}: {
  m: MentorshipWork;
  onChange: (p: WorkPayload) => void;
}) {
  const { result, pending, errors, run } = useWork();
  const [warning, setWarning] = useState<string | null>(null);
  const open = m.tools.includes("add-action");
  const other = m.role === "mentor" ? "mentee" : "mentor";
  const apply = (p: WorkPayload) => {
    onChange(p);
    setWarning(p.online_only_warning ?? null);
  };

  function add(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = event.currentTarget;
    const data = new FormData(form);
    void run(async () => {
      apply(
        await api.post<WorkPayload>(`/mentorship/mentorships/${m.id}/actions`, {
          title: String(data.get("title") ?? ""),
          owner: String(data.get("owner") ?? m.role),
          due_on: String(data.get("due_on") ?? "") || null,
        }),
      );
      form.reset();
      return "Action item added.";
    });
  }
  function toggle(id: string, done: boolean) {
    void run(async () => {
      apply(
        await api.post<WorkPayload>(
          `/mentorship/actions/${id}/${done ? "done" : "reopen"}`,
        ),
      );
      return done ? "Marked done." : "Opened again.";
    });
  }

  return (
    <Section
      id="actions"
      title="Action items"
      description="Things either of you agreed to do between sessions. You both see them."
    >
      <Messages result={result} warning={warning} />
      {m.actions.length === 0 ? (
        <p className="text-sm text-muted-foreground">No action items yet.</p>
      ) : (
        <ul className="space-y-1">
          {m.actions.map((a) => (
            <li key={a.id}>
              <label className="flex min-h-11 items-center gap-3 text-sm">
                <input
                  type="checkbox"
                  className="size-5"
                  checked={a.done_at !== null}
                  disabled={pending || !open}
                  onChange={(e) => toggle(a.id, e.target.checked)}
                />
                <span className={a.done_at ? "line-through" : undefined}>
                  {a.title}
                </span>
                <span className="text-muted-foreground">
                  · {actionOwnerLabel(a)}
                  {a.due_on ? ` · due ${shortDate(a.due_on)}` : ""}
                </span>
              </label>
            </li>
          ))}
        </ul>
      )}
      {open && (
        <form
          aria-label="Add an action item"
          className="mt-4 grid gap-3 sm:grid-cols-2"
          onSubmit={add}
        >
          <div className="sm:col-span-2">
            <label htmlFor="action-title" className="block text-sm font-medium">
              What needs doing
            </label>
            <input
              id="action-title"
              name="title"
              className={input}
              required
              minLength={3}
              maxLength={200}
            />
            {errors?.field("title") && (
              <p className="mt-1 text-sm text-destructive">
                {errors.field("title")}
              </p>
            )}
          </div>
          <div>
            <label htmlFor="action-owner" className="block text-sm font-medium">
              Who does it
            </label>
            <select
              id="action-owner"
              name="owner"
              className={input}
              defaultValue={m.role}
            >
              <option value={m.role}>Me</option>
              <option value={other}>{m.other}</option>
            </select>
          </div>
          <div>
            <label htmlFor="action-due" className="block text-sm font-medium">
              Due by (optional)
            </label>
            <input id="action-due" name="due_on" type="date" className={input} />
          </div>
          <div className="sm:col-span-2">
            <Button type="submit" className="min-h-11" disabled={pending}>
              Add action item
            </Button>
          </div>
        </form>
      )}
    </Section>
  );
}

/* Reflections ---------------------------------------------------------------------------------------- */

export function Reflections({
  m,
  onChange,
}: {
  m: MentorshipWork;
  onChange: (p: WorkPayload) => void;
}) {
  const { result, pending, run } = useWork();
  const [warning, setWarning] = useState<string | null>(null);
  const [body, setBody] = useState("");
  const [share, setShare] = useState(false);
  const mentee = m.tools.includes("reflect");
  const apply = (p: WorkPayload) => {
    onChange(p);
    setWarning(p.online_only_warning ?? null);
  };

  function add(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    void run(async () => {
      apply(
        await api.post<WorkPayload>(
          `/mentorship/mentorships/${m.id}/reflections`,
          { body, shared: share },
        ),
      );
      setBody("");
      setShare(false);
      return share
        ? "Reflection saved and shared with your mentor."
        : "Reflection saved. Only you can see it.";
    });
  }
  function setShared(id: string, shared: boolean) {
    void run(async () => {
      apply(
        await api.put<WorkPayload>(`/mentorship/reflections/${id}`, { shared }),
      );
      return shared
        ? "Your mentor can now see this reflection."
        : "This reflection is private again.";
    });
  }
  function remove(id: string) {
    void run(async () => {
      apply(await api.delete<WorkPayload>(`/mentorship/reflections/${id}`));
      return "Reflection deleted.";
    });
  }

  return (
    <Section
      id="reflections"
      title="Reflections"
      description={
        mentee
          ? "Write down what you are learning. You choose whether your mentor sees each one."
          : `Reflections ${m.other} has chosen to share with you.`
      }
    >
      <Messages result={result} warning={warning} />
      {m.reflections.length === 0 && (
        <p className="text-sm text-muted-foreground">
          {mentee
            ? "No reflections yet."
            : `${m.other} has not shared any reflections.`}
        </p>
      )}
      <ul className="space-y-3">
        {m.reflections.map((r) => (
          <li key={r.id} className="rounded-lg border p-3 text-sm">
            <p className="break-words whitespace-pre-line">{r.body}</p>
            <p className="mt-1 text-muted-foreground">
              {shortDate(r.created_at)}
              {mentee ? (r.shared ? " · Shared with your mentor" : " · Only you") : ""}
            </p>
            {mentee && (
              <div className="mt-2 flex flex-wrap gap-3">
                <Button
                  type="button"
                  variant="outline"
                  className="min-h-11"
                  disabled={pending}
                  onClick={() => setShared(r.id, !r.shared)}
                >
                  {r.shared ? "Stop sharing" : "Share with my mentor"}
                </Button>
                <Button
                  type="button"
                  variant="outline"
                  className="min-h-11"
                  disabled={pending}
                  onClick={() => remove(r.id)}
                >
                  Delete reflection
                </Button>
              </div>
            )}
          </li>
        ))}
      </ul>
      {mentee && (
        <form
          aria-label="Write a reflection"
          className="mt-4 space-y-2"
          onSubmit={add}
        >
          <label htmlFor="reflection-body" className="block text-sm font-medium">
            What are you learning?
          </label>
          <textarea
            id="reflection-body"
            className={area}
            rows={4}
            required
            minLength={2}
            maxLength={2000}
            value={body}
            onChange={(e) => setBody(e.target.value)}
          />
          <label className="flex min-h-11 items-center gap-3 text-sm">
            <input
              type="checkbox"
              className="size-5"
              checked={share}
              onChange={(e) => setShare(e.target.checked)}
            />
            Share it with {m.other}
          </label>
          <Button type="submit" className="min-h-11" disabled={pending}>
            Save reflection
          </Button>
        </form>
      )}
    </Section>
  );
}

/* Timeline and summary ------------------------------------------------------------------------------- */

export function Timeline({
  mentorshipId,
  timeZone,
  version,
  initial,
}: {
  mentorshipId: string;
  timeZone: string;
  /** Changes after the person does something that the timeline shows; it then reloads. */
  version: string;
  initial: TimelineItem[] | null;
}) {
  const [items, setItems] = useState<TimelineItem[] | null>(initial);
  const [failed, setFailed] = useState(initial === null);
  const loaded = useRef(version);
  useEffect(() => {
    if (loaded.current === version) return;
    loaded.current = version;
    api
      .get<{ data: TimelineItem[] }>(
        `/mentorship/mentorships/${mentorshipId}/timeline`,
      )
      .then((r) => {
        setItems(r.data);
        setFailed(false);
      })
      .catch(() => setFailed(true));
  }, [mentorshipId, version]);

  return (
    <Section
      id="timeline"
      title="Progress timeline"
      description="What you have done together. Private notes and unshared reflections never appear here."
    >
      {failed ? (
        <FormMessage tone="error">
          The timeline could not be loaded. Please reload the page.
        </FormMessage>
      ) : items === null ? (
        <p className="text-sm text-muted-foreground">Loading…</p>
      ) : (
        <ol className="space-y-2 border-l pl-4 text-sm">
          {items.map((t, i) => (
            <li key={`${t.at}-${i}`}>
              <span className="text-muted-foreground">
                {zonedTime(t.at, timeZone)}
              </span>
              <span className="block break-words">{t.text}</span>
            </li>
          ))}
        </ol>
      )}
    </Section>
  );
}

export function Summary({
  mentorshipId,
  initial: s,
}: {
  mentorshipId: string;
  initial: MentorshipSummary | null;
}) {
  const { result, pending, run } = useWork();

  function download() {
    void run(async () => {
      const res = await fetch(
        `${publicApiBaseUrl()}/mentorship/mentorships/${mentorshipId}/summary.pdf`,
        { credentials: "include" },
      );
      if (!res.ok) throw new Error("The summary could not be made.");
      const url = URL.createObjectURL(await res.blob());
      const link = document.createElement("a");
      link.href = url;
      link.download = "ytp-mentorship-summary.pdf";
      link.click();
      URL.revokeObjectURL(url);
      return null;
    });
  }

  if (s === null) return null;
  return (
    <Section
      id="summary"
      title="Mentorship summary"
      description={`${s.mentee} with ${s.mentor} · ${shortDate(s.started_at)} to ${s.ended_at ? shortDate(s.ended_at) : "now"} (${s.status})`}
    >
      <Messages result={result} warning={null} />
      <ul className="list-disc space-y-1 pl-5 text-sm">
        <li>
          {s.sessions_held} {s.sessions_held === 1 ? "session" : "sessions"}{" "}
          took place
        </li>
        <li>
          {s.actions_done} action{" "}
          {s.actions_done === 1 ? "item was" : "items were"} completed
        </li>
        {s.goals.map((g) => (
          <li key={g.title}>
            {g.title}:{" "}
            {g.achieved.length === 0
              ? "no milestones confirmed"
              : g.achieved.map((a) => a.title).join(", ")}
          </li>
        ))}
      </ul>
      <p className="mt-3 text-sm text-muted-foreground">{s.disclaimer}</p>
      {s.can_download && (
        <Button
          type="button"
          className="mt-4 min-h-11"
          disabled={pending}
          onClick={download}
        >
          Download the summary (PDF)
        </Button>
      )}
    </Section>
  );
}

/* Group sessions (L8) -------------------------------------------------------------------------------- */

export function GroupSessions({
  timeZone,
  mentees,
  initial,
}: {
  timeZone: string;
  /** The mentor's active mentorships; omitted for a mentee, who only answers invitations. */
  mentees?: MentorshipRow[];
  initial: SessionRow[];
}) {
  const { result, pending, errors, run } = useWork();
  const [warning, setWarning] = useState<string | null>(null);
  const [rows, setRows] = useState<SessionRow[]>(initial);
  const [chosen, setChosen] = useState<string[]>([]);
  const load = async () =>
    setRows(
      (await api.get<{ data: SessionRow[] }>("/mentorship/group-sessions"))
        .data,
    );

  function create(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = event.currentTarget;
    const data = new FormData(form);
    const local = String(data.get("starts_at") ?? "");
    void run(async () => {
      const p = await api.post<SessionPayload>("/mentorship/group-sessions", {
        mentorship_ids: chosen,
        title: String(data.get("title") ?? ""),
        objectives: String(data.get("objectives") ?? "") || null,
        starts_at: local ? fromLocalInput(local, timeZone) : "",
        duration_minutes: Number(data.get("duration_minutes")),
      });
      setWarning(p.online_only_warning ?? null);
      form.reset();
      setChosen([]);
      await load();
      return "Group session created. Your mentees have been invited.";
    });
  }

  if (!mentees && rows.length === 0) return null;
  return (
    <Section
      id="group-sessions"
      title="Group sessions"
      description={
        mentees
          ? `Invite ${GROUP_MIN} to ${GROUP_MAX} of your mentees to one online session. They see each other's names, never contact details.`
          : "Group sessions your mentors have invited you to."
      }
    >
      <Messages result={result} warning={warning} />
      {rows.length === 0 ? (
        <p className="text-sm text-muted-foreground">No group sessions yet.</p>
      ) : (
        <ul className="space-y-2">
          {rows.map((g) => (
            <li key={g.id} className="rounded-lg border p-3 text-sm">
              <p className="font-medium">{g.title}</p>
              <p className="text-muted-foreground">
                {zonedTime(g.starts_at, timeZone)} · {sessionLabel(g)}
                {g.your_response === "invited" ? " · Waiting for your answer" : ""}
                {g.your_response === "declined" ? " · You declined" : ""}
              </p>
              <Link href={`/app/mentorship/sessions/${g.id}`} className={textLink}>
                Open group session “{g.title}”
              </Link>
            </li>
          ))}
        </ul>
      )}
      {mentees && mentees.length >= GROUP_MIN && (
        <form
          aria-label="Create a group session"
          className="mt-4 space-y-3"
          onSubmit={create}
        >
          <fieldset>
            <legend className="text-sm font-medium">Invite these mentees</legend>
            {mentees.map((row) => (
              <label
                key={row.id}
                className="flex min-h-11 items-center gap-3 text-sm"
              >
                <input
                  type="checkbox"
                  className="size-5"
                  checked={chosen.includes(row.id)}
                  onChange={(e) =>
                    setChosen((c) =>
                      e.target.checked
                        ? [...c, row.id]
                        : c.filter((x) => x !== row.id),
                    )
                  }
                />
                {row.other}
              </label>
            ))}
            {errors?.field("mentorship_ids") && (
              <p className="text-sm text-destructive">
                {errors.field("mentorship_ids")}
              </p>
            )}
          </fieldset>
          <div>
            <label htmlFor="group-title" className="block text-sm font-medium">
              Session title
            </label>
            <input
              id="group-title"
              name="title"
              className={input}
              required
              minLength={3}
              maxLength={120}
            />
          </div>
          <div className="grid gap-3 sm:grid-cols-2">
            <div>
              <label htmlFor="group-start" className="block text-sm font-medium">
                Starts ({timeZone.replace(/_/g, " ")})
              </label>
              <input
                id="group-start"
                name="starts_at"
                type="datetime-local"
                className={input}
                required
              />
              {errors?.field("starts_at") && (
                <p className="mt-1 text-sm text-destructive">
                  {errors.field("starts_at")}
                </p>
              )}
            </div>
            <div>
              <label
                htmlFor="group-duration"
                className="block text-sm font-medium"
              >
                Length
              </label>
              <select
                id="group-duration"
                name="duration_minutes"
                className={input}
                defaultValue={60}
              >
                {SESSION_DURATIONS.map((d) => (
                  <option key={d} value={d}>
                    {d} minutes
                  </option>
                ))}
              </select>
            </div>
          </div>
          <div>
            <label
              htmlFor="group-objectives"
              className="block text-sm font-medium"
            >
              What you will cover (optional)
            </label>
            <textarea
              id="group-objectives"
              name="objectives"
              className={area}
              rows={3}
              maxLength={500}
            />
          </div>
          <Button type="submit" className="min-h-11" disabled={pending}>
            Create and invite
          </Button>
        </form>
      )}
      {mentees && mentees.length < GROUP_MIN && (
        <p className="mt-3 text-sm text-muted-foreground">
          You need at least {GROUP_MIN} active mentees to run a group session.
        </p>
      )}
    </Section>
  );
}
