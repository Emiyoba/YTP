"use client";

import Link from "next/link";
import { useState, type FormEvent } from "react";

import { FormMessage } from "@/components/forms/form-parts";
import { Section } from "@/components/mentorship/mentee-mentorship";
import { SharedProfile } from "@/components/mentorship/mentor-requests";
import { AnnouncementList, MentorProgrammeSessions, ProgrammeDeliveryPanel } from "@/components/mentorship/programme-delivery";
import { ReportButton } from "@/components/mentorship/report-button";
import { Button } from "@/components/ui/button";
import { ApiError, api, describeError } from "@/lib/api-client";
import {
  ADMISSION_LABEL,
  APPLICATION_STATUS_LABEL,
  PARTICIPANT_STATUS_LABEL,
  PROGRAMME_ACTION_LABEL,
  PROGRAMME_STATUS_LABEL,
  calendarDate,
  myProgrammeLabel,
  placesLabel,
  programmeDates,
  shortDate,
  type MyProgrammeApplication,
  type ProgrammeAction,
  type ProgrammeCard,
  type ProgrammeDetail,
  type ProgrammeFull,
  type ProgrammeInvitation,
  type ProgrammeMemberRow,
  type ProgrammeOffer,
  type ProgrammeRow,
  type ProgrammesMeta,
  type SharedTalentProfile,
  type Topic,
} from "@/lib/mentorship";

/*
 * M7.7a "Programmes and places" (M7_7_PLAN §4.6, D-179). The organisation's programmes (managers, admins and
 * coordinators), programme discovery and applying for mentees, and programme invitations and offered
 * participants for mentors. First data comes from the server page; later data only after a click.
 */

const field = "w-full rounded-md border bg-background px-3 py-2 text-sm";
const input = "h-11 w-full rounded-md border bg-background px-3 text-sm";

type Result = { tone: "success" | "error"; text: string } | null;

/** Like useAction, but a validation error shows its own message whatever the field. */
function useRun() {
  const [result, setResult] = useState<Result>(null);
  const [pending, setPending] = useState(false);
  const [errors, setErrors] = useState<ApiError | null>(null);
  async function run(action: () => Promise<string | null>) {
    setPending(true);
    setResult(null);
    setErrors(null);
    try {
      const text = await action();
      if (text) setResult({ tone: "success", text });
    } catch (e) {
      if (e instanceof ApiError && e.status === 422) {
        setErrors(e);
        setResult({ tone: "error", text: Object.values(e.errors).flat()[0] ?? "Please check the highlighted fields." });
      } else setResult({ tone: "error", text: describeError(e) });
    } finally {
      setPending(false);
    }
  }
  return { result, pending, errors, run };
}

function Message({ result }: { result: Result }) {
  return result ? (
    <div className="mb-4">
      <FormMessage tone={result.tone}>{result.text}</FormMessage>
    </div>
  ) : null;
}

/* The organisation ------------------------------------------------------------------------------ */

