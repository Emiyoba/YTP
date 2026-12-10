"use client";

import { useState, type FormEvent, type ReactNode } from "react";

import { Field, FormMessage } from "@/components/forms/form-parts";
import { Button } from "@/components/ui/button";
import { ApiError, api, describeError } from "@/lib/api-client";
import {
  EXPERIENCE_LABEL,
  STATUS_LABEL,
  WEEKDAYS,
  weekdayName,
  type AvailabilityRule,
  type ExperienceBand,
  type MentorPreview,
  type MentorProfileState,
  type NamedRef,
  type Topic,
} from "@/lib/mentorship";

const select = "h-11 w-full rounded-md border bg-background px-2 text-sm";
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

/** Run one request, keep field errors (422) and a result message. */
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
        setResult({ tone: "error", text: e.field("profile") ?? "Please check the highlighted fields." });
      } else setResult({ tone: "error", text: describeError(e) });
    } finally {
      setPending(false);
    }
  }

  return { errors, result, pending, run };
}

type Props = {
  initial: MentorProfileState;
  topics: Topic[];
  languages: NamedRef[];
  industries: NamedRef[];
};

/** The mentor's own profile (M7.2, M7_1_DESIGN §9.2). */
export function MentorProfileEditor({ initial, topics, languages, industries }: Props) {
  const [state, setState] = useState(initial);
  // Shown until the next page load, so the confirmation message stays visible after declaring.
  const [askDeclaration] = useState(!initial.adult_declared);

  async function save(body: Record<string, unknown>): Promise<void> {
    const res = await api.put<{ data: MentorProfileState }>("/mentorship/mentor-profile", body);
    setState(res.data);
  }

  return (
    <div className="mx-auto grid w-full max-w-3xl gap-6 px-4 py-10 sm:px-6">
      {askDeclaration && <AdultDeclaration declared={state.adult_declared} onDone={() => setState((s) => ({ ...s, adult_declared: true, missing: s.missing.filter((m) => m !== "the adult declaration") }))} />}
      <StatusPanel state={state} onChange={setState} />
      <AboutForm state={state} save={save} />
      <ExpertiseForm state={state} save={save} topics={topics} languages={languages} industries={industries} />
      <AvailabilityForm state={state} save={save} />
      {state.profile && <Preview />}
    </div>
  );
}

function AdultDeclaration({ declared, onDone }: { declared: boolean; onDone: () => void }) {
  const { errors, result, pending, run } = useAction();
  const [checked, setChecked] = useState(false);

  function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    void run(async () => {
      await api.post("/mentorship/adult-declaration", { confirm: checked });
      onDone();
      return "Thank you. Your confirmation has been recorded.";
    });
  }

  return (
    <Section
      id="declaration"
      title="Before you mentor"
      description="YTP mentorship is for adults and takes place online only. Sessions use online meeting links; never arrange to meet in person through YTP."
    >
      {declared ? (
        result && <FormMessage tone={result.tone}>{result.text}</FormMessage>
      ) : (
      <form aria-label="Adult declaration" onSubmit={onSubmit} className="space-y-4" noValidate>
        {result && <FormMessage tone={result.tone}>{result.text}</FormMessage>}
        <label className="flex items-start gap-3 text-sm">
          <input type="checkbox" className="mt-0.5 size-4" checked={checked} onChange={(e) => setChecked(e.target.checked)} />
          <span>I confirm that I am 18 or over.</span>
        </label>
        {errors?.field("confirm") && <p className="text-sm text-destructive">{errors.field("confirm")}</p>}
        <Button type="submit" className="min-h-11" disabled={pending}>
          {pending ? "Saving…" : "Confirm"}
        </Button>
      </form>
      )}
    </Section>
  );
}

