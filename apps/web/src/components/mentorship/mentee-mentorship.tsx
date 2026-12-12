"use client";

import Link from "next/link";
import { useState, type FormEvent, type ReactNode } from "react";

import { FormMessage } from "@/components/forms/form-parts";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { ApiError, api, describeError } from "@/lib/api-client";
import {
  AVAILABILITY_LABEL,
  EXPERIENCE_LABEL,
  MENTORSHIP_STATUS_LABEL,
  menteeRequestLabel,
  shortDate,
  openActionsLabel,
  shortDateTime,
  type BlockRow,
  type ExperienceBand,
  type MenteeRequestsPayload,
  type MentorCard,
  type MentorshipRow,
  type NamedRef,
  type OrgCard,
  type Page,
  type ProfileView,
  type Topic,
} from "@/lib/mentorship";

type Result = { tone: "success" | "error"; text: string } | null;
const select = "h-11 w-full rounded-md border bg-background px-3 text-sm";

export function Section({ id, title, description, children }: { id: string; title: string; description?: ReactNode; children: ReactNode }) {
  return (
    <section aria-labelledby={`${id}-heading`} className="rounded-xl border bg-card p-5 sm:p-6">
      <h2 id={`${id}-heading`} className="text-lg font-semibold text-brand-navy">
        {title}
      </h2>
      {description && <p className="mt-1 text-sm text-muted-foreground">{description}</p>}
      <div className="mt-5">{children}</div>
    </section>
  );
}

export function useAction() {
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
        const first = ["request", "adult_declaration", "topics", "objectives", "share_talent_profile", "mentor_profile_id", "confirm"].map((f) => e.field(f)).find(Boolean);
        setResult({ tone: "error", text: first ?? "Please check the highlighted fields." });
      } else setResult({ tone: "error", text: describeError(e) });
    } finally {
      setPending(false);
    }
  }
  return { result, pending, errors, run };
}

/** The one-time adult declaration, asked before discovery (K6, H17). */
export function MenteeDeclaration({ onDone }: { onDone: () => void }) {
  const { result, pending, errors, run } = useAction();
  const [checked, setChecked] = useState(false);
  function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    void run(async () => {
      await api.post("/mentorship/adult-declaration", { confirm: checked });
      onDone();
      return null;
    });
  }
  return (
    <Section
      id="declaration"
      title="Before you start"
      description="YTP mentorship is for adults and takes place online only. Sessions use online meeting links; never arrange to meet in person through YTP."
    >
      <form aria-label="Confirm your age" onSubmit={onSubmit} className="space-y-4" noValidate>
        {result && <FormMessage tone={result.tone}>{result.text}</FormMessage>}
        <label className="flex items-start gap-3 text-sm">
          <input type="checkbox" className="mt-0.5 size-4" checked={checked} onChange={(e) => setChecked(e.target.checked)} />
          <span>I confirm that I am 18 or over.</span>
        </label>
        {errors?.field("confirm") && <p className="text-sm text-destructive">{errors.field("confirm")}</p>}
        <Button type="submit" className="min-h-11" disabled={pending}>
          {pending ? "Saving…" : "Confirm and continue"}
        </Button>
      </form>
    </Section>
  );
}

type Props = {
  requests: MenteeRequestsPayload;
  mentorships: MentorshipRow[];
  views: ProfileView[];
  blocks: BlockRow[];
  topics: Topic[];
  languages: NamedRef[];
  industries: NamedRef[];
  /** M7.7a: programme discovery and the person's programmes, rendered after the declaration. */
  programmes?: ReactNode;
};

