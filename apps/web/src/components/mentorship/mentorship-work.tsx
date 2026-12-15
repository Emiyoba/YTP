"use client";

import Link from "next/link";
import { useState, type FormEvent } from "react";

import { FormMessage } from "@/components/forms/form-parts";
import { Button } from "@/components/ui/button";
import { ApiError, api, describeError } from "@/lib/api-client";
import {
  FREQUENCY_LABEL,
  MENTORSHIP_STATUS_LABEL,
  MILESTONE_ACTION_LABEL,
  MILESTONE_STATUS_LABEL,
  MODULE_DISCLAIMER,
  SESSION_DURATIONS,
  fromLocalInput,
  sessionLabel,
  shortDate,
  calendarDate,
  zonedTime,
  type AgreementView,
  type Frequency,
  type FreeTime,
  type GoalView,
  type LibraryOptions,
  type MentorshipWork,
  type MilestoneAction,
  type MilestoneView,
  type MentorshipSummary,
  type MessageThread,
  type PrivateNote,
  type SessionRow,
  type TimelineItem,
} from "@/lib/mentorship";
import type { WorkTab } from "@/lib/mentorship-tabs";

import { Section } from "./mentee-mentorship";
import { MilestoneEvidence, SharedMaterials } from "./mentorship-library";
import { MentorshipMessages } from "./mentorship-messages";
import { AssignedModules } from "./mentorship-modules";
import { ReportButton } from "./report-button";
import {
  ActionItems,
  PrivateNotes,
  Reflections,
  Summary,
  Timeline,
} from "./mentorship-tools";

type Result = { tone: "success" | "error"; text: string } | null;
const FIELDS = [
  "mentorship",
  "agreement",
  "goals",
  "ground_rules",
  "frequency",
  "milestone",
  "comment",
  "goal",
  "title",
  "due_on",
  "starts_at",
  "duration_minutes",
  "session",
];
const input = "h-11 w-full rounded-md border bg-background px-3 text-sm";
const area = "w-full rounded-md border bg-background px-3 py-2 text-sm";

/** Runs one change and reports its result; field errors are kept for the form that caused them. */
export function useWork() {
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
        const first =
          FIELDS.map((f) => e.field(f)).find(Boolean) ??
          Object.keys(e.errors ?? {})
            .map((f) => e.field(f))
            .find(Boolean);
        setResult({
          tone: "error",
          text: first ?? "Please check the highlighted fields.",
        });
      } else setResult({ tone: "error", text: describeError(e) });
    } finally {
      setPending(false);
    }
  }
  return { result, pending, errors, run };
}

type Payload = { data: MentorshipWork; online_only_warning?: string | null };

