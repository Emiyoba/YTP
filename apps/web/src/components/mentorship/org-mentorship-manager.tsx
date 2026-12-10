"use client";

import { useState, type FormEvent, type ReactNode } from "react";

import { Field, FormMessage } from "@/components/forms/form-parts";
import { Button } from "@/components/ui/button";
import { ApiError, api, describeError } from "@/lib/api-client";
import {
  AFFILIATION_STATUS_LABEL,
  KEY_HELP,
  MODE_LABEL,
  type MentorshipMode,
  type NamedRef,
  type OrgAffiliation,
  type OrgKey,
  type OrgMemberKeys,
  type OrgMentorshipState,
  type OrgPreview,
  type Topic,
} from "@/lib/mentorship";

const textarea = "w-full rounded-md border bg-background px-3 py-2 text-sm";
type Result = { tone: "success" | "error"; text: string } | null;

function Section({ id, title, description, children }: { id: string; title: string; description: ReactNode; children: ReactNode }) {
  return (
    <section aria-labelledby={`${id}-heading`} className="rounded-xl border bg-card p-5 sm:p-6">
      <h2 id={`${id}-heading`} className="text-lg font-semibold text-brand-navy">
        {title}
      </h2>
      <p className="mt-1 text-sm text-muted-foreground">{description}</p>
      <div className="mt-5">{children}</div>
    </section>
  );
}

function useAction() {
  const [errors, setErrors] = useState<ApiError | null>(null);
  const [result, setResult] = useState<Result>(null);
  const [pending, setPending] = useState(false);
  async function run(action: () => Promise<string>) {
    setPending(true);
    setErrors(null);
    setResult(null);
    try {
      setResult({ tone: "success", text: await action() });
    } catch (e) {
      if (e instanceof ApiError && e.status === 422) {
        setErrors(e);
        const first = ["profile", "mode", "email", "limit", "keys"].map((f) => e.field(f)).find(Boolean);
        setResult({ tone: "error", text: first ?? "Please check the highlighted fields." });
      } else setResult({ tone: "error", text: describeError(e) });
    } finally {
      setPending(false);
    }
  }
  return { errors, result, pending, run };
}

type Props = {
  initial: OrgMentorshipState;
  members: OrgMemberKeys[];
  keyLabels: { key: OrgKey; label: string }[];
  affiliations: OrgAffiliation[] | null;
  topics: Topic[];
  languages: NamedRef[];
};

/** An organisation's mentorship (M7.3 §4.4, D-151). The API checks every key; the screen only hides what cannot be used. */
export function OrgMentorshipManager({ initial, members, keyLabels, affiliations, topics, languages }: Props) {
  const [state, setState] = useState(initial);
  const base = `/employer/organisations/${state.organisation.id}/mentorship`;
  const isAdmin = state.your_keys.includes("mentorship.admin");

  return (
    <div className="space-y-6">
      <ModeSection state={state} base={base} isAdmin={isAdmin} onChange={setState} />
      <PermissionsSection members={members} keyLabels={keyLabels} base={base} canEdit={isAdmin || state.you_are_owner} />
      {isAdmin && <ProfileSection state={state} base={base} topics={topics} languages={languages} onChange={setState} />}
      {state.profile && <PreviewSection base={base} />}
      {state.organisation.mode === "offers" && affiliations !== null && <AffiliationsSection base={base} initial={affiliations} blocked={state.blocked_reason} />}
      {state.organisation.mode === "offers" && affiliations === null && (
        <p className="text-sm text-muted-foreground">Affiliated mentors are managed by members with the Mentor coordinator permission.</p>
      )}
    </div>
  );
}

