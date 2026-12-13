"use client";

import Link from "next/link";
import { useState, type FormEvent } from "react";

import { FormMessage } from "@/components/forms/form-parts";
import { Section } from "@/components/mentorship/mentee-mentorship";
import { ReportButton } from "@/components/mentorship/report-button";
import { Button } from "@/components/ui/button";
import { ApiError, api, describeError } from "@/lib/api-client";
import {
  AUDIENCE_LABEL,
  CONTRIBUTION_STATUS_LABEL,
  PROGRAMME_STATUS_LABEL,
  SUPPORTER_STATUS_LABEL,
  USAGE_LABEL,
  fromLocalInput,
  programmeDates,
  zonedTime,
  type AnnouncementAudience,
  type ContributionForReview,
  type DashboardTotals,
  type MaterialUsage,
  type MentorProgrammeSessions,
  type OrganisationDashboardView,
  type ProgrammeDashboardView,
  type ProgrammeAnnouncement,
  type ProgrammeDelivery,
  type ProgrammeSessionRow,
  type SessionInvitees,
  type SupportedMeta,
  type SupportedProgramme,
} from "@/lib/mentorship";

/*
 * M7.7b "Running a programme" (M7_7_PLAN §4.3 to §4.7, D-179, P10 to P14). Resources, programme sessions,
 * suggested milestones and supporters for the programme's managers; the dashboard (states and counts, never
 * private content); supporters' own page; content managers' review of offered links; programme mentors'
 * sessions. First data comes from the server page, or from a click; never a fetch on mount.
 */

const field = "w-full rounded-md border bg-background px-3 py-2 text-sm";
const input = "h-11 w-full rounded-md border bg-background px-3 text-sm";

type Result = { tone: "success" | "error"; text: string } | null;

function useRun() {
  const [result, setResult] = useState<Result>(null);
  const [pending, setPending] = useState(false);
  async function run(action: () => Promise<string | null>) {
    setPending(true);
    setResult(null);
    try {
      const text = await action();
      if (text) setResult({ tone: "success", text });
    } catch (e) {
      if (e instanceof ApiError && e.status === 422) setResult({ tone: "error", text: Object.values(e.errors).flat()[0] ?? "Please check the form." });
      else setResult({ tone: "error", text: describeError(e) });
    } finally {
      setPending(false);
    }
  }
  return { result, pending, run };
}

function Message({ result }: { result: Result }) {
  return result ? (
    <div className="mb-3">
      <FormMessage tone={result.tone}>{result.text}</FormMessage>
    </div>
  ) : null;
}

function str(data: FormData, key: string): string {
  return String(data.get(key) ?? "").trim();
}

/* Programme sessions (P11): shared by managers and programme mentors ---------------------------------- */

function SessionList({ sessions, timeZone }: { sessions: ProgrammeSessionRow[]; timeZone: string }) {
  if (sessions.length === 0) return <p className="text-sm">No programme sessions yet.</p>;
  return (
    <ul className="divide-y rounded-lg border text-sm">
      {sessions.map((s) => (
        <li key={s.id} className="space-y-1 px-4 py-2">
          <p>
            <span className="font-medium break-words">{s.title}</span> · {zonedTime(s.starts_at, timeZone)} · {s.duration_minutes} minutes
            {s.status === "cancelled" && " · Cancelled"}
          </p>
          <p className="text-muted-foreground">
            Organised by {s.organised_by_you ? "you" : (s.organiser ?? "a deleted account")} · {s.attending} of {s.invited} invited have accepted
          </p>
          {s.you_take_part && (
            <Link href={`/app/mentorship/sessions/${s.id}`} className="inline-flex min-h-11 items-center text-primary underline underline-offset-2">
              Open {s.title}
            </Link>
          )}
        </li>
      ))}
    </ul>
  );
}