/** One mentorship for its mentor and mentee (M7.5a and M7.5b, D-161): the agreement, goals and milestones, sessions, and the work between sessions. */
export function MentorshipWorkView({
  initial,
  timeZone,
  tools,
  tab = "overview",
}: {
  initial: MentorshipWork;
  timeZone: string;
  /** U6b (D-220): the tab shown; the page loads only that tab's data. */
  tab?: WorkTab;
  /** First data for the M7.5b sections, loaded by the server page (D-166). */
  tools: {
    privateNotes: PrivateNote[] | null;
    timeline: TimelineItem[] | null;
    summary: MentorshipSummary | null;
    /** M7.6a, M7.6b: what the mentor may still share or assign here (null for the mentee). */
    options?: LibraryOptions | null;
    /** M7.8b: the conversation (null if it could not be loaded). */
    messages?: MessageThread | null;
  };
}) {
  const [m, setM] = useState(initial);
  const [warning, setWarning] = useState<string | null>(null);
  const { result, pending, run } = useWork();
  const base = `/mentorship/mentorships/${m.id}`;
  const apply = (p: Payload) => {
    setM(p.data);
    setWarning(p.online_only_warning ?? null);
  };
  const reload = async () => setM((await api.get<Payload>(base)).data);

  function pause(resume: boolean) {
    void run(async () => {
      apply(await api.post<Payload>(`${base}/${resume ? "resume" : "pause"}`));
      return resume
        ? "The mentorship has resumed."
        : "The mentorship is paused. No new sessions can be arranged until one of you resumes it.";
    });
  }

  return (
    <div className="space-y-6">
      {tab === "overview" && (
      <Section
        id="overview"
        title={`Mentorship with ${m.other}`}
        description={
          <>
            You are the {m.role} · since {shortDate(m.started_at)} ·{" "}
            {MENTORSHIP_STATUS_LABEL[m.status]}
            {m.programme && (
              <>
                {" "}
                · Part of the programme {m.programme.title ?? ""}
                {m.organisation ? ` by ${m.organisation}` : ""}
                {m.programme.ends_on ? `, ending ${calendarDate(m.programme.ends_on)}` : ""}
              </>
            )}
          </>
        }
      >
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
        <p className="text-sm">
          Mentorship on YTP is online only. Meet through the session link shown
          in YTP and never arrange to meet in person or share an address.
        </p>
        <div className="mt-4 flex flex-wrap gap-3">
          {m.can.includes("pause") && (
            <Button
              type="button"
              variant="outline"
              className="min-h-11"
              disabled={pending}
              onClick={() => pause(false)}
            >
              Pause mentorship
            </Button>
          )}
          {m.can.includes("resume") && (
            <Button
              type="button"
              className="min-h-11"
              disabled={pending}
              onClick={() => pause(true)}
            >
              Resume mentorship
            </Button>
          )}
          {/* U6b: the way back is in the page heading ("Back to mentorships"). */}
        </div>
        {m.status === "suspended" && (
          <p className="mt-4 text-sm font-medium">
            YTP has suspended this mentorship while a concern is reviewed. You can read it, but nothing can be added until the review ends.
          </p>
        )}
        <div className="mt-4">
          <ReportButton targetType="mentorship" targetId={m.id} what="this mentorship" blockName={m.other} />
        </div>
      </Section>
      )}
      {tab !== "overview" && (warning || result) && (
        <div className="space-y-2">
          {result && <FormMessage tone={result.tone}>{result.text}</FormMessage>}
          {warning && <FormMessage tone="error">{warning}</FormMessage>}
        </div>
      )}
      {tab === "overview" && (
        <>
          <Agreement m={m} onChange={apply} />
          <Goals m={m} onChange={apply} />
          {m.tools.includes("summary") && <Summary mentorshipId={m.id} initial={tools.summary} />}
        </>
      )}
      {tab === "sessions" && <Sessions m={m} timeZone={timeZone} onWarning={setWarning} reload={reload} />}
      {tab === "messages" && <MentorshipMessages initial={tools.messages ?? null} other={m.other} timeZone={timeZone} />}
      {tab === "materials" && (
        <>
          <SharedMaterials m={m} onChange={apply} library={tools.options?.materials ?? null} />
          <AssignedModules m={m} onChange={apply} options={tools.options?.modules ?? null} disclaimer={MODULE_DISCLAIMER} />
        </>
      )}
      {tab === "actions" && <ActionItems m={m} onChange={apply} />}
      {tab === "notes" && (
        <>
          <Reflections m={m} onChange={apply} />
          <PrivateNotes target={{ mentorship_id: m.id }} initial={tools.privateNotes} />
        </>
      )}
      {tab === "timeline" && (
        <Timeline
          mentorshipId={m.id}
          timeZone={timeZone}
          version={`${m.status}-${m.actions.filter((a) => a.done_at).length}-${m.reflections.filter((r) => r.shared).length}`}
          initial={tools.timeline}
        />
      )}
    </div>
  );
}

/* The agreement ----------------------------------------------------------------------------------- */

function AgreementSummary({ a }: { a: AgreementView }) {
  return (
    <dl className="grid gap-2 text-sm sm:grid-cols-[10rem_1fr]">
      <dt className="font-medium">Meetings</dt>
      <dd>{FREQUENCY_LABEL[a.frequency]}</dd>
      <dt className="font-medium">Expected length</dt>
      <dd>
        {a.expected_months} {a.expected_months === 1 ? "month" : "months"}
      </dd>
      {a.communication && (
        <>
          <dt className="font-medium">Between sessions</dt>
          <dd className="break-words">{a.communication}</dd>
        </>
      )}
      <dt className="font-medium">Ground rules</dt>
      <dd className="break-words whitespace-pre-line">{a.ground_rules}</dd>
      <dt className="font-medium">Goals</dt>
      <dd>
        <ol className="list-decimal space-y-1 pl-5">
          {a.goals.map((g, i) => (
            <li key={g.id ?? i} className="break-words">
              {g.title}
              {g.description && (
                <span className="text-muted-foreground">
                  {" "}
                  · {g.description}
                </span>
              )}
            </li>
          ))}
        </ol>
      </dd>
    </dl>
  );
}