function ProgrammeForm({
  label,
  initial,
  topics,
  meta,
  submit,
  pending,
  errors,
}: {
  label: string;
  initial: ProgrammeRow | null;
  topics: Topic[];
  meta: ProgrammesMeta;
  submit: (body: Record<string, unknown>) => void;
  pending: boolean;
  errors: ApiError | null;
}) {
  const p = initial;
  const prefix = p ? `p_${p.id}` : "new_programme";
  function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const f = new FormData(event.currentTarget);
    const text = (name: string) => String(f.get(`${prefix}_${name}`) ?? "").trim();
    const limit = text("per_mentor_limit");
    submit({
      title: text("title"),
      summary: text("summary"),
      description: text("description"),
      objectives: text("objectives") || null,
      eligibility: text("eligibility")
        .split("\n")
        .map((e) => e.trim())
        .filter(Boolean),
      admission: text("admission"),
      places: Number(text("places")),
      per_mentor_limit: limit ? Number(limit) : null,
      applications_open_on: text("open"),
      applications_close_on: text("close"),
      starts_on: text("starts"),
      ends_on: text("ends"),
      topics: f.getAll(`${prefix}_topics`).map(String),
    });
  }
  const err = (name: string) => errors?.field(name) && <p className="text-sm text-destructive">{errors.field(name)}</p>;
  const id = (name: string) => `${prefix}_${name}`;

  return (
    <form aria-label={label} onSubmit={onSubmit} className="space-y-3" noValidate>
      <div className="space-y-1">
        <label htmlFor={id("title")} className="text-sm font-medium">
          Programme title
        </label>
        <input id={id("title")} name={id("title")} className={input} maxLength={150} defaultValue={p?.title ?? ""} />
        {err("title")}
      </div>
      <div className="space-y-1">
        <label htmlFor={id("summary")} className="text-sm font-medium">
          One-line summary
        </label>
        <input id={id("summary")} name={id("summary")} className={input} maxLength={300} defaultValue={p?.summary ?? ""} />
        {err("summary")}
      </div>
      <div className="space-y-1">
        <label htmlFor={id("description")} className="text-sm font-medium">
          What the programme offers
        </label>
        <textarea id={id("description")} name={id("description")} rows={4} maxLength={4000} className={field} defaultValue={p?.description ?? ""} />
        {err("description")}
      </div>
      <div className="space-y-1">
        <label htmlFor={id("objectives")} className="text-sm font-medium">
          Objectives (optional)
        </label>
        <textarea id={id("objectives")} name={id("objectives")} rows={2} maxLength={1000} className={field} defaultValue={p?.objectives ?? ""} />
      </div>
      <div className="space-y-1">
        <label htmlFor={id("eligibility")} className="text-sm font-medium">
          Who can apply (one point a line, at most {meta.max_eligibility})
        </label>
        <textarea id={id("eligibility")} name={id("eligibility")} rows={3} className={field} defaultValue={(p?.eligibility ?? []).join("\n")} />
        <p className="text-xs text-muted-foreground">Applicants confirm they meet these. YTP checks nothing automatically.</p>
        {err("eligibility")}
      </div>
      <fieldset className="space-y-1">
        <legend className="text-sm font-medium">How people join</legend>
        {(["reviewed", "first_come"] as const).map((a) => (
          <label key={a} className="flex min-h-11 items-center gap-2 text-sm">
            <input type="radio" name={id("admission")} value={a} defaultChecked={(p?.admission ?? "reviewed") === a} className="h-5 w-5" />
            {ADMISSION_LABEL[a]}
          </label>
        ))}
      </fieldset>
      <div className="grid gap-3 sm:grid-cols-2">
        <div className="space-y-1">
          <label htmlFor={id("places")} className="text-sm font-medium">
            Places
          </label>
          <input id={id("places")} name={id("places")} type="number" min={1} max={meta.max_places} className={input} defaultValue={p?.places ?? 10} />
          {err("places")}
        </div>
        <div className="space-y-1">
          <label htmlFor={id("per_mentor_limit")} className="text-sm font-medium">
            Most participants per mentor (optional)
          </label>
          <input id={id("per_mentor_limit")} name={id("per_mentor_limit")} type="number" min={1} max={20} className={input} defaultValue={p?.per_mentor_limit ?? ""} />
        </div>
        <div className="space-y-1">
          <label htmlFor={id("open")} className="text-sm font-medium">
            Applications open
          </label>
          <input id={id("open")} name={id("open")} type="date" className={input} defaultValue={p?.applications_open_on ?? meta.today} />
        </div>
        <div className="space-y-1">
          <label htmlFor={id("close")} className="text-sm font-medium">
            Applications close
          </label>
          <input id={id("close")} name={id("close")} type="date" className={input} defaultValue={p?.applications_close_on ?? ""} />
          {err("applications_close_on")}
        </div>
        <div className="space-y-1">
          <label htmlFor={id("starts")} className="text-sm font-medium">
            Programme starts
          </label>
          <input id={id("starts")} name={id("starts")} type="date" className={input} defaultValue={p?.starts_on ?? ""} />
          {err("starts_on")}
        </div>
        <div className="space-y-1">
          <label htmlFor={id("ends")} className="text-sm font-medium">
            Programme ends (at most {meta.max_months} months)
          </label>
          <input id={id("ends")} name={id("ends")} type="date" className={input} defaultValue={p?.ends_on ?? ""} />
          {err("ends_on")}
        </div>
      </div>
      <fieldset className="space-y-1">
        <legend className="text-sm font-medium">Topics (1 to {meta.max_topics})</legend>
        <div className="grid gap-1 sm:grid-cols-2">
          {topics.map((t) => (
            <label key={t.id} className="flex min-h-11 items-center gap-2 text-sm">
              <input type="checkbox" name={id("topics")} value={t.id} defaultChecked={p?.topics.some((x) => x.id === t.id)} className="h-5 w-5" />
              {t.name}
            </label>
          ))}
        </div>
        {err("topics")}
      </fieldset>
      <Button type="submit" className="min-h-11" disabled={pending}>
        {p ? "Save programme" : "Create draft programme"}
      </Button>
    </form>
  );
}

function ApplicationCard({ base, a, canDecide, onChange }: { base: string; a: NonNullable<ProgrammeFull["applications"]>[number]; canDecide: boolean; onChange: () => Promise<void> }) {
  const { result, pending, run } = useRun();
  const [profile, setProfile] = useState<SharedTalentProfile | null | undefined>(undefined);
  const name = a.applicant ?? "Deleted account";
  function decide(form: HTMLFormElement, decision: "accept" | "decline") {
    const message = String(new FormData(form).get(`app_msg_${a.id}`) ?? "").trim();
    void run(async () => {
      await api.post(`${base}/applications/${a.id}/${decision}`, { message: message || null });
      await onChange();
      return null;
    });
  }
  function openProfile() {
    void run(async () => {
      setProfile((await api.get<{ data: { talent_profile: SharedTalentProfile | null } }>(`${base}/applications/${a.id}`)).data.talent_profile);
      return null;
    });
  }
  return (
    <article aria-label={`Application from ${name}`} className="space-y-2 rounded-lg border p-4 text-sm">
      <Message result={result} />
      <p>
        <span className="font-medium">{name}</span> · {APPLICATION_STATUS_LABEL[a.status]} · applied {shortDate(a.applied_at)}
      </p>
      <p className="whitespace-pre-line">{a.statement}</p>
      {a.decision_message && <p className="text-muted-foreground">Your message: {a.decision_message}</p>}
      {a.share_talent_profile && profile === undefined && (
        <Button type="button" variant="outline" className="min-h-11" disabled={pending} onClick={openProfile}>
          Open {name}&apos;s shared YTP profile
        </Button>
      )}
      {profile && <SharedProfile profile={profile} />}
      {profile === null && <p>The shared profile is not available now.</p>}
      {canDecide && a.status === "submitted" && (
        <form aria-label={`Answer the application from ${name}`} onSubmit={(e) => {
            e.preventDefault();
            decide(e.currentTarget, "accept");
          }} className="space-y-2" noValidate>
          <label htmlFor={`app_msg_${a.id}`} className="text-sm font-medium">
            Message to {name} (optional)
          </label>
          <textarea id={`app_msg_${a.id}`} name={`app_msg_${a.id}`} rows={2} maxLength={500} className={field} />
          <div className="flex flex-wrap gap-2">
            <Button type="submit" className="min-h-11" disabled={pending}>
              Accept {name}
            </Button>
            <Button
              type="button"
              variant="outline"
              className="min-h-11"
              disabled={pending}
              onClick={(e) => {
                const form = e.currentTarget.form;
                if (form) decide(form, "decline");
              }}
            >
              Decline {name}
            </Button>
          </div>
        </form>
      )}
    </article>
  );
}

