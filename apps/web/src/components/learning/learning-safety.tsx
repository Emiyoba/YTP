"use client";

import Link from "next/link";
import { useId, useState, type FormEvent } from "react";

import { FormMessage } from "@/components/forms/form-parts";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { ApiError, api, describeError } from "@/lib/api-client";
import {
  API_LEARNING_MODERATION,
  COPYRIGHT_HINT,
  DETAILS_NEEDED,
  LEARNING_ACTION_HELP,
  LEARNING_ACTION_LABEL,
  LEARNING_REPORT_REASON_LABEL,
  type LearningModerationActionName,
  type LearningModerationNotice,
  type LearningNoticeGroup,
  type LearningNoticePreferences,
  type LearningReportDetail,
  type LearningReportReason,
  type LearningStaffLists,
} from "@/lib/learning-safety";
import { shortDateTime } from "@/lib/mentorship";

type Result = { tone: "success" | "error"; text: string } | null;
const area = "w-full rounded-md border bg-background px-3 py-2 text-sm";
const select = "h-11 w-full rounded-md border bg-background px-3 text-sm";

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
      const text =
        e instanceof ApiError && e.status === 422
          ? (e.field("report") ?? e.field("details") ?? e.field("reason") ?? e.field("message") ?? e.field("decision") ?? e.message ?? "Please check the form.")
          : describeError(e);
      setResult({ tone: "error", text });
    } finally {
      setPending(false);
    }
  }
  return { result, pending, run };
}

/* Emails about learning (N2, N3) ------------------------------------------------------------------------------ */

/** "Emails about learning": email on or off per group. The first data comes from the server page (D-166). */
export function LearningNoticePreferencesForm({ initial }: { initial: LearningNoticePreferences }) {
  const [saved, setSaved] = useState(initial);
  const toMap = (p: LearningNoticePreferences) => Object.fromEntries(p.groups.map((g) => [g.group, g.email])) as Record<LearningNoticeGroup, boolean>;
  const [email, setEmail] = useState(() => toMap(initial));
  const { result, pending, run } = useRun();
  const changed = saved.groups.some((g) => g.email !== email[g.group]);

  function save() {
    void run(async () => {
      const res = await api.put<{ data: LearningNoticePreferences }>("/learning/notice-preferences", { email });
      setSaved(res.data);
      setEmail(toMap(res.data));
      return "Your email choices are saved.";
    });
  }

  return (
    <section aria-labelledby="learning-emails-heading" className="mt-8 space-y-3 rounded-xl border bg-card p-5">
      <h2 id="learning-emails-heading" className="font-semibold text-brand-navy">
        Emails about learning
      </h2>
      <p className="text-sm">Choose which learning notices are also emailed to you. Every notice stays in the list above.</p>
      <fieldset className="space-y-2">
        <legend className="sr-only">Email me about</legend>
        {saved.groups.map((g) => (
          <label key={g.group} className="flex min-h-11 items-center gap-3 text-sm">
            <input type="checkbox" className="size-4" checked={email[g.group]} disabled={pending} onChange={(e) => setEmail((prev) => ({ ...prev, [g.group]: e.target.checked }))} />
            {g.label}
          </label>
        ))}
      </fieldset>
      <p className="text-sm text-muted-foreground">{saved.always_emailed}</p>
      <Button type="button" className="min-h-11" disabled={pending || !changed} onClick={save}>
        Save email choices
      </Button>
      <div role="status" aria-live="polite">
        {result && <FormMessage tone={result.tone}>{result.text}</FormMessage>}
      </div>
    </section>
  );
}

/* Reporting (N6, N7, N14) ------------------------------------------------------------------------------------- */

/**
 * "Report a problem" in the learning view (N6): the learner chooses the course, its provider or one of its items.
 * Nothing is fetched until the report is sent.
 */