function Agreement({
  m,
  onChange,
}: {
  m: MentorshipWork;
  onChange: (p: Payload) => void;
}) {
  const { result, pending, errors, run } = useWork();
  const [editing, setEditing] = useState(false);
  const [comment, setComment] = useState("");
  const answer = (a: AgreementView, accept: boolean) =>
    void run(async () => {
      onChange(
        await api.post<Payload>(
          `/mentorship/agreements/${a.id}/${accept ? "accept" : "request-changes"}`,
          accept ? {} : { comment },
        ),
      );
      setComment("");
      return accept
        ? `Agreement version ${a.version} is now in force.`
        : "Your comments were sent.";
    });

  return (
    <Section
      id="agreement"
      title="Mentorship agreement"
      description="How often you meet, for how long, your ground rules and up to five goals. Goals and milestones start once you both accept an agreement."
    >
      {result && (
        <div className="mb-4">
          <FormMessage tone={result.tone}>{result.text}</FormMessage>
        </div>
      )}
      {m.agreement ? (
        <div className="space-y-2">
          <p className="text-sm font-medium">
            In force: version {m.agreement.version}
          </p>
          <AgreementSummary a={m.agreement} />
        </div>
      ) : (
        <p className="text-sm">
          {m.role === "mentor"
            ? "No agreement yet. Propose the first one below."
            : "No agreement yet. Your mentor proposes the first one."}
        </p>
      )}
      {m.proposal && (
        <article
          aria-label={`Proposed agreement, version ${m.proposal.version}`}
          className="mt-5 space-y-3 rounded-lg border p-4"
        >
          <p className="text-sm font-medium">
            Proposed: version {m.proposal.version}
            {m.proposal.status === "changes_requested"
              ? m.proposal.proposed_by_you
                ? " · changes were asked for"
                : " · you asked for changes"
              : m.proposal.proposed_by_you
                ? ` · waiting for ${m.other}`
                : " · waiting for your answer"}
          </p>
          <AgreementSummary a={m.proposal} />
          {m.proposal.change_request && (
            <p className="text-sm break-words">
              Comments: {m.proposal.change_request}
            </p>
          )}
          {m.proposal.can_answer && (
            <div className="space-y-3">
              <Button
                type="button"
                className="min-h-11"
                disabled={pending}
                onClick={() => answer(m.proposal!, true)}
              >
                Accept agreement version {m.proposal.version}
              </Button>
              <div className="space-y-1">
                <label
                  htmlFor="agreement-comment"
                  className="text-sm font-medium"
                >
                  What should change?
                </label>
                <textarea
                  id="agreement-comment"
                  className={area}
                  rows={2}
                  maxLength={500}
                  value={comment}
                  onChange={(e) => setComment(e.target.value)}
                />
                {errors?.field("comment") && (
                  <p className="text-sm text-destructive">
                    {errors.field("comment")}
                  </p>
                )}
                <Button
                  type="button"
                  variant="outline"
                  className="min-h-11"
                  disabled={pending}
                  onClick={() => answer(m.proposal!, false)}
                >
                  Ask for changes
                </Button>
              </div>
            </div>
          )}
        </article>
      )}
      {m.can.includes("propose-agreement") &&
        (editing ? (
          <AgreementForm
            m={m}
            onDone={(p) => (onChange(p), setEditing(false))}
            onCancel={() => setEditing(false)}
          />
        ) : (
          <Button
            type="button"
            variant="outline"
            className="mt-5 min-h-11"
            onClick={() => setEditing(true)}
          >
            {m.agreement || m.proposal
              ? "Propose a new version"
              : "Propose an agreement"}
          </Button>
        ))}
      {m.agreement_history.length > 0 && (
        <details className="mt-4 text-sm">
          <summary className="inline-flex min-h-11 cursor-pointer items-center">
            Earlier versions
          </summary>
          <ul className="mt-2 divide-y rounded-lg border">
            {m.agreement_history.map((h) => (
              <li key={h.version} className="px-4 py-2">
                Version {h.version} · {FREQUENCY_LABEL[h.frequency]} ·{" "}
                {h.goals.map((g) => g.title).join("; ")}
                {h.accepted_at && <> · accepted {shortDate(h.accepted_at)}</>}
              </li>
            ))}
          </ul>
        </details>
      )}
    </Section>
  );
}