function MemberCard({ base, m, canOffer, canRemove, onChange }: { base: string; m: ProgrammeMemberRow; canOffer: boolean; canRemove: boolean; onChange: () => Promise<void> }) {
  const { result, pending, run } = useRun();
  const [mentors, setMentors] = useState<{ user_id: string; name: string }[] | null>(null);
  const name = m.mentee ?? "Deleted account";
  function load() {
    void run(async () => {
      setMentors((await api.get<{ data: { offerable_mentors: { user_id: string; name: string }[] } }>(`${base}/members/${m.id}`)).data.offerable_mentors);
      return null;
    });
  }
  function offer(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const mentor = String(new FormData(event.currentTarget).get(`offer_${m.id}`) ?? "");
    void run(async () => {
      await api.post(`${base}/members/${m.id}/offer`, { mentor_id: mentor || null });
      await onChange();
      return null;
    });
  }
  function remove(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const reason = String(new FormData(event.currentTarget).get(`remove_${m.id}`) ?? "").trim();
    void run(async () => {
      await api.post(`${base}/members/${m.id}/remove`, { reason });
      await onChange();
      return null;
    });
  }
  return (
    <article aria-label={`Participant ${name}`} className="space-y-2 rounded-lg border p-4 text-sm">
      <Message result={result} />
      <p>
        <span className="font-medium">{name}</span> · {PARTICIPANT_STATUS_LABEL[m.status]}
        {m.offered_to && <> to {m.offered_to}</>}
        {m.mentor && <> · mentor {m.mentor}</>} · joined {shortDate(m.joined_at)}
      </p>
      {m.removal_reason && <p className="text-muted-foreground">Reason given: {m.removal_reason}</p>}
      {canOffer && m.status === "waiting_for_mentor" && mentors === null && (
        <Button type="button" variant="outline" className="min-h-11" disabled={pending} onClick={load}>
          Find a mentor for {name}
        </Button>
      )}
      {mentors !== null &&
        (mentors.length === 0 ? (
          <p>None of the programme&apos;s mentors can take {name} now (they may be full or at the programme&apos;s limit).</p>
        ) : (
          <form aria-label={`Offer ${name} to a mentor`} onSubmit={offer} className="space-y-2" noValidate>
            <label htmlFor={`offer_${m.id}`} className="text-sm font-medium">
              Programme mentor
            </label>
            <select id={`offer_${m.id}`} name={`offer_${m.id}`} className={input} defaultValue="">
              <option value="" disabled>
                Choose a mentor
              </option>
              {mentors.map((x) => (
                <option key={x.user_id} value={x.user_id}>
                  {x.name}
                </option>
              ))}
            </select>
            <p className="text-xs text-muted-foreground">The mentor has 7 days to answer. If they decline or do not answer, {name} comes back to you.</p>
            <Button type="submit" className="min-h-11" disabled={pending}>
              Offer {name}
            </Button>
          </form>
        ))}
      {canRemove && ["waiting_for_mentor", "offered", "matched"].includes(m.status) && (
        <details>
          <summary className="inline-flex min-h-11 cursor-pointer items-center">Remove {name} from the programme</summary>
          <form aria-label={`Remove ${name}`} onSubmit={remove} className="mt-2 space-y-2" noValidate>
            <label htmlFor={`remove_${m.id}`} className="text-sm font-medium">
              Reason {name} will see
            </label>
            <textarea id={`remove_${m.id}`} name={`remove_${m.id}`} rows={2} maxLength={500} className={field} />
            <Button type="submit" variant="outline" className="min-h-11" disabled={pending}>
              Remove from programme
            </Button>
          </form>
        </details>
      )}
    </article>
  );
}