function SessionForm({
  id,
  invitees,
  durations,
  maxPeople,
  timeZone,
  submit,
  pending,
}: {
  id: string;
  invitees: SessionInvitees;
  durations: number[];
  maxPeople: number;
  timeZone: string;
  submit: (body: Record<string, unknown>) => void;
  pending: boolean;
}) {
  const [audience, setAudience] = useState<"all" | "chosen">("all");
  function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const data = new FormData(event.currentTarget);
    const local = str(data, "starts_at");
    submit({
      title: str(data, "title"),
      objectives: str(data, "objectives") || null,
      starts_at: local ? fromLocalInput(local, timeZone) : "",
      duration_minutes: Number(data.get("duration_minutes")),
      audience,
      member_ids: audience === "chosen" ? data.getAll("member_ids").map(String) : undefined,
      include_mentors: data.get("include_mentors") === "on",
    });
  }
  return (
    <form aria-label="Arrange a programme session" onSubmit={onSubmit} className="space-y-3 rounded-lg border p-4 text-sm" noValidate>
      <p className="text-muted-foreground">
        Sessions are online only. Participants see you as the organiser and how many people accepted, never each other&apos;s names. Up to {maxPeople} people.
      </p>
      <div className="space-y-1">
        <label htmlFor={`ps-title-${id}`} className="font-medium">
          Session title
        </label>
        <input id={`ps-title-${id}`} name="title" className={input} maxLength={120} />
      </div>
      <div className="space-y-1">
        <label htmlFor={`ps-objectives-${id}`} className="font-medium">
          What it covers (optional)
        </label>
        <textarea id={`ps-objectives-${id}`} name="objectives" rows={2} maxLength={500} className={field} />
      </div>
      <div className="space-y-1">
        <label htmlFor={`ps-start-${id}`} className="font-medium">
          Starts ({timeZone.replace(/_/g, " ")} time)
        </label>
        <input id={`ps-start-${id}`} name="starts_at" type="datetime-local" className={input} />
      </div>
      <div className="space-y-1">
        <label htmlFor={`ps-duration-${id}`} className="font-medium">
          Length
        </label>
        <select id={`ps-duration-${id}`} name="duration_minutes" className={input} defaultValue={60}>
          {durations.map((d) => (
            <option key={d} value={d}>
              {d} minutes
            </option>
          ))}
        </select>
      </div>
      <fieldset className="space-y-1">
        <legend className="font-medium">Who to invite</legend>
        <label className="flex min-h-11 items-center gap-2">
          <input type="radio" name={`audience-${id}`} checked={audience === "all"} onChange={() => setAudience("all")} className="size-5" />
          All {invitees.participants.length} participants in the programme
        </label>
        <label className="flex min-h-11 items-center gap-2">
          <input type="radio" name={`audience-${id}`} checked={audience === "chosen"} onChange={() => setAudience("chosen")} className="size-5" />
          Chosen participants
        </label>
      </fieldset>
      {audience === "chosen" && (
        <fieldset className="space-y-1">
          <legend className="font-medium">Participants</legend>
          {invitees.participants.length === 0 && <p>No participants yet.</p>}
          {invitees.participants.map((p) => (
            <label key={p.member_id} className="flex min-h-11 items-center gap-2">
              <input type="checkbox" name="member_ids" value={p.member_id} className="size-5" />
              {p.name ?? "Deleted account"}
            </label>
          ))}
        </fieldset>
      )}
      {invitees.mentors > 0 && (
        <label className="flex min-h-11 items-center gap-2">
          <input type="checkbox" name="include_mentors" className="size-5" />
          Also invite the programme&apos;s {invitees.mentors} other mentor{invitees.mentors === 1 ? "" : "s"}
        </label>
      )}
      <Button type="submit" className="min-h-11" disabled={pending}>
        Send invitations
      </Button>
    </form>
  );
}

/* The programme's organisation: running the programme ---------------------------------------------- */

type Tab = "resources" | "sessions" | "milestones" | "supporters" | "announcements" | "dashboard";

const TAB_LABEL: Record<Tab, string> = {
  resources: "Resources",
  sessions: "Sessions",
  milestones: "Suggested milestones",
  supporters: "Supporters",
  announcements: "Announcements",
  dashboard: "Dashboard",
};