/** The mentee's mentorship page (M7.4 §4.5, D-156). The API checks every rule; the page only explains them. */
export function MenteeMentorship(props: Props) {
  const [declared, setDeclared] = useState(props.requests.adult_declared);
  if (!declared) return <MenteeDeclaration onDone={() => setDeclared(true)} />;
  return (
    <div className="space-y-6">
      <FindMentors topics={props.topics} languages={props.languages} industries={props.industries} />
      <FindOrganisations topics={props.topics} />
      {props.programmes}
      <MyRequests initial={props.requests} />
      <MyMentorships initial={props.mentorships} />
      <ProfileViews views={props.views} />
      <BlockedPeople initial={props.blocks} />
      <p className="text-sm">
        <Link href="/app/mentorship/moderation" className="inline-flex min-h-11 items-center text-primary underline underline-offset-2">
          Moderation notices
        </Link>{" "}
        · decisions YTP moderators made about your mentorship activity, if any.
      </p>
    </div>
  );
}

function FindMentors({ topics, languages, industries }: { topics: Topic[]; languages: NamedRef[]; industries: NamedRef[] }) {
  const { result, pending, run } = useAction();
  const [page, setPage] = useState<Page<MentorCard> | null>(null);
  const [filters, setFilters] = useState("");

  async function load(query: string, pageNo = 1) {
    const res = await api.get<Page<MentorCard>>(`/mentorship/mentors?${query}${query ? "&" : ""}page=${pageNo}`);
    setPage((before) => (pageNo > 1 && before ? { data: [...before.data, ...res.data], meta: res.meta } : res));
  }

  function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    const q = new URLSearchParams();
    for (const key of ["q", "topic", "language", "industry", "experience"]) {
      const value = String(form.get(`find_${key}`) ?? "").trim();
      if (value) q.set(key, value);
    }
    if (form.get("find_accepting")) q.set("accepting", "1");
    const query = q.toString();
    setFilters(query);
    void run(async () => {
      await load(query);
      return null;
    });
  }

  return (
    <Section id="find" title="Find a mentor" description="Mentors who chose to be found. Newest profiles first; there is no automatic matching.">
      <form aria-label="Search mentors" onSubmit={onSubmit} className="grid gap-3 sm:grid-cols-2" noValidate>
        <div className="space-y-1.5 sm:col-span-2">
          <label htmlFor="find_q" className="text-sm font-medium">
            Words to look for
          </label>
          <input id="find_q" name="find_q" className={select} placeholder="For example engineering, CV, leadership" />
        </div>
        <Choice id="find_topic" label="Mentoring topic" items={topics} />
        <Choice id="find_language" label="Language" items={languages} />
        <Choice id="find_industry" label="Industry" items={industries} />
        <div className="space-y-1.5">
          <label htmlFor="find_experience" className="text-sm font-medium">
            Mentor&apos;s experience
          </label>
          <select id="find_experience" name="find_experience" className={select}>
            <option value="">Any</option>
            {(Object.keys(EXPERIENCE_LABEL) as ExperienceBand[]).map((band) => (
              <option key={band} value={band}>
                {EXPERIENCE_LABEL[band]}
              </option>
            ))}
          </select>
        </div>
        <label className="flex min-h-11 items-center gap-3 text-sm sm:col-span-2">
          <input type="checkbox" name="find_accepting" className="size-4" />
          Only mentors accepting requests
        </label>
        <Button type="submit" className="min-h-11 sm:col-span-2" disabled={pending}>
          {pending ? "Searching…" : "Search"}
        </Button>
      </form>
      {result && (
        <div className="mt-4">
          <FormMessage tone={result.tone}>{result.text}</FormMessage>
        </div>
      )}
      {page && (
        <div className="mt-5 space-y-3">
          <p className="text-sm text-muted-foreground" aria-live="polite">
            {page.meta.total === 1 ? "1 mentor found." : `${page.meta.total} mentors found.`}
          </p>
          <ul className="space-y-3">
            {page.data.map((m) => (
              <li key={m.id}>
                <article aria-label={`Mentor ${m.display_name}`} className="rounded-lg border p-4 text-sm">
                  <p className="font-medium">{m.display_name}</p>
                  {m.headline && <p>{m.headline}</p>}
                  <p className="mt-1 text-muted-foreground">
                    {[m.topics.join(", "), m.languages.join(", "), m.experience_band ? EXPERIENCE_LABEL[m.experience_band] : null].filter(Boolean).join(" · ")}
                  </p>
                  {m.organisations.length > 0 && <p className="mt-1">Mentors with {m.organisations.join(", ")}</p>}
                  <p className="mt-1 font-medium">{AVAILABILITY_LABEL[m.availability]}</p>
                  <Link href={`/app/mentorship/mentors/${m.id}`} className="mt-2 inline-flex min-h-11 items-center text-primary underline underline-offset-2">
                    View {m.display_name}&apos;s profile
                  </Link>
                </article>
              </li>
            ))}
          </ul>
          {page.meta.current_page < page.meta.last_page && (
            <Button type="button" variant="outline" className="min-h-11" disabled={pending} onClick={() => void run(async () => (await load(filters, page.meta.current_page + 1), null))}>
              Show more mentors
            </Button>
          )}
        </div>
      )}
    </Section>
  );
}