export function LearningReportPanel({
  courseId,
  providerId,
  providerName,
  items,
}: {
  courseId: string;
  providerId: string;
  providerName: string;
  items: { id: string; title: string }[];
}) {
  const id = useId();
  const [open, setOpen] = useState(false);
  const [target, setTarget] = useState("course");
  const [reason, setReason] = useState<LearningReportReason>("harmful");
  const [details, setDetails] = useState("");
  const { result, pending, run } = useRun();
  const needed = DETAILS_NEEDED.includes(reason);

  function submit(e: FormEvent) {
    e.preventDefault();
    const [targetType, targetId] =
      target === "course" ? (["course", courseId] as const) : target === "provider" ? (["provider", providerId] as const) : (["item", target] as const);
    void run(async () => {
      await api.post("/learning/reports", { target_type: targetType, target_id: targetId, reason, details: details.trim() || null });
      setOpen(false);
      setDetails("");
      return "Thank you. YTP will look at your report. The provider is not told who reported.";
    });
  }

  return (
    <section aria-labelledby={`${id}-heading`} className="space-y-2 rounded-xl border p-4">
      <h2 id={`${id}-heading`} className="font-semibold">
        Report a problem
      </h2>
      <p className="text-sm text-muted-foreground">Tell YTP if something in this course is harmful, misleading or copied from someone else&apos;s work.</p>
      <div role="status" aria-live="polite">
        {result && <FormMessage tone={result.tone}>{result.text}</FormMessage>}
      </div>
      {!open ? (
        <Button type="button" variant="outline" className="min-h-11" onClick={() => setOpen(true)}>
          Report something in this course
        </Button>
      ) : (
        <form aria-label="Send a report to YTP" onSubmit={submit} className="space-y-3 text-sm">
          <div className="space-y-1">
            <label htmlFor={`${id}-target`} className="font-medium">
              What is it about
            </label>
            <select id={`${id}-target`} className={select} value={target} onChange={(e) => setTarget(e.target.value)}>
              <option value="course">The course as a whole</option>
              <option value="provider">The provider, {providerName}</option>
              {items.map((i) => (
                <option key={i.id} value={i.id}>
                  Item: {i.title}
                </option>
              ))}
            </select>
          </div>
          <div className="space-y-1">
            <label htmlFor={`${id}-reason`} className="font-medium">
              Reason
            </label>
            <select id={`${id}-reason`} className={select} value={reason} onChange={(e) => setReason(e.target.value as LearningReportReason)}>
              {(Object.keys(LEARNING_REPORT_REASON_LABEL) as LearningReportReason[]).map((r) => (
                <option key={r} value={r}>
                  {LEARNING_REPORT_REASON_LABEL[r]}
                </option>
              ))}
            </select>
          </div>
          <div className="space-y-1">
            <label htmlFor={`${id}-details`} className="font-medium">
              {needed ? "What is wrong" : "What is wrong (optional)"}
            </label>
            {reason === "copyright" && (
              <p id={`${id}-hint`} className="text-muted-foreground">
                {COPYRIGHT_HINT}
              </p>
            )}
            <textarea
              id={`${id}-details`}
              className="min-h-24 w-full rounded-md border bg-background p-3"
              maxLength={2000}
              required={needed}
              aria-describedby={reason === "copyright" ? `${id}-hint` : undefined}
              value={details}
              onChange={(e) => setDetails(e.target.value)}
            />
          </div>
          <div className="flex flex-wrap gap-3">
            <Button type="submit" className="min-h-11" disabled={pending}>
              Send report
            </Button>
            <Button type="button" variant="outline" className="min-h-11" disabled={pending} onClick={() => setOpen(false)}>
              Cancel report
            </Button>
          </div>
        </form>
      )}
    </section>
  );
}

/* The provider's moderation notices (N11) --------------------------------------------------------------------- */