function ModeSection({ state, base, isAdmin, onChange }: { state: OrgMentorshipState; base: string; isAdmin: boolean; onChange: (s: OrgMentorshipState) => void }) {
  const { result, pending, run } = useAction();
  const [mode, setMode] = useState<MentorshipMode>(state.organisation.mode);

  function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    void run(async () => {
      onChange((await api.put<{ data: OrgMentorshipState }>(`${base}/mode`, { mode })).data);
      return "Saved.";
    });
  }

  return (
    <Section
      id="mode"
      title="Taking part in mentorship"
      description={
        state.visible
          ? "Your mentorship profile is published. Mentees will be able to find it when mentor discovery opens."
          : (state.blocked_reason ?? "Your mentorship profile is not published.")
      }
    >
      {isAdmin ? (
        <form aria-label="Mentorship mode" onSubmit={onSubmit} className="space-y-4" noValidate>
          {result && <FormMessage tone={result.tone}>{result.text}</FormMessage>}
          <fieldset className="space-y-2">
            <legend className="text-sm font-medium">How does your organisation take part?</legend>
            {(Object.keys(MODE_LABEL) as MentorshipMode[]).map((m) => (
              <label key={m} className="flex items-start gap-3 text-sm">
                <input type="radio" name="mode" value={m} className="mt-0.5 size-4" checked={mode === m} onChange={() => setMode(m)} />
                <span>{MODE_LABEL[m]}</span>
              </label>
            ))}
          </fieldset>
          <Button type="submit" className="min-h-11" disabled={pending || mode === state.organisation.mode}>
            {pending ? "Saving…" : "Save choice"}
          </Button>
        </form>
      ) : (
        <p className="text-sm">
          {MODE_LABEL[state.organisation.mode]}. A member with the Mentorship administrator permission can change this.
        </p>
      )}
    </Section>
  );
}

function PermissionsSection({ members, keyLabels, base, canEdit }: { members: OrgMemberKeys[]; keyLabels: { key: OrgKey; label: string }[]; base: string; canEdit: boolean }) {
  return (
    <Section
      id="permissions"
      title="Mentorship permissions"
      description="Separate from the owner and recruiter roles: no member has a mentorship permission until it is given. Owners give the Mentorship administrator permission; administrators give the others."
    >
      <ul className="space-y-4">
        {members.map((m) => (
          <li key={m.member_id}>
            <MemberKeysForm member={m} keyLabels={keyLabels} base={base} canEdit={canEdit} />
          </li>
        ))}
      </ul>
    </Section>
  );
}

function MemberKeysForm({ member, keyLabels, base, canEdit }: { member: OrgMemberKeys; keyLabels: { key: OrgKey; label: string }[]; base: string; canEdit: boolean }) {
  const { result, pending, run } = useAction();
  const [keys, setKeys] = useState<OrgKey[]>(member.keys);

  function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    void run(async () => {
      const res = await api.put<{ data: { keys: OrgKey[] } }>(`${base}/permissions/${member.member_id}`, { keys });
      setKeys(res.data.keys);
      return "Permissions saved.";
    });
  }

  return (
    <form aria-label={`Mentorship permissions of ${member.name}`} onSubmit={onSubmit} className="space-y-3 rounded-lg border p-4" noValidate>
      <p className="text-sm font-medium">
        {member.name} <span className="font-normal text-muted-foreground">({member.role === "owner" ? "owner" : "recruiter"})</span>
      </p>
      {result && <FormMessage tone={result.tone}>{result.text}</FormMessage>}
      <fieldset className="space-y-2" disabled={!canEdit}>
        <legend className="sr-only">Permissions of {member.name}</legend>
        {keyLabels.map(({ key, label }) => (
          <label key={key} className="flex items-start gap-3 text-sm">
            <input type="checkbox" className="mt-0.5 size-4" checked={keys.includes(key)} onChange={() => setKeys((k) => (k.includes(key) ? k.filter((x) => x !== key) : [...k, key]))} />
            <span>
              <span className="font-medium">{label}</span>
              <span className="block text-muted-foreground">{KEY_HELP[key]}</span>
            </span>
          </label>
        ))}
      </fieldset>
      {canEdit && (
        <Button type="submit" variant="outline" className="min-h-11" disabled={pending}>
          {pending ? "Saving…" : `Save permissions of ${member.name}`}
        </Button>
      )}
    </form>
  );
}