function AgreementForm({
  m,
  onDone,
  onCancel,
}: {
  m: MentorshipWork;
  onDone: (p: Payload) => void;
  onCancel: () => void;
}) {
  const { result, pending, errors, run } = useWork();
  const start = m.proposal ?? m.agreement;
  const [goals, setGoals] = useState<
    { id?: string; title: string; description: string }[]
  >(
    start
      ? start.goals.map((g) => ({
          id: g.id,
          title: g.title,
          description: g.description ?? "",
        }))
      : [{ title: "", description: "" }],
  );
  function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    void run(async () => {
      onDone(
        await api.post<Payload>(`/mentorship/mentorships/${m.id}/agreements`, {
          frequency: form.get("frequency"),
          expected_months: Number(form.get("expected_months")),
          communication: form.get("communication") || null,
          ground_rules: form.get("ground_rules"),
          goals: goals.map((g) => ({
            id: g.id,
            title: g.title,
            description: g.description || null,
          })),
        }),
      );
      return null;
    });
  }
  const setGoal = (i: number, patch: Partial<(typeof goals)[number]>) =>
    setGoals(goals.map((g, j) => (j === i ? { ...g, ...patch } : g)));
  return (
    <form
      aria-label="New agreement version"
      onSubmit={onSubmit}
      className="mt-5 space-y-4 rounded-lg border p-4"
      noValidate
    >
      {result && <FormMessage tone={result.tone}>{result.text}</FormMessage>}
      <div className="grid gap-4 sm:grid-cols-2">
        <div className="space-y-1">
          <label htmlFor="ag-frequency" className="text-sm font-medium">
            How often you meet
          </label>
          <select
            id="ag-frequency"
            name="frequency"
            className={input}
            defaultValue={start?.frequency ?? "fortnightly"}
          >
            {(Object.keys(FREQUENCY_LABEL) as Frequency[]).map((f) => (
              <option key={f} value={f}>
                {FREQUENCY_LABEL[f]}
              </option>
            ))}
          </select>
        </div>
        <div className="space-y-1">
          <label htmlFor="ag-months" className="text-sm font-medium">
            Expected length
          </label>
          <select
            id="ag-months"
            name="expected_months"
            className={input}
            defaultValue={String(start?.expected_months ?? 3)}
          >
            <option value="1">1 month</option>
            <option value="3">3 months</option>
            <option value="6">6 months</option>
          </select>
        </div>
      </div>
      <div className="space-y-1">
        <label htmlFor="ag-communication" className="text-sm font-medium">
          Keeping in touch between sessions (optional)
        </label>
        <input
          id="ag-communication"
          name="communication"
          className={input}
          maxLength={300}
          defaultValue={start?.communication ?? ""}
        />
      </div>
      <div className="space-y-1">
        <label htmlFor="ag-rules" className="text-sm font-medium">
          Ground rules
        </label>
        <textarea
          id="ag-rules"
          name="ground_rules"
          className={area}
          rows={4}
          maxLength={1000}
          defaultValue={start?.ground_rules ?? m.default_ground_rules}
        />
        {errors?.field("ground_rules") && (
          <p className="text-sm text-destructive">
            {errors.field("ground_rules")}
          </p>
        )}
      </div>
      <fieldset className="space-y-3">
        <legend className="text-sm font-medium">Goals (one to five)</legend>
        {goals.map((g, i) => (
          <div key={i} className="space-y-2 rounded-md border p-3">
            <label htmlFor={`ag-goal-${i}`} className="text-sm">
              Goal {i + 1}
            </label>
            <input
              id={`ag-goal-${i}`}
              className={input}
              maxLength={150}
              value={g.title}
              onChange={(e) => setGoal(i, { title: e.target.value })}
            />
            {errors?.field(`goals.${i}.title`) && (
              <p className="text-sm text-destructive">
                {errors.field(`goals.${i}.title`)}
              </p>
            )}
            <label htmlFor={`ag-goal-${i}-d`} className="text-sm">
              Goal {i + 1} details (optional)
            </label>
            <input
              id={`ag-goal-${i}-d`}
              className={input}
              maxLength={500}
              value={g.description}
              onChange={(e) => setGoal(i, { description: e.target.value })}
            />
            {goals.length > 1 && (
              <Button
                type="button"
                variant="outline"
                className="min-h-11"
                onClick={() => setGoals(goals.filter((_, j) => j !== i))}
              >
                Remove goal {i + 1}
              </Button>
            )}
          </div>
        ))}
        {goals.length < 5 && (
          <Button
            type="button"
            variant="outline"
            className="min-h-11"
            onClick={() => setGoals([...goals, { title: "", description: "" }])}
          >
            Add a goal
          </Button>
        )}
      </fieldset>
      <div className="flex flex-wrap gap-3">
        <Button type="submit" className="min-h-11" disabled={pending}>
          {pending ? "Sending…" : "Send for acceptance"}
        </Button>
        <Button
          type="button"
          variant="outline"
          className="min-h-11"
          onClick={onCancel}
        >
          Cancel
        </Button>
      </div>
    </form>
  );
}