function StatusPanel({ state, onChange }: { state: MentorProfileState; onChange: (s: MentorProfileState) => void }) {
  const { result, pending, run } = useAction();
  const profile = state.profile;

  function move(action: "publish" | "pause" | "archive", done: string) {
    void run(async () => {
      const res = await api.post<{ data: MentorProfileState }>(`/mentorship/mentor-profile/${action}`);
      onChange(res.data);
      return done;
    });
  }

  return (
    <Section
      id="status"
      title="Profile status"
      description={profile ? STATUS_LABEL[profile.status] : "You have not started your mentor profile yet. Fill in the sections below."}
    >
      {result && (
        <div className="mb-4">
          <FormMessage tone={result.tone}>{result.text}</FormMessage>
        </div>
      )}
      {profile?.paused_reason === "role_removed" && (
        <p className="mb-4 text-sm">Your profile was paused because your Mentor role was removed. Ask the YTP team if you think this is a mistake.</p>
      )}
      {state.missing.length > 0 ? (
        <div className="text-sm">
          <p className="font-medium">Before you can publish, add:</p>
          <ul className="mt-2 list-disc pl-5">
            {state.missing.map((m) => (
              <li key={m}>{m}</li>
            ))}
          </ul>
        </div>
      ) : (
        <p className="text-sm">Your profile has everything it needs.</p>
      )}
      <p className="mt-3 text-sm text-muted-foreground">
        Mentees cannot find mentors yet: searching for mentors and sending requests come in the next stage. Publishing now gets your profile ready.
      </p>
      {profile && (
        <div className="mt-4 flex flex-wrap gap-3">
          {(profile.status === "draft" || profile.status === "paused" || profile.status === "archived") && (
            <Button type="button" className="min-h-11" disabled={pending} onClick={() => move("publish", "Your profile is published.")}>
              Publish profile
            </Button>
          )}
          {profile.status === "published" && (
            <Button type="button" variant="outline" className="min-h-11" disabled={pending} onClick={() => move("pause", "Your profile is paused.")}>
              Pause profile
            </Button>
          )}
          {profile.status !== "archived" && profile.status !== "hidden" && (
            <Button type="button" variant="outline" className="min-h-11" disabled={pending} onClick={() => move("archive", "Your profile is archived.")}>
              Archive profile
            </Button>
          )}
        </div>
      )}
    </Section>
  );
}

function AboutForm({ state, save }: { state: MentorProfileState; save: (b: Record<string, unknown>) => Promise<void> }) {
  const { errors, result, pending, run } = useAction();
  const p = state.profile;

  function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    void run(async () => {
      await save({
        headline: form.get("headline") || null,
        bio: form.get("bio") || null,
        experience_band: (form.get("experience_band") as string) || null,
        max_active_mentees: Number(form.get("max_active_mentees")),
        accepting_mentees: form.get("accepting_mentees") === "on",
        discoverable: form.get("discoverable") === "on",
      });
      return "Your profile has been saved.";
    });
  }

  return (
    <Section id="about" title="About you as a mentor" description="What mentees will read about you. Do not include phone numbers, addresses or other contact details.">
      <form aria-label="About you as a mentor" onSubmit={onSubmit} className="space-y-4" noValidate>
        {result && <FormMessage tone={result.tone}>{result.text}</FormMessage>}
        <Field id="headline" label="Headline" inputClassName="h-11" maxLength={120} defaultValue={p?.headline ?? ""} error={errors?.field("headline")} hint="For example: Accountant helping graduates start in finance." />
        <div className="space-y-1.5">
          <label htmlFor="bio" className="text-sm font-medium">
            Your experience
          </label>
          <textarea id="bio" name="bio" rows={5} maxLength={2000} defaultValue={p?.bio ?? ""} className={textarea} aria-invalid={errors?.field("bio") ? true : undefined} aria-describedby={errors?.field("bio") ? "bio-error" : undefined} />
          {errors?.field("bio") && (
            <p id="bio-error" className="text-sm text-destructive">
              {errors.field("bio")}
            </p>
          )}
        </div>
        <div className="grid gap-4 sm:grid-cols-2">
          <div className="space-y-1.5">
            <label htmlFor="experience_band" className="text-sm font-medium">
              Years of experience
            </label>
            <select id="experience_band" name="experience_band" defaultValue={p?.experience_band ?? ""} className={select}>
              <option value="">Prefer not to say</option>
              {(Object.keys(EXPERIENCE_LABEL) as ExperienceBand[]).map((b) => (
                <option key={b} value={b}>
                  {EXPERIENCE_LABEL[b]}
                </option>
              ))}
            </select>
          </div>
          <Field id="max_active_mentees" label="Most mentees at once" type="number" min={1} max={20} inputClassName="h-11" defaultValue={p?.max_active_mentees ?? 3} error={errors?.field("max_active_mentees")} />
        </div>
        <label className="flex items-start gap-3 text-sm">
          <input type="checkbox" name="accepting_mentees" className="mt-0.5 size-4" defaultChecked={p?.accepting_mentees ?? true} />
          <span>I am accepting new mentees</span>
        </label>
        <label className="flex items-start gap-3 text-sm">
          <input type="checkbox" name="discoverable" className="mt-0.5 size-4" defaultChecked={p?.discoverable ?? false} />
          <span>Let signed-in YTP users find my published profile</span>
        </label>
        <Button type="submit" className="min-h-11" disabled={pending}>
          {pending ? "Saving…" : "Save profile"}
        </Button>
      </form>
    </Section>
  );
}