function ProfileSection({ state, base, topics, languages, onChange }: { state: OrgMentorshipState; base: string; topics: Topic[]; languages: NamedRef[]; onChange: (s: OrgMentorshipState) => void }) {
  const { errors, result, pending, run } = useAction();
  const p = state.profile;
  const [chosenTopics, setTopics] = useState<string[]>(p?.topics.map((t) => t.id) ?? []);
  const [chosenLanguages, setLanguages] = useState<string[]>(p?.languages.map((l) => l.id) ?? []);
  const toggle = (set: (f: (x: string[]) => string[]) => void) => (id: string) => set((x) => (x.includes(id) ? x.filter((y) => y !== id) : [...x, id]));

  function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    void run(async () => {
      onChange((await api.put<{ data: OrgMentorshipState }>(`${base}/profile`, { summary: form.get("org_summary") || null, how_we_mentor: form.get("how_we_mentor") || null, topics: chosenTopics, languages: chosenLanguages })).data);
      return "Mentorship profile saved.";
    });
  }

  function move(action: "publish" | "unpublish", done: string) {
    void run(async () => {
      onChange((await api.post<{ data: OrgMentorshipState }>(`${base}/profile/${action}`)).data);
      return done;
    });
  }

  return (
    <Section id="org-profile" title="Mentorship profile" description="What your organisation offers. Do not include phone numbers or addresses: mentees contact you through YTP.">
      <form aria-label="Organisation mentorship profile" onSubmit={onSubmit} className="space-y-4" noValidate>
        {result && <FormMessage tone={result.tone}>{result.text}</FormMessage>}
        <p className="text-sm">
          Status: <span className="font-medium">{p ? (p.status === "published" ? "Published" : p.status === "hidden" ? "Hidden by YTP while under review" : "Draft") : "Not started"}</span>
        </p>
        {state.missing.length > 0 && <p className="text-sm">Before publishing, add: {state.missing.join(", ")}.</p>}
        <div className="space-y-1.5">
          <label htmlFor="org_summary" className="text-sm font-medium">
            Summary
          </label>
          <textarea id="org_summary" name="org_summary" rows={4} maxLength={2000} defaultValue={p?.summary ?? ""} className={textarea} />
          {errors?.field("summary") && <p className="text-sm text-destructive">{errors.field("summary")}</p>}
        </div>
        <div className="space-y-1.5">
          <label htmlFor="how_we_mentor" className="text-sm font-medium">
            How you mentor
          </label>
          <textarea id="how_we_mentor" name="how_we_mentor" rows={3} maxLength={1000} defaultValue={p?.how_we_mentor ?? ""} className={textarea} />
        </div>
        <Checks legend="Topics you offer" items={topics} chosen={chosenTopics} onToggle={toggle(setTopics)} error={errors?.field("topics")} />
        <Checks legend="Languages you mentor in" items={languages} chosen={chosenLanguages} onToggle={toggle(setLanguages)} error={errors?.field("languages")} />
        <div className="flex flex-wrap gap-3">
          <Button type="submit" className="min-h-11" disabled={pending}>
            {pending ? "Saving…" : "Save mentorship profile"}
          </Button>
          {p?.status === "draft" && (
            <Button type="button" variant="outline" className="min-h-11" disabled={pending} onClick={() => move("publish", "Mentorship profile published.")}>
              Publish mentorship profile
            </Button>
          )}
          {p?.status === "published" && (
            <Button type="button" variant="outline" className="min-h-11" disabled={pending} onClick={() => move("unpublish", "Mentorship profile unpublished.")}>
              Unpublish
            </Button>
          )}
        </div>
      </form>
    </Section>
  );
}

function Checks({ legend, items, chosen, onToggle, error }: { legend: string; items: NamedRef[]; chosen: string[]; onToggle: (id: string) => void; error?: string }) {
  return (
    <fieldset className="space-y-2">
      <legend className="text-sm font-medium">{legend}</legend>
      <div className="grid max-h-56 gap-2 overflow-y-auto rounded-md border p-3 sm:grid-cols-2">
        {items.map((item) => (
          <label key={item.id} className="flex items-center gap-2 text-sm">
            <input type="checkbox" className="size-4" checked={chosen.includes(item.id)} onChange={() => onToggle(item.id)} />
            <span>{item.name}</span>
          </label>
        ))}
      </div>
      {error && <p className="text-sm text-destructive">{error}</p>}
    </fieldset>
  );
}