function Choice({ id, label, items }: { id: string; label: string; items: NamedRef[] }) {
  return (
    <div className="space-y-1.5">
      <label htmlFor={id} className="text-sm font-medium">
        {label}
      </label>
      <select id={id} name={id} className={select}>
        <option value="">Any</option>
        {items.map((item) => (
          <option key={item.id} value={item.id}>
            {item.name}
          </option>
        ))}
      </select>
    </div>
  );
}

function FindOrganisations({ topics }: { topics: Topic[] }) {
  const { result, pending, run } = useAction();
  const [rows, setRows] = useState<OrgCard[] | null>(null);
  function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    const q = new URLSearchParams();
    for (const key of ["q", "topic", "mode"]) {
      const value = String(form.get(`org_${key}`) ?? "").trim();
      if (value) q.set(key, value);
    }
    void run(async () => {
      setRows((await api.get<Page<OrgCard>>(`/mentorship/organisations?${q.toString()}`)).data);
      return null;
    });
  }
  return (
    <Section id="organisations" title="Organisations" description="Verified organisations that offer or support mentorship. You can ask an organisation that offers mentorship to find you a mentor.">
      <form aria-label="Search organisations" onSubmit={onSubmit} className="grid gap-3 sm:grid-cols-2" noValidate>
        <div className="space-y-1.5 sm:col-span-2">
          <label htmlFor="org_q" className="text-sm font-medium">
            Organisation name
          </label>
          <input id="org_q" name="org_q" className={select} />
        </div>
        <Choice id="org_topic" label="Topic" items={topics} />
        <div className="space-y-1.5">
          <label htmlFor="org_mode" className="text-sm font-medium">
            Kind
          </label>
          <select id="org_mode" name="org_mode" className={select}>
            <option value="">Any</option>
            <option value="offers">Offers mentorship</option>
            <option value="supports">Supports mentorship</option>
          </select>
        </div>
        <Button type="submit" className="min-h-11 sm:col-span-2" disabled={pending}>
          Show organisations
        </Button>
      </form>
      {result && (
        <div className="mt-4">
          <FormMessage tone={result.tone}>{result.text}</FormMessage>
        </div>
      )}
      {rows &&
        (rows.length === 0 ? (
          <p className="mt-4 text-sm">No organisations found.</p>
        ) : (
          <ul className="mt-4 divide-y rounded-lg border text-sm">
            {rows.map((o) => (
              <li key={o.id} className="flex flex-wrap items-center justify-between gap-2 px-4 py-2">
                <span>
                  {o.name} · {o.mode === "offers" ? "Offers mentorship" : "Supports mentorship"}
                </span>
                <Link href={`/app/mentorship/organisations/${o.id}`} className="inline-flex min-h-11 items-center text-primary underline underline-offset-2">
                  View {o.name}
                </Link>
              </li>
            ))}
          </ul>
        ))}
    </Section>
  );
}