function CheckboxGroup({ legend, name, items, chosen, onToggle, error }: { legend: string; name: string; items: NamedRef[]; chosen: string[]; onToggle: (id: string) => void; error?: string }) {
  return (
    <fieldset className="space-y-2">
      <legend className="text-sm font-medium">{legend}</legend>
      <div className="grid max-h-56 gap-2 overflow-y-auto rounded-md border p-3 sm:grid-cols-2">
        {items.map((item) => (
          <label key={item.id} className="flex items-center gap-2 text-sm">
            <input type="checkbox" name={name} className="size-4" checked={chosen.includes(item.id)} onChange={() => onToggle(item.id)} />
            <span>{item.name}</span>
          </label>
        ))}
      </div>
      {error && <p className="text-sm text-destructive">{error}</p>}
    </fieldset>
  );
}

function ExpertiseForm({ state, save, topics, languages, industries }: { state: MentorProfileState; save: (b: Record<string, unknown>) => Promise<void> } & Omit<Props, "initial">) {
  const { errors, result, pending, run } = useAction();
  const p = state.profile;
  const [chosen, setChosen] = useState({
    topics: p?.topics.map((t) => t.id) ?? [],
    languages: p?.languages.map((l) => l.id) ?? [],
    industries: p?.industries.map((i) => i.id) ?? [],
  });
  const [skills, setSkills] = useState<NamedRef[]>(p?.skills ?? []);
  const [search, setSearch] = useState("");
  const [found, setFound] = useState<NamedRef[]>([]);
  const [searchError, setSearchError] = useState<string | null>(null);

  const toggle = (key: keyof typeof chosen) => (id: string) =>
    setChosen((c) => ({ ...c, [key]: c[key].includes(id) ? c[key].filter((x) => x !== id) : [...c[key], id] }));

  async function findSkills() {
    setSearchError(null);
    try {
      const res = await api.get<{ data: NamedRef[] }>(`/reference/skills?search=${encodeURIComponent(search)}&limit=10`);
      setFound(res.data.filter((s) => !skills.some((k) => k.id === s.id)));
    } catch (e) {
      setSearchError(e instanceof ApiError ? (e.field("search") ?? describeError(e)) : describeError(e));
    }
  }

  function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    void run(async () => {
      await save({ ...chosen, skills: skills.map((s) => s.id) });
      return "Your expertise has been saved.";
    });
  }

  return (
    <Section id="expertise" title="Expertise and topics" description="Choose up to 8 topics, 10 languages, 5 industries and 15 skills.">
      <form aria-label="Expertise and topics" onSubmit={onSubmit} className="space-y-5" noValidate>
        {result && <FormMessage tone={result.tone}>{result.text}</FormMessage>}
        <CheckboxGroup legend="Mentoring topics" name="topics" items={topics} chosen={chosen.topics} onToggle={toggle("topics")} error={errors?.field("topics")} />
        <CheckboxGroup legend="Languages you mentor in" name="languages" items={languages} chosen={chosen.languages} onToggle={toggle("languages")} error={errors?.field("languages")} />
        <CheckboxGroup legend="Industries you know" name="industries" items={industries} chosen={chosen.industries} onToggle={toggle("industries")} error={errors?.field("industries")} />
        <div className="space-y-2">
          <p className="text-sm font-medium">Skills</p>
          {skills.length > 0 && (
            <ul className="flex flex-wrap gap-2">
              {skills.map((s) => (
                <li key={s.id} className="flex items-center gap-1 rounded-full border pl-3 text-sm">
                  {s.name}
                  <Button type="button" variant="ghost" className="min-h-11 min-w-11" aria-label={`Remove skill ${s.name}`} onClick={() => setSkills((k) => k.filter((x) => x.id !== s.id))}>
                    ×
                  </Button>
                </li>
              ))}
            </ul>
          )}
          <div className="flex flex-wrap items-end gap-2">
            <Field id="skill_search" label="Find a skill" inputClassName="h-11" className="min-w-0 flex-1" value={search} onChange={(e) => setSearch(e.target.value)} error={searchError ?? errors?.field("skills")} />
            <Button type="button" variant="outline" className="min-h-11" onClick={() => void findSkills()} disabled={search.trim().length < 2}>
              Search skills
            </Button>
          </div>
          {found.length > 0 && (
            <ul className="flex flex-wrap gap-2">
              {found.map((s) => (
                <li key={s.id}>
                  <Button type="button" variant="outline" className="min-h-11" onClick={() => { setSkills((k) => [...k, s]); setFound((f) => f.filter((x) => x.id !== s.id)); }}>
                    Add {s.name}
                  </Button>
                </li>
              ))}
            </ul>
          )}
        </div>
        <Button type="submit" className="min-h-11" disabled={pending}>
          {pending ? "Saving…" : "Save expertise"}
        </Button>
      </form>
    </Section>
  );
}