/* Goals and milestones (H23) ---------------------------------------------------------------------- */

function Goals({
  m,
  onChange,
}: {
  m: MentorshipWork;
  onChange: (p: Payload) => void;
}) {
  const active = m.goals.filter((g) => g.status === "active");
  return (
    <Section
      id="goals"
      title="Goals and milestones"
      description={
        m.role === "mentor"
          ? "Add milestones to each goal. A milestone is achieved when your mentee confirms it."
          : "You can suggest milestones. A milestone counts as achieved only when you confirm it."
      }
    >
      {m.programme_transparency && (
        <p className="mb-4 text-sm text-muted-foreground">
          {m.programme_transparency}
        </p>
      )}
      {active.length === 0 ? (
        <p className="text-sm">
          Goals appear here once you both accept an agreement.
        </p>
      ) : (
        <ul className="space-y-5">
          {active.map((g) => (
            <li key={g.id}>
              <Goal goal={g} m={m} onChange={onChange} />
            </li>
          ))}
        </ul>
      )}
      {m.role === "mentor" && (m.suggested_milestones ?? []).length > 0 && active.length > 0 && (
        <ProgrammeSuggestions m={m} goals={active} onChange={onChange} />
      )}
    </Section>
  );
}

/** M7.7b (P12): the programme's suggested milestones. The mentor adopts one into a goal; the mentee still confirms it (H23). */
function ProgrammeSuggestions({
  m,
  goals,
  onChange,
}: {
  m: MentorshipWork;
  goals: GoalView[];
  onChange: (p: Payload) => void;
}) {
  const { result, pending, errors, run } = useWork();
  const open = (m.suggested_milestones ?? []).filter((s) => !s.adopted);
  function adopt(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const data = new FormData(event.currentTarget);
    const goal = String(data.get("goal_id") ?? "");
    void run(async () => {
      await api.post(`/mentorship/goals/${goal}/milestones/adopt`, {
        template_id: data.get("template_id") || null,
      });
      onChange(await api.get<Payload>(`/mentorship/mentorships/${m.id}`));
      return "Milestone added from the programme. Your mentee confirms it when it is done.";
    });
  }
  return (
    <div className="mt-5 space-y-3 rounded-lg border p-4 text-sm">
      <h3 className="font-medium">Suggested by the programme</h3>
      {result && <FormMessage tone={result.tone}>{result.text}</FormMessage>}
      <ul className="space-y-1">
        {(m.suggested_milestones ?? []).map((s) => (
          <li key={s.id} className="break-words">
            {s.title}
            {s.suggested_week !== null && <> · week {s.suggested_week}</>}
            {s.adopted && <> · added</>}
            {s.done_means && (
              <span className="block text-muted-foreground">
                Done means: {s.done_means}
              </span>
            )}
          </li>
        ))}
      </ul>
      {open.length > 0 && (
        <form
          aria-label="Add a suggested milestone to a goal"
          onSubmit={adopt}
          className="space-y-3"
          noValidate
        >
          <div className="space-y-1">
            <label htmlFor={`adopt-template-${m.id}`} className="font-medium">
              Suggested milestone
            </label>
            <select
              id={`adopt-template-${m.id}`}
              name="template_id"
              className={input}
              defaultValue={open[0]?.id}
            >
              {open.map((s) => (
                <option key={s.id} value={s.id}>
                  {s.title}
                </option>
              ))}
            </select>
            {errors?.field("template_id") && (
              <p className="text-destructive">{errors.field("template_id")}</p>
            )}
          </div>
          <div className="space-y-1">
            <label htmlFor={`adopt-goal-${m.id}`} className="font-medium">
              Goal
            </label>
            <select
              id={`adopt-goal-${m.id}`}
              name="goal_id"
              className={input}
              defaultValue={goals[0]?.id}
            >
              {goals.map((g) => (
                <option key={g.id} value={g.id}>
                  {g.title}
                </option>
              ))}
            </select>
          </div>
          <Button type="submit" className="min-h-11" disabled={pending}>
            Add to the goal
          </Button>
        </form>
      )}
    </div>
  );
}