function ProgrammePanel({ base, initial, topics, meta, onListChange, timeZone }: { base: string; initial: ProgrammeFull; topics: Topic[]; meta: ProgrammesMeta; onListChange: () => Promise<void>; timeZone: string }) {
  const { result, pending, errors, run } = useRun();
  const [p, setP] = useState(initial);
  const [editing, setEditing] = useState(false);
  const url = `${base}/${p.id}`;
  const reload = async () => setP((await api.get<{ data: ProgrammeFull }>(url)).data);

  function act(action: Exclude<ProgrammeAction, "edit">, note?: string) {
    void run(async () => {
      if (action === "delete") {
        await api.delete(url);
        await onListChange();
        return null;
      }
      const updated = (await api.post<{ data: ProgrammeFull }>(`${url}/actions/${action}`, note ? { note } : {})).data;
      setP(updated);
      await onListChange();
      return `Done. The programme is now: ${PROGRAMME_STATUS_LABEL[updated.status].toLowerCase()}.`;
    });
  }
  function onAct(form: HTMLFormElement, action: Exclude<ProgrammeAction, "edit">) {
    const note = String(new FormData(form).get(`note_${p.id}`) ?? "").trim();
    act(action, note || undefined);
  }
  function save(body: Record<string, unknown>) {
    void run(async () => {
      setP((await api.put<{ data: ProgrammeFull }>(url, body)).data);
      setEditing(false);
      await onListChange();
      return "Programme saved.";
    });
  }
  function invite(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const user = String(new FormData(event.currentTarget).get(`invite_${p.id}`) ?? "");
    void run(async () => {
      setP((await api.post<{ data: ProgrammeFull }>(`${url}/mentors`, { user_id: user || null })).data);
      return "Invitation sent. The mentor accepts or declines in their Mentor workspace.";
    });
  }
  function endMentor(id: string, name: string | null) {
    void run(async () => {
      setP((await api.post<{ data: ProgrammeFull }>(`${url}/mentors/${id}/end`)).data);
      return `${name ?? "The mentor"} is no longer in the programme. Their participants wait for a new mentor.`;
    });
  }
  function addManager(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const member = String(new FormData(event.currentTarget).get(`manager_${p.id}`) ?? "");
    void run(async () => {
      setP((await api.post<{ data: ProgrammeFull }>(`${url}/managers`, { member_id: member || null })).data);
      return "Manager added.";
    });
  }
  function removeManager(id: string) {
    void run(async () => {
      setP((await api.delete<{ data: ProgrammeFull }>(`${url}/managers/${id}`)).data);
      return "Manager removed.";
    });
  }
  const manages = p.can.length > 0 || p.you_manage;
  const actions = p.can.filter((a): a is Exclude<ProgrammeAction, "edit"> => a !== "edit");
  const candidates = meta.managers_available.filter((c) => !p.managers.some((m) => m.member_id === c.member_id));

  return (
    <div className="space-y-5 pt-2">
      <Message result={result} />
      <p className="text-sm">
        {PROGRAMME_STATUS_LABEL[p.status]} · {placesLabel(p)} · {programmeDates(p)}
      </p>
      {p.status_note && <p className="text-sm text-muted-foreground">Note: {p.status_note}</p>}

      {manages && actions.length > 0 && (
        <form aria-label={`Change the status of ${p.title}`} onSubmit={(e) => e.preventDefault()} className="space-y-2" noValidate>
          {(actions.includes("complete") || actions.includes("suspend")) && (
            <>
              <label htmlFor={`note_${p.id}`} className="text-sm font-medium">
                Reason (needed to complete before the end date; shown to participants)
              </label>
              <textarea id={`note_${p.id}`} name={`note_${p.id}`} rows={2} maxLength={500} className={field} />
            </>
          )}
          <div className="flex flex-wrap gap-2">
            {actions.map((a) => (
              <Button
                key={a}
                type="button"
                variant={a === "publish" || a === "start" ? "default" : "outline"}
                className="min-h-11"
                disabled={pending}
                onClick={(e) => {
                  const form = e.currentTarget.form;
                  if (form) onAct(form, a);
                }}
              >
                {PROGRAMME_ACTION_LABEL[a]}
              </Button>
            ))}
          </div>
        </form>
      )}

      {manages && p.can.includes("edit") && (
        <div>
          {editing ? (
            <ProgrammeForm label={`Edit ${p.title}`} initial={p} topics={topics} meta={meta} submit={save} pending={pending} errors={errors} />
          ) : (
            <Button type="button" variant="outline" className="min-h-11" onClick={() => setEditing(true)}>
              Edit the programme details
            </Button>
          )}
        </div>
      )}

      <div className="space-y-2">
        <h3 className="text-sm font-semibold">Mentors in the programme</h3>
        {p.mentors.length === 0 ? (
          <p className="text-sm">No mentors yet. At least one must accept before the programme is published.</p>
        ) : (
          <ul className="divide-y rounded-lg border text-sm">
            {p.mentors.map((m) => (
              <li key={m.id} className="flex flex-wrap items-center justify-between gap-2 px-4 py-2">
                <span>
                  {m.name ?? "Deleted account"} · {m.status === "invited" ? "Invited" : "Taking part"}
                </span>
                {manages && (
                  <Button type="button" variant="outline" className="min-h-11" disabled={pending} onClick={() => endMentor(m.id, m.name)}>
                    {m.status === "invited" ? "Withdraw invitation" : "End place"} for {m.name ?? "this mentor"}
                  </Button>
                )}
              </li>
            ))}
          </ul>
        )}
        {manages && p.invitable_mentors && p.invitable_mentors.length > 0 && (
          <form aria-label={`Invite a mentor to ${p.title}`} onSubmit={invite} className="space-y-2" noValidate>
            <label htmlFor={`invite_${p.id}`} className="text-sm font-medium">
              Affiliated mentor
            </label>
            <select id={`invite_${p.id}`} name={`invite_${p.id}`} className={input} defaultValue="">
              <option value="" disabled>
                Choose a mentor
              </option>
              {p.invitable_mentors.map((m) => (
                <option key={m.user_id} value={m.user_id}>
                  {m.name}
                </option>
              ))}
            </select>
            <Button type="submit" variant="outline" className="min-h-11" disabled={pending}>
              Invite mentor
            </Button>
          </form>
        )}
      </div>

      <div className="space-y-2">
        <h3 className="text-sm font-semibold">Managers</h3>
        <ul className="divide-y rounded-lg border text-sm">
          {p.managers.map((m) => (
            <li key={m.id} className="flex flex-wrap items-center justify-between gap-2 px-4 py-2">
              <span>{m.name ?? "Former member"}</span>
              {p.you_administer && p.managers.length > 1 && (
                <Button type="button" variant="outline" className="min-h-11" disabled={pending} onClick={() => removeManager(m.id)}>
                  Remove {m.name ?? "manager"}
                </Button>
              )}
            </li>
          ))}
        </ul>
        {(manages || p.you_administer) && candidates.length > 0 && (
          <form aria-label={`Add a manager to ${p.title}`} onSubmit={addManager} className="space-y-2" noValidate>
            <label htmlFor={`manager_${p.id}`} className="text-sm font-medium">
              Member with the programme manager permission
            </label>
            <select id={`manager_${p.id}`} name={`manager_${p.id}`} className={input} defaultValue="">
              <option value="" disabled>
                Choose a member
              </option>
              {candidates.map((c) => (
                <option key={c.member_id} value={c.member_id}>
                  {c.name}
                </option>
              ))}
            </select>
            <Button type="submit" variant="outline" className="min-h-11" disabled={pending}>
              Add manager
            </Button>
          </form>
        )}
      </div>

      {p.applications && (
        <div className="space-y-2">
          <h3 className="text-sm font-semibold">Applications</h3>
          {p.applications.length === 0 ? (
            <p className="text-sm">No applications yet.</p>
          ) : (
            <ul className="space-y-3">
              {p.applications.map((a) => (
                <li key={`${a.id}-${a.status}`}>
                  <ApplicationCard base={url} a={a} canDecide={manages} onChange={reload} />
                </li>
              ))}
            </ul>
          )}
        </div>
      )}

      <div className="space-y-2">
        <h3 className="text-sm font-semibold">Participants</h3>
        {p.members.length === 0 ? (
          <p className="text-sm">No participants yet. People who confirm their place appear here.</p>
        ) : (
          <ul className="space-y-3">
            {p.members.map((m) => (
              <li key={`${m.id}-${m.status}`}>
                <MemberCard base={url} m={m} canOffer={p.you_coordinate && p.status === "active"} canRemove={manages} onChange={reload} />
              </li>
            ))}
          </ul>
        )}
        {p.you_coordinate && p.status !== "active" && p.members.some((m) => m.status === "waiting_for_mentor") && (
          <p className="text-xs text-muted-foreground">Participants are matched with mentors once the programme has started.</p>
        )}
      </div>

      {p.status !== "draft" && <ProgrammeDeliveryPanel base={base} programmeId={p.id} title={p.title} timeZone={timeZone} />}
    </div>
  );
}