/** Opened by a click inside a programme (M7.7a ProgrammePanel). */
export function ProgrammeDeliveryPanel({ base, programmeId, title, timeZone }: { base: string; programmeId: string; title: string; timeZone: string }) {
  const url = `${base}/${programmeId}`;
  const { result, pending, run } = useRun();
  const [d, setD] = useState<ProgrammeDelivery | null>(null);
  const [tab, setTab] = useState<Tab>("resources");
  const [dashboard, setDashboard] = useState<ProgrammeDashboardView | null>(null);
  const [candidates, setCandidates] = useState<{ id: string; name: string }[] | null>(null);

  const call = (action: () => Promise<{ data: ProgrammeDelivery; online_only_warning?: string | null }>, done: string) =>
    void run(async () => {
      const r = await action();
      setD(r.data);
      return r.online_only_warning ? `${done} ${r.online_only_warning}` : done;
    });

  if (d === null) {
    return (
      <div>
        <Message result={result} />
        <Button
          type="button"
          variant="outline"
          className="min-h-11"
          disabled={pending}
          onClick={() =>
            void run(async () => {
              setD((await api.get<{ data: ProgrammeDelivery }>(`${url}/delivery`)).data);
              return null;
            })
          }
        >
          Run {title}: resources, sessions, milestones and supporters
        </Button>
      </div>
    );
  }

  const tabs: Tab[] = d.you_manage
    ? ["resources", "sessions", "milestones", "supporters", "announcements", "dashboard"]
    : ["resources", "sessions", "milestones", "supporters", "announcements"];

  function announce(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = event.currentTarget;
    const data = new FormData(form);
    call(async () => {
      const r = await api.post<{ data: ProgrammeDelivery }>(`${url}/announcements`, { audience: str(data, "audience"), body: str(data, "body") });
      form.reset();
      return r;
    }, "Announcement posted. Everyone it is for gets a notice in YTP and an email.");
  }
  function attach(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const [kind, itemId] = str(new FormData(event.currentTarget), "item").split(":");
    call(async () => api.post(`${url}/resources`, { kind: kind || null, item_id: itemId || null }), "Added. Every mentorship in the programme now has it, and new matches get it too.");
  }
  function saveTemplate(event: FormEvent<HTMLFormElement>, templateId?: string) {
    event.preventDefault();
    const form = event.currentTarget;
    const data = new FormData(form);
    const week = str(data, "suggested_week");
    const body = { title: str(data, "title"), done_means: str(data, "done_means") || null, suggested_week: week ? Number(week) : null };
    call(async () => {
      const r = templateId ? await api.put<{ data: ProgrammeDelivery }>(`${url}/milestone-templates/${templateId}`, body) : await api.post<{ data: ProgrammeDelivery }>(`${url}/milestone-templates`, body);
      if (!templateId) form.reset();
      return r;
    }, templateId ? "Suggested milestone saved." : "Suggested milestone added. Mentors in the programme can add it to a goal.");
  }
  function searchSupporters(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const q = str(new FormData(event.currentTarget), "q");
    void run(async () => {
      setCandidates((await api.get<{ data: { id: string; name: string }[] }>(`${url}/supporter-candidates?q=${encodeURIComponent(q)}`)).data);
      return null;
    });
  }

  return (
    <div className="space-y-4 rounded-lg border p-4">
      <h3 className="text-sm font-semibold">Running {title}</h3>
      <div role="group" aria-label={`Parts of running ${title}`} className="flex flex-wrap gap-2">
        {tabs.map((t) => (
          <Button key={t} type="button" variant={tab === t ? "default" : "outline"} aria-pressed={tab === t} className="min-h-11" onClick={() => setTab(t)}>
            {TAB_LABEL[t]}
          </Button>
        ))}
      </div>
      <Message result={result} />

      {tab === "resources" && (
        <div className="space-y-3 text-sm">
          <p className="text-muted-foreground">
            Modules and materials from your organisation&apos;s library reach every mentorship in the programme. Mentors cannot withdraw them; removing one here withdraws it for everyone.
          </p>
          {d.resources.length === 0 ? (
            <p>No resources yet.</p>
          ) : (
            <ul className="divide-y rounded-lg border">
              {d.resources.map((r) => (
                <li key={r.id} className="flex flex-wrap items-center justify-between gap-2 px-4 py-2">
                  <span className="break-words">
                    {r.title} · {r.kind === "module" ? "Module" : "Material"}
                  </span>
                  {d.you_manage && (
                    <Button
                      type="button"
                      variant="outline"
                      className="min-h-11"
                      disabled={pending}
                      onClick={() => call(async () => api.delete(`${url}/resources/${r.id}`), `${r.title} was removed from the programme's mentorships.`)}
                    >
                      Remove {r.title}
                    </Button>
                  )}
                </li>
              ))}
            </ul>
          )}
          {d.resource_options && d.resources.length < d.limits.resources && d.resource_options.modules.length + d.resource_options.materials.length > 0 && (
            <form aria-label={`Add a resource to ${title}`} onSubmit={attach} className="space-y-2" noValidate>
              <label htmlFor={`resource-${programmeId}`} className="font-medium">
                Published module or library item
              </label>
              <select id={`resource-${programmeId}`} name="item" className={input} defaultValue="">
                <option value="" disabled>
                  Choose one
                </option>
                {d.resource_options.modules.length > 0 && (
                  <optgroup label="Modules">
                    {d.resource_options.modules.map((m) => (
                      <option key={m.id} value={`module:${m.id}`}>
                        {m.title}
                      </option>
                    ))}
                  </optgroup>
                )}
                {d.resource_options.materials.length > 0 && (
                  <optgroup label="Library">
                    {d.resource_options.materials.map((m) => (
                      <option key={m.id} value={`material:${m.id}`}>
                        {m.title} ({m.kind === "link" ? "link" : "file"})
                      </option>
                    ))}
                  </optgroup>
                )}
              </select>
              <Button type="submit" variant="outline" className="min-h-11" disabled={pending}>
                Add to the programme
              </Button>
            </form>
          )}
        </div>
      )}

      {tab === "sessions" && (
        <div className="space-y-3">
          <SessionList sessions={d.sessions} timeZone={timeZone} />
          {d.session_invitees && (
            <SessionForm
              id={programmeId}
              invitees={d.session_invitees}
              durations={d.limits.durations}
              maxPeople={d.limits.session_people}
              timeZone={timeZone}
              pending={pending}
              submit={(body) => call(async () => api.post(`${url}/sessions`, body), "Invitations sent. People accept or decline in YTP.")}
            />
          )}
        </div>
      )}

      {tab === "milestones" && (
        <div className="space-y-3 text-sm">
          <p className="text-muted-foreground">
            Mentors see these and may add them to a goal. A milestone is achieved only when the mentee confirms it.
          </p>
          {d.templates.length === 0 ? (
            <p>No suggested milestones yet.</p>
          ) : (
            <ol className="space-y-2">
              {d.templates.map((t, i) => (
                <li key={`${t.id}-${t.position}`} className="space-y-2 rounded-lg border p-3">
                  <p>
                    <span className="font-medium break-words">{t.title}</span>
                    {t.suggested_week !== null && <> · week {t.suggested_week}</>}
                  </p>
                  {t.done_means && <p className="break-words text-muted-foreground">Done means: {t.done_means}</p>}
                  {d.you_manage && (
                    <div className="flex flex-wrap gap-2">
                      {i > 0 && (
                        <Button type="button" variant="outline" className="min-h-11" disabled={pending} onClick={() => call(async () => api.post(`${url}/milestone-templates/${t.id}/up`), "Moved up.")}>
                          Move {t.title} up
                        </Button>
                      )}
                      {i < d.templates.length - 1 && (
                        <Button type="button" variant="outline" className="min-h-11" disabled={pending} onClick={() => call(async () => api.post(`${url}/milestone-templates/${t.id}/down`), "Moved down.")}>
                          Move {t.title} down
                        </Button>
                      )}
                      <Button
                        type="button"
                        variant="outline"
                        className="min-h-11"
                        disabled={pending}
                        onClick={() => call(async () => api.post(`${url}/milestone-templates/${t.id}/archive`), "Archived. Milestones already added from it stay.")}
                      >
                        Archive {t.title}
                      </Button>
                    </div>
                  )}
                </li>
              ))}
            </ol>
          )}
          {d.you_manage && d.templates.length < d.limits.templates && (
            <form aria-label={`Suggest a milestone for ${title}`} onSubmit={(e) => saveTemplate(e)} className="space-y-2 rounded-lg border p-4" noValidate>
              <div className="space-y-1">
                <label htmlFor={`tpl-title-${programmeId}`} className="font-medium">
                  Milestone
                </label>
                <input id={`tpl-title-${programmeId}`} name="title" className={input} maxLength={150} />
              </div>
              <div className="space-y-1">
                <label htmlFor={`tpl-done-${programmeId}`} className="font-medium">
                  What done looks like (optional)
                </label>
                <input id={`tpl-done-${programmeId}`} name="done_means" className={input} maxLength={500} />
              </div>
              <div className="space-y-1">
                <label htmlFor={`tpl-week-${programmeId}`} className="font-medium">
                  Suggested week of the mentorship (optional, 1 to 78)
                </label>
                <input id={`tpl-week-${programmeId}`} name="suggested_week" type="number" min={1} max={78} inputMode="numeric" className={input} />
              </div>
              <Button type="submit" variant="outline" className="min-h-11" disabled={pending}>
                Add suggested milestone
              </Button>
            </form>
          )}
        </div>
      )}

      {tab === "supporters" && (
        <div className="space-y-3 text-sm">
          <p className="text-muted-foreground">
            Supporting organisations are named on the programme&apos;s page and may offer links for your library. They never see participants or mentors.
          </p>
          {d.supporters.length === 0 ? (
            <p>No supporters yet.</p>
          ) : (
            <ul className="divide-y rounded-lg border">
              {d.supporters.map((s) => (
                <li key={s.id} className="space-y-1 px-4 py-2">
                  <p>
                    <span className="font-medium">{s.organisation.name ?? "Deleted organisation"}</span> · {SUPPORTER_STATUS_LABEL[s.status]}
                    {s.sponsored_places ? ` · ${s.sponsored_places} sponsored places` : ""}
                  </p>
                  {s.statement && <p className="break-words text-muted-foreground">{s.statement}</p>}
                  {d.you_manage && (s.status === "invited" || s.status === "active") && (
                    <Button
                      type="button"
                      variant="outline"
                      className="min-h-11"
                      disabled={pending}
                      onClick={() => call(async () => api.post(`${url}/supporters/${s.id}/end`), "Done.")}
                    >
                      {s.status === "invited" ? "Withdraw the invitation to" : "End support from"} {s.organisation.name ?? "this organisation"}
                    </Button>
                  )}
                </li>
              ))}
            </ul>
          )}
          {d.you_manage && (
            <div className="space-y-2 rounded-lg border p-4">
              <form aria-label="Find a supporting organisation" onSubmit={searchSupporters} className="space-y-2" noValidate>
                <label htmlFor={`sup-q-${programmeId}`} className="font-medium">
                  Organisation name
                </label>
                <input id={`sup-q-${programmeId}`} name="q" className={input} maxLength={100} />
                <Button type="submit" variant="outline" className="min-h-11" disabled={pending}>
                  Search organisations that support mentorship
                </Button>
              </form>
              {candidates !== null &&
                (candidates.length === 0 ? (
                  <p>No verified supporting organisations match.</p>
                ) : (
                  <ul className="space-y-2">
                    {candidates.map((c) => (
                      <li key={c.id} className="flex flex-wrap items-center justify-between gap-2">
                        <span>{c.name}</span>
                        <Button
                          type="button"
                          variant="outline"
                          className="min-h-11"
                          disabled={pending}
                          onClick={() => {
                            setCandidates(null);
                            call(async () => api.post(`${url}/supporters`, { organisation_id: c.id }), `${c.name} was invited. Their administrators answer on their own mentorship page.`);
                          }}
                        >
                          Invite {c.name}
                        </Button>
                      </li>
                    ))}
                  </ul>
                ))}
            </div>
          )}
        </div>
      )}

      {tab === "announcements" && (
        <div className="space-y-3 text-sm">
          <p className="text-muted-foreground">
            One-way announcements to the programme&apos;s participants, its mentors or both. Nobody replies, so participants never see each other. Each
            person gets a notice in YTP and an email, without the text. Announcements cannot be changed once posted.
          </p>
          {d.can_announce && (
            <form aria-label={`Post an announcement in ${title}`} onSubmit={announce} className="space-y-2 rounded-lg border p-4" noValidate>
              <label htmlFor={`ann-aud-${programmeId}`} className="font-medium">
                Send to
              </label>
              <select id={`ann-aud-${programmeId}`} name="audience" className={input} defaultValue="both">
                {(Object.keys(AUDIENCE_LABEL) as AnnouncementAudience[]).map((a) => (
                  <option key={a} value={a}>
                    {AUDIENCE_LABEL[a]}
                  </option>
                ))}
              </select>
              <label htmlFor={`ann-body-${programmeId}`} className="font-medium">
                Announcement text
              </label>
              <textarea id={`ann-body-${programmeId}`} name="body" className={field} rows={4} maxLength={d.limits.announcement_length} required />
              <p className="text-muted-foreground">At most {d.limits.announcements_per_day} announcements a day.</p>
              <Button type="submit" className="min-h-11" disabled={pending}>
                Post announcement
              </Button>
            </form>
          )}
          <AnnouncementList items={d.announcements} empty="No announcements yet." staff />
        </div>
      )}

      {tab === "dashboard" && d.you_manage && (
        <div className="space-y-3 text-sm">
          <p className="text-muted-foreground">
            States and counts only. The dashboard never shows notes, agendas, reflections or module answers. Each view is recorded.
          </p>
          {dashboard === null ? (
            <Button
              type="button"
              variant="outline"
              className="min-h-11"
              disabled={pending}
              onClick={() =>
                void run(async () => {
                  setDashboard((await api.get<{ data: ProgrammeDashboardView }>(`${url}/dashboard`)).data);
                  return null;
                })
              }
            >
              Show the dashboard for {title}
            </Button>
          ) : (
            <ProgrammeDashboardTable view={dashboard} />
          )}
        </div>
      )}
    </div>
  );
}

