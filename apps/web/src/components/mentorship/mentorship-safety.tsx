"use client";

import { useState, type FormEvent } from "react";

import { FormMessage } from "@/components/forms/form-parts";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { ApiError, api, describeError } from "@/lib/api-client";
import {
  MODERATION_ACTION_LABEL,
  REPORT_TARGET_LABEL,
  SECTION_LABEL,
  STAFF_REASON_LABEL,
  shortDateTime,
  type ModerationActionName,
  type ModerationNotice,
  type SafeguardingSection,
  type StaffModeration,
  type StaffReportDetail,
} from "@/lib/mentorship";

import { Section } from "./mentee-mentorship";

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
        e instanceof ApiError && e.status === 422 ? (e.field("reason") ?? e.field("message") ?? e.field("decision") ?? "Please check the form.") : describeError(e);
      setResult({ tone: "error", text });
    } finally {
      setPending(false);
    }
  }
  return { result, pending, run };
}

/* The person's moderation notices (T7, T8) ------------------------------------------------------------------- */

/** "Moderation notices": decisions about the person (or their programme or organisation's materials), and one review request each. */
export function ModerationNotices({ initial }: { initial: ModerationNotice[] }) {
  const [rows, setRows] = useState(initial);
  const { result, pending, run } = useRun();
  const [appealing, setAppealing] = useState<string | null>(null);

  function appeal(e: FormEvent<HTMLFormElement>, id: string) {
    e.preventDefault();
    const message = String(new FormData(e.currentTarget).get("appeal_message") ?? "").trim();
    void run(async () => {
      await api.post(`/mentorship/moderation/${id}/appeal`, { message });
      setRows((await api.get<{ data: ModerationNotice[] }>("/mentorship/moderation")).data);
      setAppealing(null);
      return "Your request for review has been sent. A different moderator will decide, and YTP will tell you.";
    });
  }

  return (
    <Section
      id="moderation-notices"
      title="Moderation notices"
      description="Decisions YTP moderators made about you, your materials or your programmes, with the reason. You can ask once for a decision to be reviewed by a different moderator."
    >
      {result && (
        <div className="mb-4">
          <FormMessage tone={result.tone}>{result.text}</FormMessage>
        </div>
      )}
      {rows.length === 0 ? (
        <p className="text-sm">There are no moderation decisions about you.</p>
      ) : (
        <ul className="space-y-3">
          {rows.map((n) => (
            <li key={n.id}>
              <article aria-label={`${MODERATION_ACTION_LABEL[n.action]}, ${shortDateTime(n.created_at)}`} className="space-y-2 rounded-lg border p-4 text-sm">
                <p className="font-medium">
                  {MODERATION_ACTION_LABEL[n.action]} · {n.what} · {shortDateTime(n.created_at)}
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
                    <form aria-label={`Ask for a review of: ${MODERATION_ACTION_LABEL[n.action]}`} className="space-y-2" onSubmit={(e) => appeal(e, n.id)}>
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
    </Section>
  );
}

/* Staff: one report (T4, T6, T7) ------------------------------------------------------------------------------ */

/** Actions a moderator may take from a report, by what the report is about. */
function actionsFor(r: StaffReportDetail): { action: ModerationActionName; targetId: string; label: string }[] {
  const out: { action: ModerationActionName; targetId: string; label: string }[] = [];
  if (r.subject_id) out.push({ action: "warn_person", targetId: r.subject_id, label: `Warn ${r.subject ?? "the person"}` });
  if (r.target_type === "mentor_profile") {
    out.push(r.target.status === "hidden" ? { action: "restore_profile", targetId: r.target_id, label: "Restore the mentor profile" } : { action: "hide_profile", targetId: r.target_id, label: "Hide the mentor profile" });
  }
  if (r.mentorship) {
    const m = r.mentorship;
    if (m.status === "active" || m.status === "paused") out.push({ action: "suspend_mentorship", targetId: m.id, label: "Suspend the mentorship" });
    if (m.status === "suspended") out.push({ action: "reinstate_mentorship", targetId: m.id, label: "Reinstate the mentorship" });
    if (m.status === "active" || m.status === "paused" || m.status === "suspended") out.push({ action: "end_mentorship", targetId: m.id, label: "End the mentorship" });
  }
  if (r.target_type === "material" && r.target.title !== undefined) {
    out.push(r.target.hidden ? { action: "restore_material", targetId: r.target_id, label: "Restore the material" } : { action: "hide_material", targetId: r.target_id, label: "Hide the material" });
  }
  if ((r.target_type === "programme" || r.target_type === "announcement") && r.programme_id) {
    out.push(
      r.target_type === "programme" && r.target.hidden
        ? { action: "restore_programme", targetId: r.programme_id, label: "Restore the programme" }
        : { action: "hide_programme", targetId: r.programme_id, label: "Hide the programme" },
    );
  }
  return out;
}

export function SafeguardingReport({ initial, canModerate }: { initial: StaffReportDetail; canModerate: boolean }) {
  const [r, setR] = useState(initial);
  const { result, pending, run } = useRun();
  const [open, setOpen] = useState<{ section: SafeguardingSection; data: unknown } | null>(null);
  const reload = async () => setR((await api.get<{ data: StaffReportDetail }>(`/admin/mentorship/safeguarding/reports/${r.id}`)).data);

  function openSection(section: SafeguardingSection) {
    void run(async () => {
      const res = await api.get<{ data: unknown }>(`/admin/mentorship/safeguarding/reports/${r.id}/sections/${section}`);
      setOpen({ section, data: res.data });
      return `${SECTION_LABEL[section]} opened. This view has been recorded.`;
    });
  }

  function act(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const f = new FormData(e.currentTarget);
    const [action, targetId] = String(f.get("moderation_action") ?? "").split("|");
    void run(async () => {
      await api.post("/admin/mentorship/moderation/actions", { action, target_id: targetId, reason: String(f.get("moderation_reason") ?? "").trim(), report_id: r.id });
      await reload();
      setOpen(null);
      return "Done. The person concerned has been told, with your reason.";
    });
  }

  function dismiss() {
    void run(async () => {
      await api.post(`/admin/mentorship/moderation/reports/${r.id}/dismiss`);
      await reload();
      setOpen(null);
      return "The report is closed without action.";
    });
  }

  const actions = actionsFor(r);
  return (
    <div className="space-y-6">
      <Section id="report" title={`${REPORT_TARGET_LABEL[r.target_type]} report`} description={`Received ${shortDateTime(r.created_at)} · ${r.status === "open" ? "Open" : r.status === "actioned" ? "Actioned" : "Dismissed"}`}>
        {result && (
          <div className="mb-4">
            <FormMessage tone={result.tone}>{result.text}</FormMessage>
          </div>
        )}
        <dl className="grid gap-2 text-sm sm:grid-cols-[12rem_1fr]">
          <dt className="font-medium">Reason</dt>
          <dd>{STAFF_REASON_LABEL[r.reason]}</dd>
          <dt className="font-medium">Reported by</dt>
          <dd>{r.reporter} (never shown to the person reported)</dd>
          <dt className="font-medium">About</dt>
          <dd>{r.subject ?? "An organisation's programme or material"}</dd>
          <dt className="font-medium">Details</dt>
          <dd className="break-words whitespace-pre-line">{r.details ?? "None given"}</dd>
          <dt className="font-medium">Other reports</dt>
          <dd>{r.other_reports}</dd>
        </dl>
        <h3 className="mt-5 font-medium">What was reported</h3>
        <dl className="mt-2 grid gap-2 text-sm sm:grid-cols-[12rem_1fr]">
          {Object.entries(r.target).map(([k, v]) => (
            <div key={k} className="contents">
              <dt className="text-muted-foreground">{k.replace(/_/g, " ")}</dt>
              <dd className="break-words">{v === null ? "—" : String(v)}</dd>
            </div>
          ))}
        </dl>
        {r.mentorship && (
          <p className="mt-4 text-sm">
            Mentorship: {r.mentorship.mentor} (mentor) and {r.mentorship.mentee} (mentee) · {r.mentorship.status} · since {shortDateTime(r.mentorship.started_at)}
            {r.mentorship.programme && ` · programme ${r.mentorship.programme}`}
          </p>
        )}
      </Section>

      {r.sections.length > 0 && (
        <Section
          id="safeguarding-sections"
          title="Read the reported mentorship"
          description="Only while the report is open. Each section you open is recorded with your name and the time. Private notes are never available to anyone but their author."
        >
          <div className="flex flex-wrap gap-2">
            {r.sections.map((s) => (
              <Button key={s} type="button" variant="outline" className="min-h-11" disabled={pending} onClick={() => openSection(s)}>
                Open {SECTION_LABEL[s].toLowerCase()}
              </Button>
            ))}
          </div>
          {open && (
            <div className="mt-4 space-y-2">
              <h3 className="font-medium">{SECTION_LABEL[open.section]}</h3>
              <SectionContent section={open.section} data={open.data} />
            </div>
          )}
        </Section>
      )}

      {canModerate && r.status === "open" && (
        <Section id="moderate" title="Decide" description="Every action needs a reason. The person concerned sees it and can ask once for a review by a different moderator.">
          <form aria-label="Take a moderation action" className="space-y-3 text-sm" onSubmit={act}>
            <div className="space-y-1">
              <label htmlFor="moderation-action" className="font-medium">
                Action
              </label>
              <select id="moderation-action" name="moderation_action" className={select} required>
                {actions.map((a) => (
                  <option key={a.action} value={`${a.action}|${a.targetId}`}>
                    {a.label}
                  </option>
                ))}
              </select>
            </div>
            <div className="space-y-1">
              <label htmlFor="moderation-reason" className="font-medium">
                Reason the person will see
              </label>
              <textarea id="moderation-reason" name="moderation_reason" required maxLength={1000} className={`${area} min-h-24`} />
            </div>
            <div className="flex flex-wrap gap-3">
              <Button type="submit" className="min-h-11" disabled={pending || actions.length === 0}>
                Take this action
              </Button>
              <Button type="button" variant="outline" className="min-h-11" disabled={pending} onClick={dismiss}>
                Close without action
              </Button>
            </div>
          </form>
        </Section>
      )}

      {r.actions.length > 0 && (
        <Section id="history" title="Earlier decisions">
          <ul className="space-y-2 text-sm">
            {r.actions.map((a) => (
              <li key={a.id} className="rounded-md border p-3">
                {MODERATION_ACTION_LABEL[a.action]} · {shortDateTime(a.created_at)} · by {a.moderator}
                <p className="break-words text-muted-foreground">{a.reason}</p>
              </li>
            ))}
          </ul>
        </Section>
      )}

      {r.views && r.views.length > 0 && (
        <Section id="access-log" title="Who opened this mentorship">
          <ul className="space-y-1 text-sm">
            {r.views.map((v, i) => (
              <li key={i}>
                {SECTION_LABEL[v.section]} · {v.viewer} · {shortDateTime(v.viewed_at)}
              </li>
            ))}
          </ul>
        </Section>
      )}
    </div>
  );
}

/** Shows a section's rows plainly; text fields keep their line breaks. */
function SectionContent({ section, data }: { section: SafeguardingSection; data: unknown }) {
  const rows: Record<string, unknown>[] = Array.isArray(data)
    ? (data as Record<string, unknown>[])
    : [...(((data as { agreements?: Record<string, unknown>[] }).agreements ?? []) as Record<string, unknown>[]), ...(((data as { goals?: Record<string, unknown>[] }).goals ?? []) as Record<string, unknown>[])];
  if (rows.length === 0) return <p className="text-sm text-muted-foreground">Nothing in this section.</p>;
  return (
    <ol aria-label={SECTION_LABEL[section]} className="max-h-[32rem] space-y-2 overflow-y-auto text-sm">
      {rows.map((row, i) => (
        <li key={i} className="rounded-md border p-3">
          {Object.entries(row).map(([k, v]) => (
            <p key={k} className="break-words whitespace-pre-line">
              <span className="text-muted-foreground">{k.replace(/_/g, " ")}: </span>
              {v === null || v === undefined ? "—" : typeof v === "object" ? JSON.stringify(v) : String(v)}
            </p>
          ))}
        </li>
      ))}
    </ol>
  );
}

/* Staff: appeals (T8) -------------------------------------------------------------------------------------------- */

export function MentorshipAppeals({ initial }: { initial: StaffModeration }) {
  const [data, setData] = useState(initial);
  const { result, pending, run } = useRun();

  function decide(e: FormEvent<HTMLFormElement>, id: string) {
    e.preventDefault();
    const f = new FormData(e.currentTarget);
    void run(async () => {
      await api.post(`/admin/mentorship/moderation/appeals/${id}/decide`, { decision: f.get("appeal_decision"), reason: String(f.get("appeal_reason") ?? "").trim() });
      setData((await api.get<{ data: StaffModeration }>("/admin/mentorship/moderation")).data);
      return "Decided. The person has been told.";
    });
  }

  return (
    <div className="space-y-6">
      <Section id="appeals" title="Requests for review" description="Decided by a moderator who did not take the action and is not part of the organisation concerned.">
        {result && (
          <div className="mb-4">
            <FormMessage tone={result.tone}>{result.text}</FormMessage>
          </div>
        )}
        {data.appeals.length === 0 ? (
          <p className="text-sm">No requests for review are waiting.</p>
        ) : (
          <ul className="space-y-3">
            {data.appeals.map((p) => (
              <li key={p.id}>
                <article aria-label={`Request for review from ${p.submitted_by}`} className="space-y-2 rounded-lg border p-4 text-sm">
                  <p className="font-medium">
                    {MODERATION_ACTION_LABEL[p.action.action]} · {p.action.what} · by {p.action.moderator} on {shortDateTime(p.action.created_at)}
                  </p>
                  <p className="break-words">Reason given: {p.action.reason}</p>
                  <p className="break-words">
                    {p.submitted_by} asks: {p.message}
                  </p>
                  {p.can_decide ? (
                    <form aria-label={`Decide the request from ${p.submitted_by}`} className="space-y-2" onSubmit={(e) => decide(e, p.id)}>
                      <fieldset className="flex flex-wrap gap-4">
                        <legend className="mb-1 font-medium">Decision</legend>
                        <label className="flex min-h-11 items-center gap-2">
                          <input type="radio" name="appeal_decision" value="upheld" required className="size-5" /> Keep the action
                        </label>
                        <label className="flex min-h-11 items-center gap-2">
                          <input type="radio" name="appeal_decision" value="overturned" className="size-5" /> Reverse the action
                        </label>
                      </fieldset>
                      <label htmlFor={`appeal-reason-${p.id}`} className="block font-medium">
                        Reason for your decision
                      </label>
                      <textarea id={`appeal-reason-${p.id}`} name="appeal_reason" required maxLength={1000} className={`${area} min-h-20`} />
                      <Button type="submit" className="min-h-11" disabled={pending}>
                        Send decision
                      </Button>
                    </form>
                  ) : (
                    <p className="text-muted-foreground">Another moderator must decide this one.</p>
                  )}
                </article>
              </li>
            ))}
          </ul>
        )}
      </Section>
      <Section id="recent-actions" title="Recent decisions">
        {data.actions.length === 0 ? (
          <p className="text-sm">No decisions yet.</p>
        ) : (
          <ul className="space-y-2 text-sm">
            {data.actions.map((a) => (
              <li key={a.id} className="rounded-md border p-3">
                {MODERATION_ACTION_LABEL[a.action]} · {a.what} · {shortDateTime(a.created_at)} · by {a.moderator}
                <p className="break-words text-muted-foreground">{a.reason}</p>
              </li>
            ))}
          </ul>
        )}
      </Section>
    </div>
  );
}