function ProgrammeListItem({ base, row, topics, meta, onListChange, timeZone }: { base: string; row: ProgrammeRow; topics: Topic[]; meta: ProgrammesMeta; onListChange: () => Promise<void>; timeZone: string }) {
  const { result, pending, run } = useRun();
  const [full, setFull] = useState<ProgrammeFull | null>(null);
  function open() {
    void run(async () => {
      setFull((await api.get<{ data: ProgrammeFull }>(`${base}/${row.id}`)).data);
      return null;
    });
  }
  return (
    <article aria-label={`Programme ${row.title}`} className="space-y-2 rounded-lg border p-4 text-sm">
      <Message result={result} />
      <p>
        <span className="font-medium">{row.title}</span> · {PROGRAMME_STATUS_LABEL[row.status]}
      </p>
      <p className="text-muted-foreground">
        {placesLabel(row)} · {row.applications_waiting} waiting for an answer · {row.waiting_for_mentor} waiting for a mentor · {row.matched} matched
      </p>
      {full === null ? (
        <Button type="button" variant="outline" className="min-h-11" disabled={pending} onClick={open}>
          Open {row.title}
        </Button>
      ) : (
        <ProgrammePanel base={base} initial={full} topics={topics} meta={meta} onListChange={onListChange} timeZone={timeZone} />
      )}
    </article>
  );
}

/** The organisation's programmes (P2): managers see their own; admins and coordinators see all. */
export function OrgProgrammes({ organisationId, initial, meta, topics, timeZone = "Africa/Lusaka" }: { organisationId: string; initial: ProgrammeRow[]; meta: ProgrammesMeta; topics: Topic[]; timeZone?: string }) {
  const base = `/employer/organisations/${organisationId}/mentorship/programmes`;
  const { result, pending, errors, run } = useRun();
  const [rows, setRows] = useState(initial);
  const [creating, setCreating] = useState(false);
  const reload = async () => setRows((await api.get<{ data: ProgrammeRow[] }>(base)).data);
  function create(body: Record<string, unknown>) {
    void run(async () => {
      await api.post(base, body);
      await reload();
      setCreating(false);
      return "Draft programme created. Invite at least one affiliated mentor, then publish it.";
    });
  }
  const running = rows.filter((r) => r.status !== "completed" && r.status !== "archived");
  const past = rows.filter((r) => r.status === "completed" || r.status === "archived");

  return (
    <Section
      id="programmes"
      title="Programmes"
      description="Mentorship programmes your organisation runs. People apply, confirm their place and are matched with one of the programme's mentors, who agrees first."
    >
      <Message result={result} />
      {meta.can_create && (
        <div className="mb-4">
          {creating ? (
            <ProgrammeForm label="New programme" initial={null} topics={topics} meta={meta} submit={create} pending={pending} errors={errors} />
          ) : (
            <Button type="button" className="min-h-11" onClick={() => setCreating(true)}>
              Create a programme
            </Button>
          )}
        </div>
      )}
      {running.length === 0 ? (
        <p className="text-sm">No programmes yet.</p>
      ) : (
        <ul className="space-y-3">
          {running.map((r) => (
            <li key={r.id}>
              <ProgrammeListItem base={base} row={r} topics={topics} meta={meta} onListChange={reload} timeZone={timeZone} />
            </li>
          ))}
        </ul>
      )}
      {past.length > 0 && (
        <details className="mt-4 text-sm">
          <summary className="inline-flex min-h-11 cursor-pointer items-center">Completed and archived programmes</summary>
          <ul className="mt-2 space-y-3">
            {past.map((r) => (
              <li key={r.id}>
                <ProgrammeListItem base={base} row={r} topics={topics} meta={meta} onListChange={reload} timeZone={timeZone} />
              </li>
            ))}
          </ul>
        </details>
      )}
    </Section>
  );
}