function Goal({
  goal,
  m,
  onChange,
}: {
  goal: GoalView;
  m: MentorshipWork;
  onChange: (p: Payload) => void;
}) {
  const { result, pending, errors, run } = useWork();
  function add(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = event.currentTarget;
    const data = new FormData(form);
    void run(async () => {
      onChange(
        await api.post<Payload>(`/mentorship/goals/${goal.id}/milestones`, {
          title: data.get("title"),
          done_means: data.get("done_means") || null,
          due_on: data.get("due_on") || null,
        }),
      );
      form.reset();
      return m.role === "mentor"
        ? "Milestone added."
        : "Milestone suggested to your mentor.";
    });
  }
  return (
    <article
      aria-label={`Goal: ${goal.title}`}
      className="space-y-3 rounded-lg border p-4"
    >
      <div>
        <h3 className="font-medium break-words">{goal.title}</h3>
        {goal.description && (
          <p className="text-sm break-words text-muted-foreground">
            {goal.description}
          </p>
        )}
        <p className="text-sm">
          {goal.progress.achieved} of {goal.progress.total} milestones achieved
        </p>
      </div>
      {result && <FormMessage tone={result.tone}>{result.text}</FormMessage>}
      {goal.milestones.length > 0 && (
        <ul className="space-y-2">
          {goal.milestones.map((ms) => (
            <li key={ms.id}>
              <Milestone ms={ms} onChange={onChange} />
            </li>
          ))}
        </ul>
      )}
      {goal.can_add && (
        <details className="text-sm">
          <summary className="inline-flex min-h-11 cursor-pointer items-center">
            {m.role === "mentor" ? "Add a milestone" : "Suggest a milestone"}
          </summary>
          <form
            aria-label={`New milestone for ${goal.title}`}
            onSubmit={add}
            className="mt-2 space-y-3"
            noValidate
          >
            <div className="space-y-1">
              <label htmlFor={`ms-title-${goal.id}`} className="font-medium">
                Milestone
              </label>
              <input
                id={`ms-title-${goal.id}`}
                name="title"
                className={input}
                maxLength={150}
              />
              {errors?.field("title") && (
                <p className="text-destructive">{errors.field("title")}</p>
              )}
            </div>
            <div className="space-y-1">
              <label htmlFor={`ms-done-${goal.id}`} className="font-medium">
                What done looks like (optional)
              </label>
              <input
                id={`ms-done-${goal.id}`}
                name="done_means"
                className={input}
                maxLength={500}
              />
            </div>
            <div className="space-y-1">
              <label htmlFor={`ms-due-${goal.id}`} className="font-medium">
                Target date (optional)
              </label>
              <input
                id={`ms-due-${goal.id}`}
                name="due_on"
                type="date"
                className={input}
              />
              {errors?.field("due_on") && (
                <p className="text-destructive">{errors.field("due_on")}</p>
              )}
            </div>
            <Button type="submit" className="min-h-11" disabled={pending}>
              {m.role === "mentor" ? "Add milestone" : "Suggest milestone"}
            </Button>
          </form>
        </details>
      )}
    </article>
  );
}

const NEEDS_COMMENT: MilestoneAction[] = ["return", "drop"];