function Totals({ t, label }: { t: DashboardTotals; label: string }) {
  const rows: [string, number][] = [
    ["Applications waiting", t.applications_waiting],
    ["Participants", t.participants],
    ["Waiting for a mentor", t.waiting_for_mentor],
    ["Active mentorships", t.mentorships_active],
    ["Paused mentorships", t.mentorships_paused],
    ["Completed mentorships", t.mentorships_completed],
    ["Quiet mentorships", t.mentorships_quiet],
    ["Flagged for follow-up", t.mentorships_flagged],
    ["Sessions held", t.sessions_held],
    ["Sessions missed", t.sessions_missed],
    ["Milestones achieved", t.milestones_achieved],
    ["Milestones overdue", t.milestones_overdue],
    ["Milestones waiting for the mentee to confirm", t.milestones_awaiting_confirmation],
    ["Modules completed", t.modules_completed],
  ];
  return (
    <dl aria-label={label} className="grid grid-cols-[1fr_auto] gap-x-4 gap-y-1 rounded-lg border p-4">
      {rows.map(([k, v]) => (
        <div key={k} className="contents">
          <dt>{k}</dt>
          <dd className="text-right font-medium tabular-nums">{v}</dd>
        </div>
      ))}
    </dl>
  );
}

function ProgrammeDashboardTable({ view }: { view: ProgrammeDashboardView }) {
  return (
    <div className="space-y-3">
      <Totals t={view} label={`Totals for ${view.programme.title}`} />
      {view.mentorships.length === 0 ? (
        <p>No programme mentorships yet.</p>
      ) : (
        <ul className="space-y-2">
          {view.mentorships.map((m, i) => (
            <li key={`${m.mentor}-${m.mentee}-${i}`} className="space-y-1 rounded-lg border p-3">
              <p>
                <span className="font-medium">{m.mentee}</span> with {m.mentor} · {m.status}
                {m.quiet && ` · quiet for ${m.days_since_activity} days`}
                {m.flagged && " · flagged for follow-up"}
              </p>
              <p className="text-muted-foreground">
                {m.sessions_held} sessions held · {m.sessions_missed} missed · {m.milestones_achieved} milestones achieved · {m.milestones_overdue} overdue ·{" "}
                {m.modules_completed} modules completed
              </p>
            </li>
          ))}
        </ul>
      )}
      <p className="text-xs text-muted-foreground">A mentorship is quiet after {view.quiet_days} days with no session, milestone, message or module activity.</p>
    </div>
  );
}