/** Decisions YTP moderators made about the providers this person speaks for, with one request for review each. */
export function LearningModerationNotices({ initial }: { initial: LearningModerationNotice[] }) {
  const [rows, setRows] = useState(initial);
  const { result, pending, run } = useRun();
  const [appealing, setAppealing] = useState<string | null>(null);

  function appeal(e: FormEvent<HTMLFormElement>, id: string) {
    e.preventDefault();
    const message = String(new FormData(e.currentTarget).get("appeal_message") ?? "").trim();
    void run(async () => {
      await api.post(`/learning/moderation/${id}/appeal`, { message });
      setRows((await api.get<{ data: LearningModerationNotice[] }>("/learning/moderation")).data);
      setAppealing(null);
      return "Your request for review has been sent. A different moderator will decide, and YTP will tell you.";
    });
  }

  return (
    <div className="space-y-4">
      <div role="status" aria-live="polite">
        {result && <FormMessage tone={result.tone}>{result.text}</FormMessage>}
      </div>
      {rows.length === 0 ? (
        <p className="text-sm">YTP has made no moderation decisions about your courses or provider record.</p>
      ) : (
        <ul className="space-y-3">
          {rows.map((n) => (
            <li key={n.id}>
              <article aria-label={`${LEARNING_ACTION_LABEL[n.action]}, ${shortDateTime(n.created_at)}`} className="space-y-2 rounded-lg border p-4 text-sm">
                <p className="font-medium">
                  {LEARNING_ACTION_LABEL[n.action]} · {n.what} · {shortDateTime(n.created_at)}
                  {n.reversed && (
                    <>
                      {" "}
                      <Badge>Reversed</Badge>
                    </>
                  )}
                </p>
                <p className="break-words">Reason: {n.reason}</p>
                {n.appeal && (
                  <p className="break-words">
                    Your request for review:{" "}
                    {n.appeal.status === "pending" ? "waiting for a decision" : n.appeal.status === "overturned" ? "the decision was reversed" : "the decision was kept"}
                    {n.appeal.decision_reason && `. Reason: ${n.appeal.decision_reason}`}
                  </p>
                )}
                {n.can_appeal &&
                  (appealing === n.id ? (
                    <form aria-label={`Ask for a review of: ${LEARNING_ACTION_LABEL[n.action]}`} className="space-y-2" onSubmit={(e) => appeal(e, n.id)}>
                      <label htmlFor={`appeal-${n.id}`} className="block font-medium">
                        Why should it be reviewed?
                      </label>
                      <textarea id={`appeal-${n.id}`} name="appeal_message" required maxLength={2000} className={`${area} min-h-24`} />
                      <div className="flex flex-wrap gap-3">
                        <Button type="submit" className="min-h-11" disabled={pending}>
                          Send request for review
                        </Button>
                        <Button type="button" variant="outline" className="min-h-11" onClick={() => setAppealing(null)}>
                          Cancel
                        </Button>
                      </div>
                    </form>
                  ) : (
                    <Button type="button" variant="outline" className="min-h-11" onClick={() => setAppealing(n.id)}>
                      Ask for a review
                    </Button>
                  ))}
              </article>
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}

/* Staff: one report (N8 to N12) ------------------------------------------------------------------------------- */

/** The target each action works on: the item, the course or the provider of the report. */
function targetFor(r: LearningReportDetail, action: LearningModerationActionName): string | null {
  if (action === "hide_item" || action === "restore_item") return r.target_type === "item" ? r.target_id : null;
  if (action.endsWith("_course")) return r.course?.id ?? null;
  return r.provider?.id ?? null;
}

export function LearningReportView({ initial }: { initial: LearningReportDetail }) {
  const [r, setR] = useState(initial);
  const { result, pending, run } = useRun();
  const [chosen, setChosen] = useState<LearningModerationActionName | "">("");
  const reload = async () => setR((await api.get<{ data: LearningReportDetail }>(`${API_LEARNING_MODERATION}/reports/${r.id}`)).data);

  function act(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const form = e.currentTarget;
    const reason = String(new FormData(form).get("action_reason") ?? "").trim();
    if (chosen === "") return;
    const targetId = targetFor(r, chosen);
    void run(async () => {
      await api.post(`${API_LEARNING_MODERATION}/actions`, { action: chosen, target_id: targetId, reason, report_id: r.status === "open" ? r.id : null });
      form.reset();
      setChosen("");
      await reload();
      return `${LEARNING_ACTION_LABEL[chosen]}: done. The provider has been told, with your reason.`;
    });
  }

  function dismiss() {
    void run(async () => {
      await api.post(`${API_LEARNING_MODERATION}/reports/${r.id}/dismiss`);
      await reload();
      return "The report is dismissed. Nobody is told.";
    });
  }

  function openFile() {
    void run(async () => {
      const res = await api.post<{ data: { url: string } }>(`${API_LEARNING_MODERATION}/reports/${r.id}/file-link`);
      window.open(res.data.url, "_blank", "noopener");
      return "The file opened in a new tab.";
    });
  }

  const t = r.target;
  return (
    <div className="space-y-6">
      <div role="status" aria-live="polite">
        {result && <FormMessage tone={result.tone}>{result.text}</FormMessage>}
      </div>
      <section aria-labelledby="report-heading" className="space-y-2 rounded-xl border bg-card p-5 text-sm">
        <h2 id="report-heading" className="font-semibold text-brand-navy">
          The report
        </h2>
        <p>
          <span className="font-medium">Reason:</span> {r.reason_label}
        </p>
        {r.details && <p className="break-words whitespace-pre-line">{r.details}</p>}
        <p className="text-muted-foreground">
          Sent {shortDateTime(r.created_at)}. {r.other_open_reports > 0 && `${r.other_open_reports} other open report${r.other_open_reports === 1 ? "" : "s"} about the same thing.`}
        </p>
        <p>
          Status: {r.status === "open" ? "Open" : r.status === "actioned" ? "Acted on" : "Dismissed"}
          {r.handled_by && ` by ${r.handled_by}`}
        </p>
      </section>

      <section aria-labelledby="concerns-heading" className="space-y-2 rounded-xl border bg-card p-5 text-sm">
        <h2 id="concerns-heading" className="font-semibold text-brand-navy">
          What it is about
        </h2>
        {t?.kind === "item" && (
          <>
            <p>
              <span className="font-medium">Item:</span> {t.title} ({t.item_kind}), version {t.version_no} {t.hidden && <Badge>Hidden by YTP</Badge>}
            </p>
            {t.body && <p className="break-words whitespace-pre-line rounded-md bg-muted p-3">{t.body}</p>}
            {t.url && (
              <p className="break-all">
                Link: <span className="font-mono">{t.url}</span>
              </p>
            )}
            {t.summary && <p className="break-words">Summary: {t.summary}</p>}
            {t.item_kind === "file" && t.document_id && (
              <Button type="button" variant="outline" className="min-h-11" disabled={pending} onClick={openFile}>
                Open the file
              </Button>
            )}
          </>
        )}
        {r.course && (
          <p>
            <span className="font-medium">Course:</span> {r.course.title ?? "Removed course"}
            {r.course.status === "suspended" && (
              <>
                {" "}
                <Badge>Suspended</Badge>
              </>
            )}
            {t?.kind === "course" && t.unpublished_by_ytp && (
              <>
                {" "}
                <Badge>Unpublished by YTP</Badge>
              </>
            )}
            {r.course.slug && (
              <>
                {" · "}
                <Link className="underline" href={`/learning/${r.course.slug}`}>
                  Public course page
                </Link>
              </>
            )}
          </p>
        )}
        {r.provider && (
          <p>
            <span className="font-medium">Provider:</span> {r.provider.public_name} ({r.provider.kind === "trainer" ? "trainer" : "organisation"}, {r.provider.status})
          </p>
        )}
      </section>

      <section aria-labelledby="act-heading" className="space-y-3 rounded-xl border bg-card p-5 text-sm">
        <h2 id="act-heading" className="font-semibold text-brand-navy">
          Act on it
        </h2>
        {r.own ? (
          <p>This report is about your own course or organisation, so another moderator must handle it.</p>
        ) : (
          <>
            <form aria-label="Take a moderation action" className="space-y-3" onSubmit={act}>
              <div className="space-y-1">
                <label htmlFor="action-choice" className="font-medium">
                  Action
                </label>
                <select id="action-choice" className={select} value={chosen} onChange={(e) => setChosen(e.target.value as LearningModerationActionName | "")} required>
                  <option value="">Choose an action</option>
                  {r.actions.map((a) => (
                    <option key={a} value={a}>
                      {LEARNING_ACTION_LABEL[a]}
                    </option>
                  ))}
                </select>
                {chosen !== "" && <p className="text-muted-foreground">{LEARNING_ACTION_HELP[chosen]}</p>}
              </div>
              <div className="space-y-1">
                <label htmlFor="action-reason" className="font-medium">
                  Reason the provider will see
                </label>
                <textarea id="action-reason" name="action_reason" required maxLength={1000} className={`${area} min-h-24`} />
              </div>
              <Button type="submit" className="min-h-11" disabled={pending || chosen === ""}>
                Confirm action
              </Button>
            </form>
            {r.status === "open" && (
              <Button type="button" variant="outline" className="min-h-11" disabled={pending} onClick={dismiss}>
                Dismiss the report
              </Button>
            )}
          </>
        )}
      </section>

      <section aria-labelledby="history-heading" className="space-y-2">
        <h2 id="history-heading" className="font-semibold text-brand-navy">
          Earlier actions about this provider
        </h2>
        {r.history.length === 0 ? (
          <p className="text-sm">None.</p>
        ) : (
          <ul className="space-y-2 text-sm">
            {r.history.map((a) => (
              <li key={a.id} className="rounded-lg border p-3">
                {a.label} · {a.what} · {a.moderator} · {shortDateTime(a.created_at)}
                <p className="break-words text-muted-foreground">Reason: {a.reason}</p>
              </li>
            ))}
          </ul>
        )}
      </section>
    </div>
  );
}

/* Staff: appeals (N11) ---------------------------------------------------------------------------------------- */

export function LearningAppeals({ initial }: { initial: LearningStaffLists }) {
  const [lists, setLists] = useState(initial);
  const { result, pending, run } = useRun();

  function decide(e: FormEvent<HTMLFormElement>, id: string) {
    e.preventDefault();
    const data = new FormData(e.currentTarget);
    const decision = String(data.get("decision") ?? "");
    const reason = String(data.get("decision_reason") ?? "").trim();
    void run(async () => {
      await api.post(`${API_LEARNING_MODERATION}/appeals/${id}/decide`, { decision, reason });
      setLists((await api.get<{ data: LearningStaffLists }>(`${API_LEARNING_MODERATION}/lists`)).data);
      return decision === "overturned" ? "The action is reversed and the provider has been told." : "The action stays in place and the provider has been told.";
    });
  }

  return (
    <div className="space-y-6">
      <div role="status" aria-live="polite">
        {result && <FormMessage tone={result.tone}>{result.text}</FormMessage>}
      </div>
      <section aria-labelledby="appeals-heading" className="space-y-3">
        <h2 id="appeals-heading" className="text-lg font-semibold text-brand-navy">
          Requests for review
        </h2>
        {lists.appeals.length === 0 ? (
          <p className="text-sm">No requests for review are waiting.</p>
        ) : (
          <ul className="space-y-3">
            {lists.appeals.map((p) => (
              <li key={p.id}>
                <article aria-label={`Request for review: ${p.action.label}`} className="space-y-2 rounded-lg border p-4 text-sm">
                  <p className="font-medium">
                    {p.action.label} · {p.action.what}
                  </p>
                  <p className="break-words">
                    Action by {p.action.moderator}, {shortDateTime(p.action.created_at)}. Reason: {p.action.reason}
                  </p>
                  <p className="break-words">
                    {p.submitted_by} asked for a review: {p.message}
                  </p>
                  {p.can_decide ? (
                    <form aria-label={`Decide the request for review: ${p.action.label}`} className="space-y-2" onSubmit={(e) => decide(e, p.id)}>
                      <fieldset className="space-y-1">
                        <legend className="font-medium">Decision</legend>
                        <label className="flex min-h-11 items-center gap-3">
                          <input type="radio" name="decision" value="upheld" required className="size-4" /> Keep the action
                        </label>
                        <label className="flex min-h-11 items-center gap-3">
                          <input type="radio" name="decision" value="overturned" className="size-4" /> Reverse the action
                        </label>
                      </fieldset>
                      <label htmlFor={`decision-${p.id}`} className="block font-medium">
                        Reason the provider will see
                      </label>
                      <textarea id={`decision-${p.id}`} name="decision_reason" required maxLength={1000} className={`${area} min-h-20`} />
                      <Button type="submit" className="min-h-11" disabled={pending}>
                        Send decision
                      </Button>
                    </form>
                  ) : (
                    <p className="text-muted-foreground">Another moderator must decide this: you took the action, asked for the review or belong to the provider.</p>
                  )}
                </article>
              </li>
            ))}
          </ul>
        )}
      </section>
      <section aria-labelledby="recent-heading" className="space-y-3">
        <h2 id="recent-heading" className="text-lg font-semibold text-brand-navy">
          Recent actions
        </h2>
        {lists.actions.length === 0 ? (
          <p className="text-sm">No actions yet.</p>
        ) : (
          <ul className="space-y-2 text-sm">
            {lists.actions.map((a) => (
              <li key={a.id} className="rounded-lg border p-3">
                {a.label} · {a.what} · {a.moderator} · {shortDateTime(a.created_at)}
                <p className="break-words text-muted-foreground">Reason: {a.reason}</p>
              </li>
            ))}
          </ul>
        )}
      </section>
    </div>
  );
}