function MyRequests({ initial }: { initial: MenteeRequestsPayload }) {
  const { result, pending, run } = useAction();
  const [state, setState] = useState(initial);
  function withdraw(id: string) {
    void run(async () => {
      await api.post(`/mentorship/requests/${id}/withdraw`);
      setState(await api.get<MenteeRequestsPayload>("/mentorship/requests"));
      return "Request withdrawn.";
    });
  }
  const { limits } = state;
  return (
    <Section
      id="my-requests"
      title="My requests"
      description={`You can have ${limits.max_waiting} requests waiting at once (now ${limits.waiting}) and send ${limits.month_limit} a month (${limits.month_left} left this month). Requests expire after 7 days without an answer.`}
    >
      {result && (
        <div className="mb-4">
          <FormMessage tone={result.tone}>{result.text}</FormMessage>
        </div>
      )}
      {state.data.length === 0 ? (
        <p className="text-sm">You have not asked anyone yet.</p>
      ) : (
        <ul className="space-y-3">
          {state.data.map((r) => (
            <li key={r.id}>
              <article aria-label={`Request to ${r.to.name ?? "a mentor"}`} className="space-y-1 rounded-lg border p-4 text-sm">
                <p>
                  <span className="font-medium">{r.to.name}</span> · {menteeRequestLabel(r)}
                </p>
                <p className="text-muted-foreground">
                  Sent {shortDate(r.sent_at)} · {r.topics.join(", ")}
                </p>
                {r.decline_message && <p>Their message: {r.decline_message}</p>}
                {(r.status === "pending" || r.status === "offered") && (
                  <Button type="button" variant="outline" className="mt-2 min-h-11" disabled={pending} onClick={() => withdraw(r.id)}>
                    Withdraw this request
                  </Button>
                )}
              </article>
            </li>
          ))}
        </ul>
      )}
    </Section>
  );
}

export function MyMentorships({ initial, as = "mentee" }: { initial: MentorshipRow[]; as?: "mentee" | "mentor" }) {
  const { result, pending, run } = useAction();
  const [rows, setRows] = useState(initial);
  const reload = async () => setRows((await api.get<{ data: MentorshipRow[] }>(`/mentorship/mentorships?as=${as}`)).data);
  function end(m: MentorshipRow) {
    void run(async () => {
      await api.post(`/mentorship/mentorships/${m.id}/end`);
      await reload();
      return `Your mentorship with ${m.other} has ended.`;
    });
  }
  function block(m: MentorshipRow) {
    void run(async () => {
      await api.post("/mentorship/blocks", { from: "mentorship", id: m.id });
      await reload();
      return `You have blocked ${m.other}. They are not told.`;
    });
  }
  const open = rows.filter((m) => m.status === "active" || m.status === "paused");
  const past = rows.filter((m) => !(m.status === "active" || m.status === "paused"));
  return (
    <Section
      id={as === "mentor" ? "mentees" : "mentorships"}
      title={as === "mentor" ? "My mentees" : "My mentorships"}
      description="Open a mentorship for its agreement, goals, milestones and sessions. Either of you can end a mentorship at any time."
    >
      {result && (
        <div className="mb-4">
          <FormMessage tone={result.tone}>{result.text}</FormMessage>
        </div>
      )}
      {open.length === 0 ? (
        <p className="text-sm">No active mentorships.</p>
      ) : (
        <ul className="space-y-3">
          {open.map((m) => (
            <li key={m.id}>
              <article aria-label={`Mentorship with ${m.other}`} className="space-y-2 rounded-lg border p-4 text-sm">
                <p>
                  <span className="font-medium">{m.other}</span>
                  {m.programme ? <> · in the programme {m.programme.title}</> : m.organisation && <> · through {m.organisation}</>} · since {shortDate(m.started_at)}
                </p>
                {m.topics.length > 0 && <p className="text-muted-foreground">{m.topics.join(", ")}</p>}
                {m.status === "paused" && <p>Paused</p>}
                {m.next_session_at && <p>Next session: {shortDateTime(m.next_session_at)}</p>}
                {m.milestones_waiting > 0 && (
                  <p>
                    {m.milestones_waiting} {m.milestones_waiting === 1 ? "milestone is" : "milestones are"} waiting for the mentee to confirm
                  </p>
                )}
                {openActionsLabel(m.open_actions) && <p>{openActionsLabel(m.open_actions)}</p>}
                {m.unread_messages > 0 && (
                  <p>
                    <Badge>{m.unread_messages === 1 ? "1 unread message" : `${m.unread_messages} unread messages`}</Badge>
                  </p>
                )}
                <div className="flex flex-wrap gap-3">
                  <Link href={`/app/mentorship/m/${m.id}`} className="inline-flex min-h-11 items-center rounded-md bg-primary px-4 font-medium text-primary-foreground">
                    Open mentorship with {m.other}
                  </Link>
                  <Button type="button" variant="outline" className="min-h-11" disabled={pending} onClick={() => end(m)}>
                    End mentorship with {m.other}
                  </Button>
                  <Button type="button" variant="outline" className="min-h-11" disabled={pending} onClick={() => block(m)}>
                    Block {m.other}
                  </Button>
                </div>
              </article>
            </li>
          ))}
        </ul>
      )}
      {past.length > 0 && (
        <details className="mt-4 text-sm">
          <summary className="inline-flex min-h-11 cursor-pointer items-center">Earlier mentorships</summary>
          <ul className="mt-2 divide-y rounded-lg border">
            {past.map((m) => (
              <li key={m.id} className="px-4 py-2">
                {m.other} · {MENTORSHIP_STATUS_LABEL[m.status]} {shortDate(m.ended_at)}
              </li>
            ))}
          </ul>
        </details>
      )}
    </Section>
  );
}