/* Mentees --------------------------------------------------------------------------------------- */

/** Programmes to find (M7.7a §4.2): a list from the server page, filtered by a click. */
export function ProgrammeFinder({ initial }: { initial: ProgrammeCard[] }) {
  const { result, pending, run } = useRun();
  const [rows, setRows] = useState(initial);
  function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const f = new FormData(event.currentTarget);
    const q = new URLSearchParams();
    const text = String(f.get("programme_q") ?? "").trim();
    if (text) q.set("q", text);
    if (f.get("programme_open")) q.set("open", "1");
    void run(async () => {
      setRows((await api.get<{ data: ProgrammeCard[] }>(`/mentorship/programmes?${q.toString()}`)).data);
      return null;
    });
  }
  return (
    <Section id="programmes" title="Programmes" description="Mentorship programmes run by verified organisations. You apply, and if you get a place the organisation matches you with one of its mentors.">
      <Message result={result} />
      <form aria-label="Search programmes" onSubmit={onSubmit} className="grid gap-3 sm:grid-cols-2" noValidate>
        <div className="space-y-1">
          <label htmlFor="programme_q" className="text-sm font-medium">
            Words in the title or summary
          </label>
          <input id="programme_q" name="programme_q" className={input} maxLength={100} />
        </div>
        <label className="flex min-h-11 items-center gap-2 self-end text-sm">
          <input type="checkbox" name="programme_open" value="1" className="h-5 w-5" />
          Only programmes taking applications now
        </label>
        <Button type="submit" variant="outline" className="min-h-11 sm:col-span-2 sm:w-fit" disabled={pending}>
          Show programmes
        </Button>
      </form>
      {rows.length === 0 ? (
        <p className="mt-4 text-sm">No programmes found.</p>
      ) : (
        <ul className="mt-4 space-y-3">
          {rows.map((p) => (
            <li key={p.id}>
              <article aria-label={p.title} className="space-y-1 rounded-lg border p-4 text-sm">
                <p className="font-medium">{p.title}</p>
                <p>
                  {p.organisation.name} · {PROGRAMME_STATUS_LABEL[p.status]}
                  {p.places_left !== null && <> · {p.places_left === 0 ? "No places left" : `${p.places_left} places left`}</>}
                </p>
                <p className="text-muted-foreground">{p.summary}</p>
                <p className="text-muted-foreground">{programmeDates(p)}</p>
                <Link href={`/app/mentorship/programmes/${p.id}`} className="inline-flex min-h-11 items-center text-primary underline underline-offset-2">
                  See {p.title}
                </Link>
              </article>
            </li>
          ))}
        </ul>
      )}
    </Section>
  );
}