/** The organisation's programme dashboard: managers see their programmes; reporting officers and administrators see totals. */
export function OrgProgrammeDashboard({ organisationId }: { organisationId: string }) {
  const { result, pending, run } = useRun();
  const [initial, setView] = useState<OrganisationDashboardView | null>(null);
  return (
    <Section id="programme-dashboard" title="Programme dashboard" description="States and counts for programmes. Never notes, agendas, reflections or module answers. Each view is recorded.">
      <Message result={result} />
      {initial === null ? (
        <Button
          type="button"
          variant="outline"
          className="min-h-11"
          disabled={pending}
          onClick={() =>
            void run(async () => {
              setView((await api.get<{ data: OrganisationDashboardView }>(`/employer/organisations/${organisationId}/mentorship/programme-dashboard`)).data);
              return null;
            })
          }
        >
          Show the programme dashboard
        </Button>
      ) : (
      <div className="space-y-4 text-sm">
        {initial.totals && (
          <div className="space-y-2">
            <h3 className="font-semibold">
              All programmes ({initial.totals.programmes}, {initial.totals.programmes_running} running)
            </h3>
            <Totals t={initial.totals} label="Totals for all programmes" />
          </div>
        )}
        {initial.managed.map((p) => (
          <div key={p.id} className="space-y-2">
            <h3 className="font-semibold break-words">
              {p.title} · {PROGRAMME_STATUS_LABEL[p.status]}
            </h3>
            <Totals t={p} label={`Totals for ${p.title}`} />
          </div>
        ))}
        {!initial.totals && initial.managed.length === 0 && <p>You do not manage a programme yet.</p>}
      </div>
      )}
    </Section>
  );
}