function Milestone({
  ms,
  onChange,
}: {
  ms: MilestoneView;
  onChange: (p: Payload) => void;
}) {
  const { result, pending, run } = useWork();
  const [comment, setComment] = useState("");
  const act = (action: MilestoneAction) =>
    void run(async () => {
      onChange(
        await api.post<Payload>(
          `/mentorship/milestones/${ms.id}/${action}`,
          comment ? { comment } : {},
        ),
      );
      setComment("");
      return null;
    });
  const withComment = ms.can.some(
    (a) => NEEDS_COMMENT.includes(a) || a === "mark-done",
  );
  return (
    <div className="space-y-2 rounded-md border p-3 text-sm">
      <p>
        <span className="font-medium break-words">{ms.title}</span> ·{" "}
        {MILESTONE_STATUS_LABEL[ms.status]}
        {ms.due_on && <> · by {shortDate(ms.due_on)}</>}
        {ms.from_programme && <> · suggested by the programme</>}
      </p>
      {ms.done_means && (
        <p className="break-words text-muted-foreground">
          Done means: {ms.done_means}
        </p>
      )}
      {ms.done_note && <p className="break-words">Note: {ms.done_note}</p>}
      {ms.status === "achieved" && ms.marked_done_by === "mentee" && (
        <p>
          Marked achieved by the mentee
          {ms.acknowledged ? " · acknowledged" : ""}.
        </p>
      )}
      {ms.drop_reason && (
        <p className="break-words">Dropped: {ms.drop_reason}</p>
      )}
      {result && <FormMessage tone={result.tone}>{result.text}</FormMessage>}
      {ms.can.length > 0 && (
        <div className="space-y-2">
          {withComment && (
            <>
              <label htmlFor={`ms-comment-${ms.id}`} className="block">
                Note (needed to drop it or say it is not done yet)
              </label>
              <input
                id={`ms-comment-${ms.id}`}
                className={input}
                maxLength={500}
                value={comment}
                onChange={(e) => setComment(e.target.value)}
              />
            </>
          )}
          <div className="flex flex-wrap gap-2">
            {ms.can.map((a) => (
              <Button
                key={a}
                type="button"
                variant={
                  a === "confirm" || a === "mark-done" ? "default" : "outline"
                }
                className="min-h-11"
                disabled={pending}
                onClick={() => act(a)}
              >
                {MILESTONE_ACTION_LABEL[a]}: {ms.title}
              </Button>
            ))}
          </div>
        </div>
      )}
      <MilestoneEvidence ms={ms} onChange={onChange} />
    </div>
  );
}

/* Sessions ---------------------------------------------------------------------------------------- */

function SessionList({
  rows,
  timeZone,
  empty,
}: {
  rows: SessionRow[];
  timeZone: string;
  empty: string;
}) {
  if (rows.length === 0) return <p className="text-sm">{empty}</p>;
  return (
    <ul className="divide-y rounded-lg border">
      {rows.map((s) => (
        <li
          key={s.id}
          className="flex flex-wrap items-center justify-between gap-2 px-4 py-3 text-sm"
        >
          <div className="min-w-0">
            <p className="font-medium break-words">{s.title}</p>
            <p>
              {zonedTime(s.starts_at, timeZone)} · {s.duration_minutes} minutes
            </p>
            <p className="text-muted-foreground">
              {sessionLabel(s)}
              {s.has_link && s.status === "scheduled"
                ? " · meeting link added"
                : ""}
            </p>
          </div>
          <Link
            href={`/app/mentorship/sessions/${s.id}`}
            className="inline-flex min-h-11 items-center text-primary underline underline-offset-2"
          >
            Open session: {s.title}, {zonedTime(s.starts_at, timeZone)}
          </Link>
        </li>
      ))}
    </ul>
  );
}