/** The programme page for a mentee, with the application form while it takes applications (P3, P4). */
export function ProgrammeView({ initial }: { initial: ProgrammeDetail }) {
  const { result, pending, errors, run } = useRun();
  const [p, setP] = useState(initial);
  function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const f = new FormData(event.currentTarget);
    void run(async () => {
      const mine = (
        await api.post<{ data: MyProgrammeApplication }>(`/mentorship/programmes/${p.id}/applications`, {
          statement: String(f.get("programme_statement") ?? "").trim(),
          eligibility_confirmed: f.get("programme_eligible") === "1",
          share_talent_profile: f.get("programme_share") === "1",
        })
      ).data;
      setP({ ...p, your_application: mine });
      return mine.status === "accepted"
        ? `You have a place. Confirm it under "My programmes" by ${shortDate(mine.confirm_by)}.`
        : "Application sent. The organisation will accept or decline it, and YTP will tell you.";
    });
  }
  return (
    <div className="space-y-6">
      <Section id="programme" title={p.title} description={`${p.organisation.name ?? "An organisation"} · ${PROGRAMME_STATUS_LABEL[p.status]}`}>
        <div className="space-y-3 text-sm">
          <p>{p.summary}</p>
          <p className="whitespace-pre-line">{p.description}</p>
          {p.objectives && <p className="whitespace-pre-line">Objectives: {p.objectives}</p>}
          <p>{programmeDates(p)}</p>
          {p.topics.length > 0 && <p className="text-muted-foreground">{p.topics.join(", ")}</p>}
          {(p.supporters ?? []).length > 0 && (
            <div>
              <p className="font-medium">Supported by</p>
              <ul className="list-disc pl-5">
                {(p.supporters ?? []).map((s, i) => (
                  <li key={`${s.name}-${i}`} className="break-words">
                    {s.name ?? "An organisation"}
                    {s.sponsored_places ? ` (sponsors ${s.sponsored_places} places)` : ""}
                    {s.statement ? `: ${s.statement}` : ""}
                  </li>
                ))}
              </ul>
            </div>
          )}
          {p.transparency && <p className="text-muted-foreground">{p.transparency}</p>}
          <p>{p.admission === "first_come" ? `Places are given in the order people apply${p.places_left !== null ? ` (${p.places_left} left)` : ""}.` : "The organisation reviews each application."}</p>
          {p.eligibility.length > 0 && (
            <div>
              <p className="font-medium">Who can apply</p>
              <ul className="list-disc pl-5">
                {p.eligibility.map((e) => (
                  <li key={e}>{e}</li>
                ))}
              </ul>
            </div>
          )}
          <p className="text-xs text-muted-foreground">
            The organisation sees what you write here, and your YTP profile only if you choose to share it. If you are matched, the mentorship is online only, and the
            organisation sees how it is going in numbers, never your messages or notes.
          </p>
        </div>
      </Section>
      <Section id="apply" title="Apply" description="Applying is free. You can have up to 3 programme applications waiting at once.">
        <Message result={result} />
        {p.your_application ? (
          <p className="text-sm">
            Your application: {myProgrammeLabel(p.your_application)}.{" "}
            <Link href="/app/mentorship#my-programmes" className="text-primary underline underline-offset-2">
              See My programmes
            </Link>
          </p>
        ) : p.status !== "applications_open" ? (
          <p className="text-sm">This programme is not taking applications now.</p>
        ) : (
          <form aria-label={`Application to ${p.title}`} onSubmit={onSubmit} className="space-y-3" noValidate>
            <div className="space-y-1">
              <label htmlFor="programme_statement" className="text-sm font-medium">
                Why you want to take part, and what you hope to achieve
              </label>
              <textarea id="programme_statement" name="programme_statement" rows={5} maxLength={2000} className={field} />
              {errors?.field("statement") && <p className="text-sm text-destructive">{errors.field("statement")}</p>}
            </div>
            <label className="flex min-h-11 items-center gap-2 text-sm">
              <input type="checkbox" name="programme_eligible" value="1" className="h-5 w-5" />I meet the requirements under &quot;Who can apply&quot;
            </label>
            {p.has_talent_profile && (
              <label className="flex min-h-11 items-center gap-2 text-sm">
                <input type="checkbox" name="programme_share" value="1" className="h-5 w-5" />
                Share my YTP profile with the organisation (you can see each time they open it)
              </label>
            )}
            <Button type="submit" className="min-h-11" disabled={pending}>
              Send application
            </Button>
          </form>
        )}
      </Section>
      <ReportButton targetType="programme" targetId={p.id} what="this programme" />
    </div>
  );
}

/** The person's programme applications and places (P5): confirm, withdraw or leave. */
export function MyProgrammes({ initial }: { initial: MyProgrammeApplication[] }) {
  const { result, pending, run } = useRun();
  const [rows, setRows] = useState(initial);
  function act(a: MyProgrammeApplication, action: "confirm" | "withdraw" | "leave") {
    void run(async () => {
      const updated = (await api.post<{ data: MyProgrammeApplication }>(`/mentorship/programme-applications/${a.id}/${action}`)).data;
      setRows((r) => r.map((x) => (x.id === a.id ? updated : x)));
      return action === "confirm"
        ? "Place confirmed. The organisation will match you with a mentor, and YTP will tell you who."
        : action === "withdraw"
          ? "Application withdrawn."
          : "You have left the programme.";
    });
  }
  if (rows.length === 0) return null;
  return (
    <Section id="my-programmes" title="My programmes" description="Programmes you applied to. Confirm a place within 7 days of being offered it, or it goes to someone else.">
      <Message result={result} />
      <ul className="space-y-3">
        {rows.map((a) => {
          const title = a.programme?.title ?? "A programme";
          const waiting = a.status === "submitted" || a.status === "accepted";
          const taking = a.participation && ["waiting_for_mentor", "offered", "matched"].includes(a.participation.status);
          return (
            <li key={a.id}>
              <article aria-label={`Application to ${title}`} className="space-y-2 rounded-lg border p-4 text-sm">
                <p>
                  <span className="font-medium">{title}</span>
                  {a.programme?.organisation && <> · {a.programme.organisation}</>} · {myProgrammeLabel(a)}
                </p>
                {a.programme && (
                  <p className="text-muted-foreground">
                    Runs {calendarDate(a.programme.starts_on)} to {calendarDate(a.programme.ends_on)}
                  </p>
                )}
                {a.decision_message && <p>Their message: {a.decision_message}</p>}
                {a.participation?.removal_reason && <p>Their reason: {a.participation.removal_reason}</p>}
                {a.status === "accepted" && a.confirm_by && <p>Confirm by {shortDate(a.confirm_by)}.</p>}
                {a.participation?.mentorship_id && (
                  <Link href={`/app/mentorship/m/${a.participation.mentorship_id}`} className="inline-flex min-h-11 items-center text-primary underline underline-offset-2">
                    Open your programme mentorship
                  </Link>
                )}
                {a.announcements && a.announcements.length > 0 && (
                  <div className="space-y-2">
                    <h3 className="font-medium">Announcements in {title}</h3>
                    <AnnouncementList items={a.announcements} empty="" from={a.programme?.organisation} />
                  </div>
                )}
                <div className="flex flex-wrap gap-2">
                  {a.status === "accepted" && (
                    <Button type="button" className="min-h-11" disabled={pending} onClick={() => act(a, "confirm")}>
                      Confirm my place in {title}
                    </Button>
                  )}
                  {waiting && (
                    <Button type="button" variant="outline" className="min-h-11" disabled={pending} onClick={() => act(a, "withdraw")}>
                      Withdraw application to {title}
                    </Button>
                  )}
                  {taking && (
                    <Button type="button" variant="outline" className="min-h-11" disabled={pending} onClick={() => act(a, "leave")}>
                      Leave {title}
                    </Button>
                  )}
                </div>
              </article>
            </li>
          );
        })}
      </ul>
    </Section>
  );
}