/* Content managers review supporters' links ---------------------------------------------------------- */

export function ContributionReview({ organisationId, initial }: { organisationId: string; initial: ContributionForReview[] }) {
  const base = `/employer/organisations/${organisationId}/mentorship/programme-contributions`;
  const { result, pending, run } = useRun();
  const [rows, setRows] = useState(initial);
  function decide(form: HTMLFormElement, id: string, decision: "accept" | "decline") {
    const message = str(new FormData(form), "message");
    void run(async () => {
      setRows((await api.post<{ data: ContributionForReview[] }>(`${base}/${id}/${decision}`, message ? { message } : {})).data);
      return decision === "accept" ? "Accepted. The link is now in your library; add it to a programme to share it." : "Declined. The supporter sees your message.";
    });
  }
  const waiting = rows.filter((r) => r.status === "submitted");
  return (
    <Section id="programme-contributions" title="Links offered by supporters" description="Supporting organisations offer links for your programmes. Accepted links join your organisation's library.">
      <Message result={result} />
      {waiting.length === 0 ? (
        <p className="text-sm">Nothing is waiting for review.</p>
      ) : (
        <ul className="space-y-3">
          {waiting.map((c) => (
            <li key={c.id}>
              <form aria-label={`Review ${c.title}`} onSubmit={(e) => e.preventDefault()} className="space-y-2 rounded-lg border p-4 text-sm" noValidate>
                <p>
                  <span className="font-medium break-words">{c.title}</span> · from {c.supporter ?? "a deleted organisation"} for {c.programme.title ?? "a programme"}
                </p>
                {c.description && <p className="break-words">{c.description}</p>}
                <p className="break-all">
                  <a href={c.url} target="_blank" rel="noopener noreferrer" className="inline-flex min-h-11 items-center text-primary underline underline-offset-2">
                    {c.url} (opens in a new tab)
                  </a>
                </p>
                <p className="text-muted-foreground">
                  {USAGE_LABEL[c.usage as MaterialUsage] ?? c.usage}
                  {c.licence ? ` · ${c.licence}` : ""}
                </p>
                <label htmlFor={`review-${c.id}`} className="font-medium">
                  Message to the supporter (optional)
                </label>
                <textarea id={`review-${c.id}`} name="message" rows={2} maxLength={500} className={field} />
                <div className="flex flex-wrap gap-2">
                  <Button
                    type="button"
                    className="min-h-11"
                    disabled={pending}
                    onClick={(e) => {
                      if (e.currentTarget.form) decide(e.currentTarget.form, c.id, "accept");
                    }}
                  >
                    Accept {c.title}
                  </Button>
                  <Button
                    type="button"
                    variant="outline"
                    className="min-h-11"
                    disabled={pending}
                    onClick={(e) => {
                      if (e.currentTarget.form) decide(e.currentTarget.form, c.id, "decline");
                    }}
                  >
                    Decline {c.title}
                  </Button>
                </div>
              </form>
            </li>
          ))}
        </ul>
      )}
    </Section>
  );
}