function AvailabilityForm({ state, save }: { state: MentorProfileState; save: (b: Record<string, unknown>) => Promise<void> }) {
  const { errors, result, pending, run } = useAction();
  const [rules, setRules] = useState<AvailabilityRule[]>(state.profile?.availability ?? []);

  const update = (i: number, patch: Partial<AvailabilityRule>) => setRules((r) => r.map((x, j) => (j === i ? { ...x, ...patch } : x)));

  function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    void run(async () => {
      await save({ availability: rules });
      return "Your availability has been saved.";
    });
  }

  const ruleError = (i: number) => errors?.field(`availability.${i}.starts_at`) ?? errors?.field(`availability.${i}.ends_at`) ?? errors?.field(`availability.${i}.weekday`);

  return (
    <Section
      id="availability"
      title="Weekly availability"
      description={<>When you are usually free to mentor, in your time zone ({state.time_zone}). You can change your time zone in account settings. Mentees will book from these times in a later stage.</>}
    >
      <form aria-label="Weekly availability" onSubmit={onSubmit} className="space-y-4" noValidate>
        {result && <FormMessage tone={result.tone}>{result.text}</FormMessage>}
        {rules.length === 0 && <p className="text-sm">No weekly times yet.</p>}
        <ul className="space-y-3">
          {rules.map((rule, i) => (
            <li key={i} className="grid gap-2 rounded-md border p-3 sm:grid-cols-[1fr_1fr_1fr_auto] sm:items-end">
              <div className="space-y-1.5">
                <label htmlFor={`day-${i}`} className="text-sm font-medium">
                  Day {i + 1}
                </label>
                <select id={`day-${i}`} value={rule.weekday} onChange={(e) => update(i, { weekday: Number(e.target.value) })} className={select}>
                  {WEEKDAYS.map((d, n) => (
                    <option key={d} value={n + 1}>
                      {d}
                    </option>
                  ))}
                </select>
              </div>
              <Field id={`from-${i}`} label={`From (time ${i + 1})`} type="time" inputClassName="h-11" value={rule.starts_at} onChange={(e) => update(i, { starts_at: e.target.value })} />
              <Field id={`until-${i}`} label={`Until (time ${i + 1})`} type="time" inputClassName="h-11" value={rule.ends_at} onChange={(e) => update(i, { ends_at: e.target.value })} />
              <Button type="button" variant="outline" className="min-h-11" aria-label={`Remove ${weekdayName(rule.weekday)} ${rule.starts_at} to ${rule.ends_at}`} onClick={() => setRules((r) => r.filter((_, j) => j !== i))}>
                Remove
              </Button>
              {ruleError(i) && <p className="text-sm text-destructive sm:col-span-4">{ruleError(i)}</p>}
            </li>
          ))}
        </ul>
        {errors?.field("availability") && <p className="text-sm text-destructive">{errors.field("availability")}</p>}
        <div className="flex flex-wrap gap-3">
          <Button type="button" variant="outline" className="min-h-11" disabled={rules.length >= 14} onClick={() => setRules((r) => [...r, { weekday: 1, starts_at: "17:00", ends_at: "18:00" }])}>
            Add a weekly time
          </Button>
          <Button type="submit" className="min-h-11" disabled={pending}>
            {pending ? "Saving…" : "Save availability"}
          </Button>
        </div>
      </form>
    </Section>
  );
}