/* Mentors --------------------------------------------------------------------------------------- */

/** Programme invitations and participants offered to the mentor (P5, P6). */
export function MentorProgrammes({ initial, timeZone = "Africa/Lusaka" }: { initial: { invitations: ProgrammeInvitation[]; offers: ProgrammeOffer[] }; timeZone?: string }) {
  const { result, pending, run } = useRun();
  const [data, setData] = useState(initial);
  function answer(id: string, a: "accept" | "decline" | "leave") {
    void run(async () => {
      setData((await api.post<{ data: typeof initial }>(`/mentorship/programme-invitations/${id}/${a}`)).data);
      return a === "accept" ? "You are now a mentor in the programme." : a === "decline" ? "Invitation declined." : "You have left the programme. Its coordinators will find your participants a new mentor.";
    });
  }
  function offer(id: string, a: "accept" | "decline") {
    void run(async () => {
      if (a === "accept") {
        await api.post(`/mentorship/programme-offers/${id}/accept`);
        setData((await api.get<{ data: typeof initial }>("/mentorship/programme-mentoring")).data);
        return "Accepted. The programme mentorship has started; you will find it with your mentees.";
      }
      setData((await api.post<{ data: typeof initial }>(`/mentorship/programme-offers/${id}/decline`)).data);
      return "Declined. The programme's coordinators will find another mentor.";
    });
  }
  if (data.invitations.length === 0 && data.offers.length === 0) return null;
  return (
    <Section id="mentor-programmes" title="Programmes" description="Programmes you mentor in, and participants offered to you. You decide each time; your capacity applies.">
      <Message result={result} />
      {data.offers.length > 0 && (
        <ul className="mb-4 space-y-3">
          {data.offers.map((o) => (
            <li key={o.id}>
              <article aria-label={`Participant offered: ${o.mentee ?? "someone"}`} className="space-y-2 rounded-lg border p-4 text-sm">
                <p>
                  <span className="font-medium">{o.mentee}</span> · {o.programme.title} by {o.programme.organisation}
                  {o.offer_expires_at && <> · answer by {shortDate(o.offer_expires_at)}</>}
                </p>
                {o.statement && <p className="whitespace-pre-line">{o.statement}</p>}
                <div className="flex flex-wrap gap-2">
                  <Button type="button" className="min-h-11" disabled={pending} onClick={() => offer(o.id, "accept")}>
                    Mentor {o.mentee}
                  </Button>
                  <Button type="button" variant="outline" className="min-h-11" disabled={pending} onClick={() => offer(o.id, "decline")}>
                    Decline {o.mentee}
                  </Button>
                </div>
              </article>
            </li>
          ))}
        </ul>
      )}
      <ul className="space-y-3">
        {data.invitations.map((i) => (
          <li key={i.id}>
            <article aria-label={`Programme ${i.programme.title}`} className="space-y-2 rounded-lg border p-4 text-sm">
              <p>
                <span className="font-medium">{i.programme.title}</span> by {i.programme.organisation} · {i.status === "invited" ? "Invitation" : "You mentor in it"}
              </p>
              <p className="text-muted-foreground">
                {i.programme.summary} Runs {calendarDate(i.programme.starts_on)} to {calendarDate(i.programme.ends_on)}
                {i.programme.per_mentor_limit ? `, at most ${i.programme.per_mentor_limit} participants each` : ""}.
              </p>
              <div className="flex flex-wrap gap-2">
                {i.status === "invited" ? (
                  <>
                    <Button type="button" className="min-h-11" disabled={pending} onClick={() => answer(i.id, "accept")}>
                      Accept invitation to {i.programme.title}
                    </Button>
                    <Button type="button" variant="outline" className="min-h-11" disabled={pending} onClick={() => answer(i.id, "decline")}>
                      Decline invitation to {i.programme.title}
                    </Button>
                  </>
                ) : (
                  <Button type="button" variant="outline" className="min-h-11" disabled={pending} onClick={() => answer(i.id, "leave")}>
                    Leave {i.programme.title}
                  </Button>
                )}
              </div>
              {i.announcements && i.announcements.length > 0 && (
                <div className="space-y-2">
                  <h3 className="font-medium">Announcements in {i.programme.title}</h3>
                  <AnnouncementList items={i.announcements} empty="" from={i.programme.organisation} />
                </div>
              )}
              {i.status === "active" && i.programme.status === "active" && <MentorProgrammeSessions programmeId={i.programme.id} title={i.programme.title} timeZone={timeZone} />}
            </article>
          </li>
        ))}
      </ul>
    </Section>
  );
}