function PreviewSection({ base }: { base: string }) {
  const [preview, setPreview] = useState<OrgPreview | null>(null);
  const [error, setError] = useState<string | null>(null);
  async function load() {
    setError(null);
    try {
      setPreview((await api.get<{ data: OrgPreview }>(`${base}/profile/preview`)).data);
    } catch (e) {
      setError(describeError(e));
    }
  }
  return (
    <Section id="org-preview" title="Preview" description="How signed-in YTP users will see your mentorship profile once discovery opens. Only mentors who chose to show your organisation are listed.">
      <Button type="button" variant="outline" className="min-h-11" onClick={() => void load()}>
        {preview ? "Refresh preview" : "Show preview"}
      </Button>
      {error && (
        <div className="mt-4">
          <FormMessage tone="error">{error}</FormMessage>
        </div>
      )}
      {preview && (
        <article aria-label="Organisation profile preview" className="mt-4 space-y-2 rounded-lg border p-4 text-sm">
          <h3 className="text-base font-semibold">{preview.name}</h3>
          {!preview.visible && <p className="text-muted-foreground">Not visible to others yet.</p>}
          {preview.summary && <p className="whitespace-pre-line">{preview.summary}</p>}
          {preview.topics.length > 0 && <p>Topics: {preview.topics.join(", ")}</p>}
          {preview.languages.length > 0 && <p>Languages: {preview.languages.join(", ")}</p>}
          <div>
            <p className="font-medium">Our mentors</p>
            {preview.mentors.length === 0 ? (
              <p className="text-muted-foreground">No mentors shown yet.</p>
            ) : (
              <ul className="list-disc pl-5">
                {preview.mentors.map((m) => (
                  <li key={m.name}>
                    {m.name}
                    {m.headline ? ` — ${m.headline}` : ""}
                  </li>
                ))}
              </ul>
            )}
          </div>
        </article>
      )}
    </Section>
  );
}

function AffiliationsSection({ base, initial, blocked }: { base: string; initial: OrgAffiliation[]; blocked: string | null }) {
  const { errors, result, pending, run } = useAction();
  const [rows, setRows] = useState(initial);

  async function reload() {
    setRows((await api.get<{ data: OrgAffiliation[] }>(`${base}/affiliations`)).data);
  }

  function onInvite(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const formElement = event.currentTarget;
    const email = new FormData(formElement).get("mentor_email");
    void run(async () => {
      const res = await api.post<{ data: { message: string } }>(`${base}/affiliations`, { email });
      formElement.reset();
      await reload();
      return res.data.message;
    });
  }

  function act(id: string, action: "revoke" | "end", done: string) {
    void run(async () => {
      await api.post(`${base}/affiliations/${id}/${action}`);
      await reload();
      return done;
    });
  }

  return (
    <Section id="affiliations" title="Affiliated mentors" description="Mentors who agreed to mentor with your organisation. They do not become members and cannot see your postings or applicants.">
      {result && (
        <div className="mb-4">
          <FormMessage tone={result.tone}>{result.text}</FormMessage>
        </div>
      )}
      {blocked ? (
        <p className="text-sm">{blocked}</p>
      ) : (
        <form aria-label="Invite a mentor" onSubmit={onInvite} className="mb-5 flex flex-wrap items-end gap-2" noValidate>
          <Field id="mentor_email" label="Mentor's email address" type="email" inputClassName="h-11" className="min-w-0 flex-1" error={errors?.field("email")} />
          <Button type="submit" className="min-h-11" disabled={pending}>
            Send invitation
          </Button>
        </form>
      )}
      {rows.length === 0 ? (
        <p className="text-sm text-muted-foreground">No mentors invited yet.</p>
      ) : (
        <ul className="divide-y rounded-lg border text-sm">
          {rows.map((a) => (
            <li key={a.id} className="flex flex-wrap items-center justify-between gap-2 px-4 py-3">
              <span>
                <span className="font-medium">{a.mentor}</span> · {AFFILIATION_STATUS_LABEL[a.status]}
              </span>
              {a.status === "invited" && (
                <Button type="button" variant="outline" className="min-h-11" disabled={pending} aria-label={`Withdraw the invitation to ${a.mentor}`} onClick={() => act(a.id, "revoke", "Invitation withdrawn.")}>
                  Withdraw
                </Button>
              )}
              {a.status === "active" && (
                <Button type="button" variant="outline" className="min-h-11" disabled={pending} aria-label={`End the affiliation with ${a.mentor}`} onClick={() => act(a.id, "end", "Affiliation ended.")}>
                  End affiliation
                </Button>
              )}
            </li>
          ))}
        </ul>
      )}
    </Section>
  );
}