/* The supporting organisation ------------------------------------------------------------------------- */

export function SupportedProgrammes({ organisationId, initial, meta }: { organisationId: string; initial: SupportedProgramme[]; meta: SupportedMeta }) {
  const base = `/employer/organisations/${organisationId}/mentorship/supported-programmes`;
  const { result, pending, run } = useRun();
  const [rows, setRows] = useState(initial);
  const post = (path: string, body: Record<string, unknown>, done: string) =>
    void run(async () => {
      setRows((await api.post<{ data: SupportedProgramme[] }>(`${base}/${path}`, body)).data);
      return done;
    });
  function answer(form: HTMLFormElement, id: string, accept: boolean) {
    const data = new FormData(form);
    const places = str(data, "sponsored_places");
    post(
      `${id}/${accept ? "accept" : "decline"}`,
      { statement: str(data, "statement") || null, sponsored_places: places ? Number(places) : null },
      accept ? "You now support the programme. Your statement shows on its page." : "Invitation declined.",
    );
  }
  function contribute(event: FormEvent<HTMLFormElement>, id: string) {
    event.preventDefault();
    const form = event.currentTarget;
    const data = new FormData(form);
    post(
      `${id}/contributions`,
      { title: str(data, "title"), description: str(data, "description") || null, url: str(data, "url"), usage: str(data, "usage"), licence: str(data, "licence") || null },
      "Link offered. The programme's content managers review it.",
    );
    form.reset();
  }
  return (
    <Section
      id="supported-programmes"
      title="Programmes you support"
      description="Programmes that invited your organisation to support them. You never see participants or mentors; you may offer links for the programme's library."
    >
      <Message result={result} />
      {rows.length === 0 ? (
        <p className="text-sm">No programme has invited you yet.</p>
      ) : (
        <ul className="space-y-3">
          {rows.map((s) => (
            <li key={`${s.id}-${s.status}`}>
              <article aria-label={`Supported programme ${s.programme?.title ?? ""}`} className="space-y-2 rounded-lg border p-4 text-sm">
                <p>
                  <span className="font-medium break-words">{s.programme?.title ?? "Deleted programme"}</span> · {SUPPORTER_STATUS_LABEL[s.status]}
                </p>
                {s.programme && (
                  <p className="text-muted-foreground">
                    {s.programme.organisation.name} · {programmeDates(s.programme)}
                  </p>
                )}
                {s.programme && <p className="break-words">{s.programme.summary}</p>}
                {s.status === "invited" && (
                  <form aria-label={`Answer the invitation from ${s.programme?.title ?? "the programme"}`} onSubmit={(e) => e.preventDefault()} className="space-y-2" noValidate>
                    <label htmlFor={`statement-${s.id}`} className="font-medium">
                      Statement shown on the programme&apos;s page (needed to accept)
                    </label>
                    <textarea id={`statement-${s.id}`} name="statement" rows={2} maxLength={500} className={field} />
                    <label htmlFor={`places-${s.id}`} className="font-medium">
                      Places you sponsor (optional)
                    </label>
                    <input id={`places-${s.id}`} name="sponsored_places" type="number" min={0} max={500} inputMode="numeric" className={input} />
                    <div className="flex flex-wrap gap-2">
                      <Button
                        type="button"
                        className="min-h-11"
                        disabled={pending}
                        onClick={(e) => {
                          if (e.currentTarget.form) answer(e.currentTarget.form, s.id, true);
                        }}
                      >
                        Accept and support
                      </Button>
                      <Button
                        type="button"
                        variant="outline"
                        className="min-h-11"
                        disabled={pending}
                        onClick={(e) => {
                          if (e.currentTarget.form) answer(e.currentTarget.form, s.id, false);
                        }}
                      >
                        Decline
                      </Button>
                    </div>
                  </form>
                )}
                {s.status === "active" && (
                  <>
                    {s.statement && <p className="break-words">Your statement: {s.statement}</p>}
                    <form aria-label={`Offer a link to ${s.programme?.title ?? "the programme"}`} onSubmit={(e) => contribute(e, s.id)} className="space-y-2 rounded-lg border p-3" noValidate>
                      <p className="text-muted-foreground">Links only, starting with https. Up to {meta.max_waiting} can wait for review.</p>
                      <label htmlFor={`c-title-${s.id}`} className="font-medium">
                        Title
                      </label>
                      <input id={`c-title-${s.id}`} name="title" className={input} maxLength={150} />
                      <label htmlFor={`c-url-${s.id}`} className="font-medium">
                        Web address
                      </label>
                      <input id={`c-url-${s.id}`} name="url" type="url" className={input} maxLength={500} />
                      <label htmlFor={`c-desc-${s.id}`} className="font-medium">
                        Description (optional)
                      </label>
                      <textarea id={`c-desc-${s.id}`} name="description" rows={2} maxLength={1000} className={field} />
                      <label htmlFor={`c-usage-${s.id}`} className="font-medium">
                        May the programme use it?
                      </label>
                      <select id={`c-usage-${s.id}`} name="usage" className={input} defaultValue="own">
                        {meta.usages.map((u) => (
                          <option key={u} value={u}>
                            {USAGE_LABEL[u as MaterialUsage] ?? u}
                          </option>
                        ))}
                      </select>
                      <label htmlFor={`c-licence-${s.id}`} className="font-medium">
                        Licence (for an open licence)
                      </label>
                      <input id={`c-licence-${s.id}`} name="licence" className={input} maxLength={150} />
                      <Button type="submit" variant="outline" className="min-h-11" disabled={pending}>
                        Offer the link
                      </Button>
                    </form>
                    <Button type="button" variant="outline" className="min-h-11" disabled={pending} onClick={() => post(`${s.id}/end`, {}, "You no longer support the programme.")}>
                      Stop supporting {s.programme?.title ?? "the programme"}
                    </Button>
                  </>
                )}
                {s.contributions.length > 0 && (
                  <ul className="space-y-1">
                    {s.contributions.map((c) => (
                      <li key={c.id} className="break-words">
                        {c.title} · {CONTRIBUTION_STATUS_LABEL[c.status]}
                        {c.review_message && <span className="block text-muted-foreground">Their message: {c.review_message}</span>}
                      </li>
                    ))}
                  </ul>
                )}
              </article>
            </li>
          ))}
        </ul>
      )}
    </Section>
  );
}