function Sessions({
  m,
  timeZone,
  onWarning,
  reload,
}: {
  m: MentorshipWork;
  timeZone: string;
  onWarning: (w: string | null) => void;
  reload: () => Promise<void>;
}) {
  const { result, pending, errors, run } = useWork();
  const [times, setTimes] = useState<FreeTime[] | null>(null);
  const [chosen, setChosen] = useState("");
  const loadTimes = () =>
    void run(async () => {
      const found = (
        await api.get<{ data: FreeTime[] }>(
          `/mentorship/mentorships/${m.id}/free-times`,
        )
      ).data;
      setTimes(found);
      setChosen(found[0]?.starts_at ?? "");
      return found.length === 0
        ? "Your mentor has no free times in the next four weeks. You can propose a time instead."
        : null;
    });
  function book(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const data = new FormData(event.currentTarget);
    void run(async () => {
      const r = await api.post<{ online_only_warning: string | null }>(
        `/mentorship/mentorships/${m.id}/sessions`,
        {
          mode: "book",
          starts_at: chosen,
          title: data.get("title") || null,
          objectives: data.get("objectives") || null,
        },
      );
      onWarning(r.online_only_warning);
      setTimes(null);
      await reload();
      return "Session booked. It is in your upcoming sessions.";
    });
  }
  function propose(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = event.currentTarget;
    const data = new FormData(form);
    const local = String(data.get("starts_at") ?? "");
    void run(async () => {
      const r = await api.post<{ online_only_warning: string | null }>(
        `/mentorship/mentorships/${m.id}/sessions`,
        {
          mode: "propose",
          starts_at: local ? fromLocalInput(local, timeZone) : "",
          duration_minutes: Number(data.get("duration_minutes")),
          title: data.get("title") || null,
          objectives: data.get("objectives") || null,
        },
      );
      onWarning(r.online_only_warning);
      form.reset();
      await reload();
      return `Time proposed. ${m.other} is asked to confirm it.`;
    });
  }
  return (
    <Section
      id="sessions"
      title="Sessions"
      description={
        <>
          Online sessions, shown in your time zone (
          {timeZone.replace(/_/g, " ")}). Up to four upcoming sessions, from 24
          hours to 90 days ahead.
        </>
      }
    >
      {result && (
        <div className="mb-4">
          <FormMessage tone={result.tone}>{result.text}</FormMessage>
        </div>
      )}
      <h3 className="mb-2 text-sm font-medium">Upcoming</h3>
      <SessionList
        rows={m.upcoming}
        timeZone={timeZone}
        empty="No upcoming sessions."
      />
      {m.can.includes("book") && (
        <div className="mt-5 space-y-3">
          {times === null ? (
            <Button
              type="button"
              className="min-h-11"
              disabled={pending}
              onClick={loadTimes}
            >
              Show {m.other}&apos;s free times
            </Button>
          ) : (
            times.length > 0 && (
              <form
                aria-label="Book a free time"
                onSubmit={book}
                className="space-y-3 rounded-lg border p-4"
                noValidate
              >
                <div className="space-y-1">
                  <label htmlFor="book-time" className="text-sm font-medium">
                    Free time ({m.session_minutes} minutes)
                  </label>
                  <select
                    id="book-time"
                    className={input}
                    value={chosen}
                    onChange={(e) => setChosen(e.target.value)}
                  >
                    {times.map((t) => (
                      <option key={t.starts_at} value={t.starts_at}>
                        {zonedTime(t.starts_at, timeZone)}
                      </option>
                    ))}
                  </select>
                  {errors?.field("starts_at") && (
                    <p className="text-sm text-destructive">
                      {errors.field("starts_at")}
                    </p>
                  )}
                </div>
                <div className="space-y-1">
                  <label htmlFor="book-title" className="text-sm font-medium">
                    Session title (optional)
                  </label>
                  <input
                    id="book-title"
                    name="title"
                    className={input}
                    maxLength={120}
                  />
                </div>
                <div className="space-y-1">
                  <label
                    htmlFor="book-objectives"
                    className="text-sm font-medium"
                  >
                    What you want to cover (optional)
                  </label>
                  <textarea
                    id="book-objectives"
                    name="objectives"
                    className={area}
                    rows={2}
                    maxLength={500}
                  />
                </div>
                <Button
                  type="submit"
                  className="min-h-11"
                  disabled={pending || !chosen}
                >
                  Book this time
                </Button>
              </form>
            )
          )}
        </div>
      )}
      {m.can.includes("propose-session") && (
        <details className="mt-5 text-sm">
          <summary className="inline-flex min-h-11 cursor-pointer items-center">
            Propose another time
          </summary>
          <form
            aria-label="Propose a session time"
            onSubmit={propose}
            className="mt-2 space-y-3"
            noValidate
          >
            <div className="grid gap-3 sm:grid-cols-2">
              <div className="space-y-1">
                <label htmlFor="propose-start" className="font-medium">
                  Starts ({timeZone.replace(/_/g, " ")})
                </label>
                <input
                  id="propose-start"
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
                <label htmlFor="propose-length" className="font-medium">
                  Length
                </label>
                <select
                  id="propose-length"
                  name="duration_minutes"
                  className={input}
                  defaultValue={String(m.session_minutes)}
                >
                  {SESSION_DURATIONS.map((d) => (
                    <option key={d} value={d}>
                      {d} minutes
                    </option>
                  ))}
                </select>
              </div>
            </div>
            <div className="space-y-1">
              <label htmlFor="propose-title" className="font-medium">
                Session title (optional)
              </label>
              <input
                id="propose-title"
                name="title"
                className={input}
                maxLength={120}
              />
            </div>
            <div className="space-y-1">
              <label htmlFor="propose-objectives" className="font-medium">
                What to cover (optional)
              </label>
              <textarea
                id="propose-objectives"
                name="objectives"
                className={area}
                rows={2}
                maxLength={500}
              />
            </div>
            <Button type="submit" className="min-h-11" disabled={pending}>
              Send proposed time
            </Button>
          </form>
        </details>
      )}
      {m.past.length > 0 && (
        <details className="mt-5 text-sm">
          <summary className="inline-flex min-h-11 cursor-pointer items-center">
            Past and cancelled sessions
          </summary>
          <div className="mt-2">
            <SessionList rows={m.past} timeZone={timeZone} empty="" />
          </div>
        </details>
      )}
    </Section>
  );
}