function Preview() {
  const [preview, setPreview] = useState<MentorPreview | null>(null);
  const [error, setError] = useState<string | null>(null);

  async function load() {
    setError(null);
    try {
      setPreview((await api.get<{ data: MentorPreview }>("/mentorship/mentor-profile/preview")).data);
    } catch (e) {
      setError(describeError(e));
    }
  }

  return (
    <Section id="preview" title="Preview" description="How signed-in YTP users will see your profile once discovery opens. Your email address, times and mentees are never shown.">
      <Button type="button" variant="outline" className="min-h-11" onClick={() => void load()}>
        {preview ? "Refresh preview" : "Show preview"}
      </Button>
      {error && (
        <div className="mt-4">
          <FormMessage tone="error">{error}</FormMessage>
        </div>
      )}
      {preview && (
        <article aria-label="Profile preview" className="mt-4 rounded-lg border p-4 text-sm">
          <h3 className="text-base font-semibold">{preview.display_name}</h3>
          {preview.headline && <p className="mt-1">{preview.headline}</p>}
          {preview.bio && <p className="mt-3 whitespace-pre-line text-muted-foreground">{preview.bio}</p>}
          <dl className="mt-3 grid gap-1">
            {preview.experience_band && (
              <div>
                <dt className="inline font-medium">Experience: </dt>
                <dd className="inline">{EXPERIENCE_LABEL[preview.experience_band]}</dd>
              </div>
            )}
            {preview.topics.length > 0 && (
              <div>
                <dt className="inline font-medium">Topics: </dt>
                <dd className="inline">{preview.topics.join(", ")}</dd>
              </div>
            )}
            {preview.languages.length > 0 && (
              <div>
                <dt className="inline font-medium">Languages: </dt>
                <dd className="inline">{preview.languages.join(", ")}</dd>
              </div>
            )}
            {preview.available_days.length > 0 && (
              <div>
                <dt className="inline font-medium">Usually available: </dt>
                <dd className="inline">{preview.available_days.map(weekdayName).join(", ")}</dd>
              </div>
            )}
            {preview.organisations.length > 0 && (
              <div>
                <dt className="inline font-medium">Mentors with: </dt>
                <dd className="inline">{preview.organisations.join(", ")}</dd>
              </div>
            )}
            <div>
              <dt className="inline font-medium">New mentees: </dt>
              <dd className="inline">{preview.accepting_mentees ? "Accepting" : "Not accepting"}</dd>
            </div>
          </dl>
        </article>
      )}
    </Section>
  );
}