function ProfileViews({ views }: { views: ProfileView[] }) {
  return (
    <Section id="views" title="Who opened your shared profile" description="When you share your YTP profile with a request or a programme application, each time a mentor or organisation opens it is listed here.">
      {views.length === 0 ? (
        <p className="text-sm">No one has opened a profile you shared.</p>
      ) : (
        <ul className="divide-y rounded-lg border text-sm">
          {views.map((v, i) => (
            <li key={`${v.request_id ?? v.programme_application_id}-${i}`} className="px-4 py-2">
              {v.by} · {shortDate(v.viewed_at)}
            </li>
          ))}
        </ul>
      )}
    </Section>
  );
}

function BlockedPeople({ initial }: { initial: BlockRow[] }) {
  const { result, pending, run } = useAction();
  const [rows, setRows] = useState(initial);
  function unblock(b: BlockRow) {
    void run(async () => {
      await api.delete(`/mentorship/blocks/${b.id}`);
      setRows((r) => r.filter((x) => x.id !== b.id));
      return `${b.name ?? "This person"} is no longer blocked.`;
    });
  }
  return (
    <Section id="blocks" title="Blocked people" description="People you blocked cannot find you, ask you or mentor you, and you will not see them. They are not told.">
      {result && (
        <div className="mb-4">
          <FormMessage tone={result.tone}>{result.text}</FormMessage>
        </div>
      )}
      {rows.length === 0 ? (
        <p className="text-sm">You have not blocked anyone.</p>
      ) : (
        <ul className="divide-y rounded-lg border text-sm">
          {rows.map((b) => (
            <li key={b.id} className="flex flex-wrap items-center justify-between gap-2 px-4 py-2">
              <span>{b.name ?? "Deleted account"}</span>
              <Button type="button" variant="outline" className="min-h-11" disabled={pending} onClick={() => unblock(b)}>
                Unblock {b.name ?? "this person"}
              </Button>
            </li>
          ))}
        </ul>
      )}
    </Section>
  );
}