/* Programme mentors ---------------------------------------------------------------------------------- */

export function MentorProgrammeSessions({ programmeId, title, timeZone }: { programmeId: string; title: string; timeZone: string }) {
  const url = `/mentorship/programme-mentoring/${programmeId}/sessions`;
  const { result, pending, run } = useRun();
  const [d, setD] = useState<MentorProgrammeSessions | null>(null);
  return (
    <div className="space-y-3">
      <Message result={result} />
      {d === null ? (
        <Button
          type="button"
          variant="outline"
          className="min-h-11"
          disabled={pending}
          onClick={() =>
            void run(async () => {
              setD((await api.get<{ data: MentorProgrammeSessions }>(url)).data);
              return null;
            })
          }
        >
          Sessions for {title}
        </Button>
      ) : (
        <>
          <SessionList sessions={d.sessions} timeZone={timeZone} />
          {d.programme.status === "active" && (
            <SessionForm
              id={programmeId}
              invitees={d.session_invitees}
              durations={d.limits.durations}
              maxPeople={d.limits.session_people}
              timeZone={timeZone}
              pending={pending}
              submit={(body) =>
                void run(async () => {
                  const r = await api.post<{ data: MentorProgrammeSessions; online_only_warning?: string | null }>(url, body);
                  setD(r.data);
                  return r.online_only_warning ? `Invitations sent. ${r.online_only_warning}` : "Invitations sent.";
                })
              }
            />
          )}
        </>
      )}
    </div>
  );
}

/* M7.8b announcements (M7_8_PLAN §4.4, D-189, Q13) -------------------------------------------------- */

/** A programme's announcements, newest first. Participants and mentors see the organisation as the sender (`from`). */
export function AnnouncementList({
  items,
  empty,
  staff = false,
  from,
}: {
  items: ProgrammeAnnouncement[];
  empty: string;
  staff?: boolean;
  from?: string | null;
}) {
  if (items.length === 0) return <p className="text-sm text-muted-foreground">{empty}</p>;
  return (
    <ol aria-label="Announcements" className="space-y-2">
      {items.map((a) => (
        <li key={a.id} className="rounded-lg border p-3 text-sm">
          <p className="text-muted-foreground">
            {zonedTime(a.posted_at, "Africa/Lusaka")}
            {staff && a.audience ? ` · to ${AUDIENCE_LABEL[a.audience].toLowerCase()}` : ""}
            {staff && a.author ? ` · by ${a.author}` : ""}
            {!staff && from ? ` · from ${from}` : ""}
          </p>
          <p className="mt-1 break-words whitespace-pre-line">{a.body}</p>
          {!staff && (
            <div className="mt-2">
              <ReportButton targetType="announcement" targetId={a.id} what="this announcement" />
            </div>
          )}
        </li>
      ))}
    </ol>
  );
}
