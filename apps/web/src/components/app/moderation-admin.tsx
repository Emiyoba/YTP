"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { useState, type FormEvent, type ReactNode } from "react";

import { FormMessage } from "@/components/forms/form-parts";
import { Button } from "@/components/ui/button";
import { Label } from "@/components/ui/label";
import { ApiError, api, describeError } from "@/lib/api-client";
import type { IdentityNoticeView, ModerationAppealView, ModerationRestriction, RedactionRequestView } from "@/lib/auth/types";

/**
 * Moderator screens for custom-entry moderation (checkpoint 4.3 P7, M2_PLAN
 * §1c). Web-only: every rule is enforced by the existing API. The review
 * queue is pseudonymous; identity is shown only after a documented reveal and
 * only in this browser view (never stored by the page).
 */

export const restrictionReasons = [
  { value: "abusive", label: "Abusive or insulting" },
  { value: "discriminatory", label: "Discriminatory or hateful" },
  { value: "sexually_explicit", label: "Sexually explicit" },
  { value: "threatening", label: "Threatening" },
  { value: "other", label: "Other unlawful or harmful content" },
] as const;

export const redactionReasons = [
  { value: "legal_requirement", label: "Legal requirement" },
  { value: "operational_requirement", label: "Operational requirement" },
  { value: "data_subject_request", label: "Data-subject request" },
] as const;

const appealStatuses: Record<ModerationAppealView["status"], string> = {
  pending: "Waiting for a decision",
  upheld: "Restriction kept",
  exception_granted: "Exception granted",
  withdrawn: "Withdrawn",
  superseded: "Superseded",
};

export const OWNER_NOTE_REMINDER = "Visible to the user. Do not include internal discussion, personal information or security details.";

const labelOf = (list: readonly { value: string; label: string }[], value: string | null | undefined) =>
  list.find((i) => i.value === value)?.label ?? value ?? "—";

const dateTime = (iso: string | null) =>
  iso ? new Intl.DateTimeFormat("en-GB", { dateStyle: "medium", timeStyle: "short", timeZone: "Africa/Lusaka" }).format(new Date(iso)) : "—";

/* ------------------------------------------------------------------ */
/* Shared pieces                                                       */
/* ------------------------------------------------------------------ */

const navLinks = [
  { href: "/app/admin/moderation", label: "Restrictions" },
  { href: "/app/admin/moderation/reviews", label: "Review requests" },
  { href: "/app/admin/moderation/identity-notices", label: "Identity notices" },
  { href: "/app/admin/moderation/redactions", label: "Redaction requests" },
] as const;

export function ModerationNav({ current }: { current: (typeof navLinks)[number]["href"] }) {
  return (
    <nav aria-label="Moderation" className="flex flex-wrap gap-2 text-sm">
      {navLinks.map((l) => (
        <Link
          key={l.href}
          href={l.href}
          aria-current={l.href === current ? "page" : undefined}
          className="inline-flex min-h-11 items-center rounded-full border px-3 aria-[current=page]:border-primary aria-[current=page]:text-primary"
        >
          {l.label}
        </Link>
      ))}
    </nav>
  );
}

type FieldSpec =
  | { name: string; label: string; kind: "textarea"; max: number; min?: number; hint?: string; required?: boolean }
  | { name: string; label: string; kind: "text"; max: number; hint?: string; required?: boolean }
  | { name: string; label: string; kind: "select"; options: readonly { value: string; label: string }[]; required?: boolean }
  | { name: string; label: string; kind: "checkbox"; hint?: string; errorShownElsewhere?: boolean };

/**
 * A small confirm-style action form. Values are sent as typed; the API
 * validates everything. Field errors are linked to their inputs; other errors
 * (403/409) are shown as the API's message.
 */
export function ActionForm({
  id,
  title,
  fields,
  submitLabel,
  destructive = false,
  intro,
  toBody = (v) => v,
  onSubmit,
  onCancel,
}: {
  id: string;
  title: string;
  fields: FieldSpec[];
  submitLabel: string;
  destructive?: boolean;
  intro?: ReactNode;
  toBody?: (values: Record<string, string | boolean>) => Record<string, unknown>;
  onSubmit: (body: Record<string, unknown>) => Promise<void>;
  onCancel: () => void;
}) {
  const [errors, setErrors] = useState<ApiError | null>(null);
  const [message, setMessage] = useState<string | null>(null);
  const [pending, setPending] = useState(false);

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    const values: Record<string, string | boolean> = {};
    for (const f of fields) values[f.name] = f.kind === "checkbox" ? form.get(f.name) === "on" : String(form.get(f.name) ?? "");
    setPending(true);
    setErrors(null);
    setMessage(null);
    try {
      await onSubmit(toBody(values));
    } catch (e) {
      if (e instanceof ApiError && e.status === 422) {
        setErrors(e);
        setMessage("Please correct the highlighted fields.");
      } else {
        setMessage(describeError(e));
      }
      setPending(false);
    }
  }

  return (
    <form aria-label={title} onSubmit={submit} noValidate className="mt-3 space-y-3 rounded-lg border bg-background p-4">
      <p className="font-medium">{title}</p>
      {intro}
      {message && <FormMessage tone="error">{message}</FormMessage>}
      {fields.map((f) => {
        const fid = `${id}-${f.name}`;
        const error = f.kind === "checkbox" && f.errorShownElsewhere ? undefined : (errors?.field(f.name) ?? errors?.field(f.name.replace("delay_", "delay_notice.")));
        const described = [error ? `${fid}-error` : null, "hint" in f && f.hint ? `${fid}-hint` : null].filter(Boolean).join(" ") || undefined;
        return (
          <div key={f.name} className="space-y-1.5">
            {f.kind === "checkbox" ? (
              <label className="flex min-h-11 items-center gap-2 text-sm">
                <input id={fid} type="checkbox" name={f.name} aria-describedby={described} className="size-4 accent-primary" />
                {f.label}
              </label>
            ) : (
              <Label htmlFor={fid}>{f.label}</Label>
            )}
            {f.kind === "textarea" && (
              <textarea id={fid} name={f.name} rows={3} maxLength={f.max} aria-invalid={error ? true : undefined} aria-describedby={described} className="w-full rounded-md border bg-background p-2 text-sm" />
            )}
            {f.kind === "text" && (
              <input id={fid} name={f.name} maxLength={f.max} aria-invalid={error ? true : undefined} aria-describedby={described} className="h-10 w-full rounded-md border bg-background px-2 text-sm" />
            )}
            {f.kind === "select" && (
              <select id={fid} name={f.name} defaultValue="" aria-invalid={error ? true : undefined} aria-describedby={described} className="h-10 w-full rounded-md border bg-background px-2 text-sm">
                <option value="">Choose…</option>
                {f.options.map((o) => (
                  <option key={o.value} value={o.value}>
                    {o.label}
                  </option>
                ))}
              </select>
            )}
            {"hint" in f && f.hint && (
              <p id={`${fid}-hint`} className="text-xs text-muted-foreground">
                {f.hint}
              </p>
            )}
            {error && (
              <p id={`${fid}-error`} className="text-sm text-destructive">
                {error}
              </p>
            )}
          </div>
        );
      })}
      <div className="flex flex-wrap gap-2">
        <Button type="submit" variant={destructive ? "destructive" : "default"} disabled={pending}>
          {pending ? "Saving…" : submitLabel}
        </Button>
        <Button type="button" variant="outline" onClick={onCancel}>
          Cancel
        </Button>
      </div>
    </form>
  );
}

/** Empty text becomes null so optional fields are omitted from the record. */
const opt = (v: string | boolean | undefined) => (typeof v === "string" && v.trim() !== "" ? v : null);

function useAction() {
  const router = useRouter();
  const [open, setOpen] = useState<string | null>(null);
  const [notice, setNotice] = useState<string | null>(null);
  return {
    open,
    notice,
    toggle: (key: string) => {
      setNotice(null);
      setOpen((o) => (o === key ? null : key));
    },
    done: (text: string) => {
      setOpen(null);
      setNotice(text);
      router.refresh();
    },
    close: () => setOpen(null),
  };
}

/* ------------------------------------------------------------------ */
/* Restrictions                                                        */
/* ------------------------------------------------------------------ */

export function RestrictionsManager({ rows, status }: { rows: ModerationRestriction[]; status: "active" | "lifted" }) {
  const a = useAction();
  const [overlap, setOverlap] = useState<string | null>(null);

  return (
    <div className="space-y-6">
      {a.notice && <FormMessage tone="success">{a.notice}</FormMessage>}

      {status === "active" &&
        (a.open === "new" ? (
          <ActionForm
            id="new-restriction"
            title="Restrict a wording"
            intro={
              <>
                <p className="text-sm text-muted-foreground">
                  Applies to custom entries with exactly this wording. Owners keep their entry, see a neutral notice and can request a review.
                </p>
                {overlap && (
                  <FormMessage tone="error">
                    {overlap} Tick the confirmation below to restrict it anyway.
                  </FormMessage>
                )}
              </>
            }
            fields={[
              { name: "kind", label: "Applies to", kind: "select", options: [{ value: "skill", label: "Custom skills" }, { value: "language", label: "Custom languages" }] },
              { name: "term", label: "Exact wording", kind: "text", max: 80 },
              { name: "reason", label: "Reason", kind: "select", options: restrictionReasons },
              { name: "internal_note", label: "Internal note (optional, moderators only)", kind: "textarea", max: 500 },
              ...(overlap ? [{ name: "confirm_catalogue_overlap", label: "I understand: the catalogue entry and its aliases are not affected", kind: "checkbox", errorShownElsewhere: true } as const] : []),
            ]}
            submitLabel="Restrict wording"
            toBody={(v) => ({ kind: opt(v.kind), term: v.term, reason: opt(v.reason), internal_note: opt(v.internal_note), confirm_catalogue_overlap: v.confirm_catalogue_overlap === true })}
            onSubmit={async (body) => {
              try {
                await api.post("/admin/moderation/restrictions", body);
                setOverlap(null);
                a.done("Restriction saved.");
              } catch (e) {
                const warning = e instanceof ApiError ? e.field("confirm_catalogue_overlap") : undefined;
                if (warning) setOverlap(warning);
                throw e;
              }
            }}
            onCancel={() => {
              setOverlap(null);
              a.close();
            }}
          />
        ) : (
          <Button type="button" onClick={() => a.toggle("new")}>
            Restrict a wording
          </Button>
        ))}

      {rows.length === 0 ? (
        <p className="rounded-xl border border-dashed p-6 text-center text-sm text-muted-foreground">
          {status === "active" ? "No active restrictions." : "No lifted restrictions."}
        </p>
      ) : (
        <ul className="space-y-3" aria-label={status === "active" ? "Active restrictions" : "Lifted restrictions"}>
          {rows.map((r) => (
            <li key={r.id} className="rounded-xl border bg-card p-4">
              <p className="font-semibold break-words">“{r.term}”</p>
              <p className="text-sm text-muted-foreground">
                {r.kind === "skill" ? "Custom skills" : "Custom languages"} · {labelOf(restrictionReasons, r.reason)} · restricted {dateTime(r.restricted_at)}
                {r.lifted_at && ` · lifted ${dateTime(r.lifted_at)}`}
              </p>
              {r.internal_note && <p className="mt-1 text-sm">Internal note: {r.internal_note}</p>}
              {r.reason_history.length > 0 && (
                <details className="mt-2 text-sm">
                  <summary className="cursor-pointer">Reason history ({r.reason_history.length})</summary>
                  <ul className="mt-1 space-y-1">
                    {r.reason_history.map((h, i) => (
                      <li key={i}>
                        {labelOf(restrictionReasons, h.previous_reason)} → {labelOf(restrictionReasons, h.new_reason)} ({dateTime(h.changed_at)}): {h.rationale}
                      </li>
                    ))}
                  </ul>
                </details>
              )}
              {r.status === "active" && (
                <div className="mt-3 flex flex-wrap gap-2">
                  <Button type="button" size="sm" variant="outline" aria-expanded={a.open === `reason-${r.id}`} onClick={() => a.toggle(`reason-${r.id}`)} aria-label={`Correct the reason for ${r.term}`}>
                    Correct reason
                  </Button>
                  <Button type="button" size="sm" variant="outline" aria-expanded={a.open === `lift-${r.id}`} onClick={() => a.toggle(`lift-${r.id}`)} aria-label={`Lift the restriction on ${r.term}`}>
                    Lift
                  </Button>
                </div>
              )}
              {a.open === `reason-${r.id}` && (
                <ActionForm
                  id={`reason-${r.id}`}
                  title="Correct the reason"
                  intro={<p className="text-sm text-muted-foreground">The restriction stays in force and keeps its history. Existing exceptions are not affected.</p>}
                  fields={[
                    { name: "reason", label: "New reason", kind: "select", options: restrictionReasons.filter((o) => o.value !== r.reason) },
                    { name: "rationale", label: "Rationale", kind: "textarea", max: 500 },
                  ]}
                  submitLabel="Save reason"
                  toBody={(v) => ({ reason: opt(v.reason), rationale: v.rationale })}
                  onSubmit={async (body) => {
                    await api.post(`/admin/moderation/restrictions/${r.id}/correct-reason`, body);
                    a.done("Reason corrected.");
                  }}
                  onCancel={a.close}
                />
              )}
              {a.open === `lift-${r.id}` && (
                <ActionForm
                  id={`lift-${r.id}`}
                  title="Lift this restriction"
                  intro={<p className="text-sm text-muted-foreground">Entries with this wording become visible to others again.</p>}
                  fields={[{ name: "internal_note", label: "Internal note (optional, moderators only)", kind: "textarea", max: 500 }]}
                  submitLabel="Lift restriction"
                  destructive
                  toBody={(v) => ({ confirm: true, internal_note: opt(v.internal_note) })}
                  onSubmit={async (body) => {
                    await api.post(`/admin/moderation/restrictions/${r.id}/lift`, body);
                    a.done("Restriction lifted.");
                  }}
                  onCancel={a.close}
                />
              )}
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}

/* ------------------------------------------------------------------ */
/* Review requests (appeals)                                           */
/* ------------------------------------------------------------------ */

type Identity = { first_name: string; last_name: string; email: string };

export function ReviewQueue({ rows }: { rows: ModerationAppealView[] }) {
  const a = useAction();
  const [revealed, setRevealed] = useState<Record<string, Identity>>({});

  if (rows.length === 0) {
    return (
      <>
        {a.notice && <FormMessage tone="success">{a.notice}</FormMessage>}
        <p className="rounded-xl border border-dashed p-6 text-center text-sm text-muted-foreground">No review requests here.</p>
      </>
    );
  }

  return (
    <div className="space-y-4">
      {a.notice && <FormMessage tone="success">{a.notice}</FormMessage>}
      <ul className="space-y-3" aria-label="Review requests">
        {rows.map((r) => {
          const identity = revealed[r.id];
          const decided = r.status === "upheld" || r.status === "exception_granted";
          return (
            <li key={r.id} className="rounded-xl border bg-card p-4">
              <div className="flex flex-wrap items-baseline justify-between gap-2">
                <p className="font-semibold">Case {r.case_reference}</p>
                <p className="text-sm">{appealStatuses[r.status] ?? "Status unavailable"}</p>
              </div>
              <dl className="mt-2 grid gap-1 text-sm sm:grid-cols-[11rem_1fr]">
                <dt className="text-muted-foreground">Entry</dt>
                <dd>
                  Custom {r.entry_type}
                  {r.entry_removed && " (entry no longer exists)"}
                </dd>
                <dt className="text-muted-foreground">Wording</dt>
                <dd className="break-words">{r.wording_redacted ? "Wording redacted from this review" : `“${r.wording ?? ""}”`}</dd>
                <dt className="text-muted-foreground">Restriction reason</dt>
                <dd>{r.restriction ? `${labelOf(restrictionReasons, r.restriction.reason)}${r.restriction.status === "lifted" ? " (since lifted)" : ""}` : "—"}</dd>
                <dt className="text-muted-foreground">Message from the user</dt>
                <dd className="whitespace-pre-line break-words">{r.message ?? "No message."}</dd>
                <dt className="text-muted-foreground">Submitted</dt>
                <dd>{dateTime(r.submitted_at)}</dd>
                {r.decided_at && (
                  <>
                    <dt className="text-muted-foreground">Decided</dt>
                    <dd>{dateTime(r.decided_at)}</dd>
                  </>
                )}
                {r.decision_note_for_owner && (
                  <>
                    <dt className="text-muted-foreground">Note shown to the user</dt>
                    <dd className="break-words">{r.decision_note_for_owner}</dd>
                  </>
                )}
                {r.internal_note && (
                  <>
                    <dt className="text-muted-foreground">Internal note</dt>
                    <dd className="break-words">{r.internal_note}</dd>
                  </>
                )}
              </dl>
              {r.history.length > 0 && (
                <details className="mt-2 text-sm">
                  <summary className="cursor-pointer">Earlier reviews of this entry ({r.history.length})</summary>
                  <ul className="mt-1 space-y-1">
                    {r.history.map((h) => (
                      <li key={h.case_reference}>
                        {h.case_reference}: {appealStatuses[h.status as ModerationAppealView["status"]] ?? "Status unavailable"} ({dateTime(h.submitted_at)})
                      </li>
                    ))}
                  </ul>
                </details>
              )}

              {identity && (
                <div role="status" className="mt-3 rounded-lg border border-primary/40 bg-secondary p-3 text-sm">
                  <p className="font-medium">Identity (access recorded)</p>
                  <p>
                    {identity.first_name} {identity.last_name}, {identity.email}
                  </p>
                </div>
              )}

              <div className="mt-3 flex flex-wrap gap-2">
                {r.status === "pending" && (
                  <>
                    <Button type="button" size="sm" variant="outline" aria-expanded={a.open === `uphold-${r.id}`} onClick={() => a.toggle(`uphold-${r.id}`)} aria-label={`Keep the restriction for case ${r.case_reference}`}>
                      Keep restriction
                    </Button>
                    <Button type="button" size="sm" variant="outline" aria-expanded={a.open === `grant-${r.id}`} onClick={() => a.toggle(`grant-${r.id}`)} aria-label={`Grant an exception for case ${r.case_reference}`}>
                      Grant exception
                    </Button>
                  </>
                )}
                {!identity && !r.entry_removed && (
                  <Button type="button" size="sm" variant="ghost" aria-expanded={a.open === `reveal-${r.id}`} onClick={() => a.toggle(`reveal-${r.id}`)} aria-label={`Reveal identity for case ${r.case_reference}`}>
                    Reveal identity
                  </Button>
                )}
                {decided && !r.wording_redacted && (
                  <Button type="button" size="sm" variant="ghost" aria-expanded={a.open === `redact-${r.id}`} onClick={() => a.toggle(`redact-${r.id}`)} aria-label={`Request redaction for case ${r.case_reference}`}>
                    Request redaction
                  </Button>
                )}
              </div>

              {a.open === `uphold-${r.id}` && (
                <ActionForm
                  id={`uphold-${r.id}`}
                  title="Keep the restriction"
                  intro={<p className="text-sm text-muted-foreground">The entry stays hidden from others. The restriction itself is not changed.</p>}
                  fields={[
                    { name: "decision_note_for_owner", label: "Note for the user (optional)", kind: "textarea", max: 500, hint: OWNER_NOTE_REMINDER },
                    { name: "internal_note", label: "Internal note (optional, moderators only)", kind: "textarea", max: 500 },
                  ]}
                  submitLabel="Keep restriction"
                  toBody={(v) => ({ decision_note_for_owner: opt(v.decision_note_for_owner), internal_note: opt(v.internal_note) })}
                  onSubmit={async (body) => {
                    await api.post(`/admin/moderation/appeals/${r.id}/uphold`, body);
                    a.done(`Case ${r.case_reference}: restriction kept.`);
                  }}
                  onCancel={a.close}
                />
              )}
              {a.open === `grant-${r.id}` && (
                <ActionForm
                  id={`grant-${r.id}`}
                  title="Grant an exception"
                  intro={<p className="text-sm text-muted-foreground">This entry becomes visible to others while its wording stays the same. The global restriction is not lifted.</p>}
                  fields={[
                    { name: "rationale", label: "Rationale (required, moderators only)", kind: "textarea", max: 500 },
                    { name: "decision_note_for_owner", label: "Note for the user (optional)", kind: "textarea", max: 500, hint: OWNER_NOTE_REMINDER },
                    { name: "internal_note", label: "Internal note (optional, moderators only)", kind: "textarea", max: 500 },
                  ]}
                  submitLabel="Grant exception"
                  toBody={(v) => ({ rationale: v.rationale, decision_note_for_owner: opt(v.decision_note_for_owner), internal_note: opt(v.internal_note) })}
                  onSubmit={async (body) => {
                    await api.post(`/admin/moderation/appeals/${r.id}/grant-exception`, body);
                    a.done(`Case ${r.case_reference}: exception granted.`);
                  }}
                  onCancel={a.close}
                />
              )}
              {a.open === `reveal-${r.id}` && (
                <ActionForm
                  id={`reveal-${r.id}`}
                  title="Reveal the user's identity"
                  intro={
                    <p className="text-sm text-muted-foreground">
                      Only when genuinely needed for this case. Your reason is recorded and audited, and the user is told that their identity was accessed unless you
                      delay the notice for a legal or safety reason.
                    </p>
                  }
                  fields={[
                    { name: "reason", label: "Reason (10 to 500 characters)", kind: "textarea", max: 500 },
                    { name: "delay_basis", label: "Delay the notice to the user (optional)", kind: "select", options: [{ value: "legal", label: "Legal reason" }, { value: "safety", label: "Safety reason" }] },
                    { name: "delay_reason", label: "Reason for the delay (needed if delaying)", kind: "textarea", max: 500 },
                  ]}
                  submitLabel="Reveal identity"
                  toBody={(v) => ({
                    reason: v.reason,
                    ...(opt(v.delay_basis) ? { delay_notice: { basis: v.delay_basis, reason: v.delay_reason } } : {}),
                  })}
                  onSubmit={async (body) => {
                    const res = await api.post<{ data: { identity: Identity } }>(`/admin/moderation/appeals/${r.id}/reveal-identity`, body);
                    setRevealed((m) => ({ ...m, [r.id]: res.data.identity }));
                    a.close();
                  }}
                  onCancel={a.close}
                />
              )}
              {a.open === `redact-${r.id}` && (
                <ActionForm
                  id={`redact-${r.id}`}
                  title="Request redaction of the wording"
                  intro={
                    <p className="text-sm text-muted-foreground">
                      A different super administrator must approve it. Only this review&apos;s copy of the wording is removed; the user&apos;s entry, the restriction
                      record and any exception are not changed.
                    </p>
                  }
                  fields={[
                    { name: "redaction_reason", label: "Reason", kind: "select", options: redactionReasons },
                    { name: "request_rationale", label: "Rationale (10 to 500 characters)", kind: "textarea", max: 500 },
                  ]}
                  submitLabel="Send request"
                  toBody={(v) => ({ redaction_reason: opt(v.redaction_reason), request_rationale: v.request_rationale })}
                  onSubmit={async (body) => {
                    await api.post(`/admin/moderation/appeals/${r.id}/redaction-requests`, body);
                    a.done(`Case ${r.case_reference}: redaction requested.`);
                  }}
                  onCancel={a.close}
                />
              )}
            </li>
          );
        })}
      </ul>
    </div>
  );
}

/* ------------------------------------------------------------------ */
/* Identity notices                                                    */
/* ------------------------------------------------------------------ */

const noticeStatuses: Record<IdentityNoticeView["notice_status"], string> = {
  delayed: "Notice delayed",
  sent: "Notice sent",
  not_deliverable: "Not deliverable (account removed)",
};

export function IdentityNotices({ rows }: { rows: IdentityNoticeView[] }) {
  const a = useAction();
  return (
    <div className="space-y-4">
      {a.notice && <FormMessage tone="success">{a.notice}</FormMessage>}
      {rows.length === 0 ? (
        <p className="rounded-xl border border-dashed p-6 text-center text-sm text-muted-foreground">No identity notices here.</p>
      ) : (
        <ul className="space-y-3" aria-label="Identity notices">
          {rows.map((n) => (
            <li key={n.id} className="rounded-xl border bg-card p-4">
              <div className="flex flex-wrap items-baseline justify-between gap-2">
                <p className="font-semibold">Case {n.case_reference ?? "—"}</p>
                <p className="text-sm">
                  {noticeStatuses[n.notice_status] ?? "Status unavailable"}
                  {n.review_due_soon && <span className="ml-2 font-semibold text-destructive">Review due soon</span>}
                </p>
              </div>
              <dl className="mt-2 grid gap-1 text-sm sm:grid-cols-[11rem_1fr]">
                <dt className="text-muted-foreground">Accessed</dt>
                <dd>{dateTime(n.accessed_at)}</dd>
                <dt className="text-muted-foreground">Reason for access</dt>
                <dd className="break-words">{n.reason}</dd>
                {n.delay_basis && (
                  <>
                    <dt className="text-muted-foreground">Delay basis</dt>
                    <dd>
                      {n.delay_basis === "legal" ? "Legal" : "Safety"}
                      {n.delay_reason && `: ${n.delay_reason}`}
                    </dd>
                  </>
                )}
                {n.delay_review_due_at && (
                  <>
                    <dt className="text-muted-foreground">Review due</dt>
                    <dd>{dateTime(n.delay_review_due_at)}</dd>
                  </>
                )}
                {n.notified_at && (
                  <>
                    <dt className="text-muted-foreground">User notified</dt>
                    <dd>{dateTime(n.notified_at)}</dd>
                  </>
                )}
              </dl>
              {n.notice_status === "delayed" && (
                <div className="mt-3 flex flex-wrap gap-2">
                  <Button type="button" size="sm" variant="outline" aria-expanded={a.open === `renew-${n.id}`} onClick={() => a.toggle(`renew-${n.id}`)} aria-label={`Renew the delay for case ${n.case_reference ?? ""}`}>
                    Renew delay
                  </Button>
                  <Button type="button" size="sm" variant="outline" aria-expanded={a.open === `release-${n.id}`} onClick={() => a.toggle(`release-${n.id}`)} aria-label={`Send the notice now for case ${n.case_reference ?? ""}`}>
                    Send notice now
                  </Button>
                </div>
              )}
              {a.open === `renew-${n.id}` && (
                <ActionForm
                  id={`renew-${n.id}`}
                  title="Renew the delay"
                  intro={<p className="text-sm text-muted-foreground">Only before the review deadline, and only while the legal or safety reason still applies.</p>}
                  fields={[
                    { name: "basis", label: "Basis", kind: "select", options: [{ value: "legal", label: "Legal reason" }, { value: "safety", label: "Safety reason" }] },
                    { name: "justification", label: "Justification", kind: "textarea", max: 500 },
                  ]}
                  submitLabel="Renew delay"
                  toBody={(v) => ({ basis: opt(v.basis), justification: v.justification })}
                  onSubmit={async (body) => {
                    await api.post(`/admin/moderation/identity-notices/${n.id}/renew`, body);
                    a.done("Delay renewed.");
                  }}
                  onCancel={a.close}
                />
              )}
              {a.open === `release-${n.id}` && (
                <ActionForm
                  id={`release-${n.id}`}
                  title="Send the notice to the user now"
                  fields={[]}
                  submitLabel="Send notice"
                  onSubmit={async () => {
                    await api.post(`/admin/moderation/identity-notices/${n.id}/release`, {});
                    a.done("Notice sent to the user.");
                  }}
                  onCancel={a.close}
                />
              )}
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}

/* ------------------------------------------------------------------ */
/* Redaction requests                                                  */
/* ------------------------------------------------------------------ */

const redactionStatuses: Record<RedactionRequestView["status"], string> = {
  pending: "Waiting for approval",
  approved: "Approved: wording redacted",
  rejected: "Rejected",
  cancelled: "Cancelled",
};

export function RedactionRequests({ rows, userId, canDecide }: { rows: RedactionRequestView[]; userId: string; canDecide: boolean }) {
  const a = useAction();
  return (
    <div className="space-y-4">
      {a.notice && <FormMessage tone="success">{a.notice}</FormMessage>}
      {rows.length === 0 ? (
        <p className="rounded-xl border border-dashed p-6 text-center text-sm text-muted-foreground">No redaction requests here.</p>
      ) : (
        <ul className="space-y-3" aria-label="Redaction requests">
          {rows.map((r) => {
            const mine = r.requested_by?.id === userId;
            const pending = r.status === "pending";
            return (
              <li key={r.id} className="rounded-xl border bg-card p-4">
                <div className="flex flex-wrap items-baseline justify-between gap-2">
                  <p className="font-semibold">Case {r.case_reference ?? "—"}</p>
                  <p className="text-sm">{redactionStatuses[r.status] ?? "Status unavailable"}</p>
                </div>
                <dl className="mt-2 grid gap-1 text-sm sm:grid-cols-[11rem_1fr]">
                  <dt className="text-muted-foreground">Reason</dt>
                  <dd>{labelOf(redactionReasons, r.redaction_reason)}</dd>
                  <dt className="text-muted-foreground">Rationale</dt>
                  <dd className="break-words">{r.request_rationale}</dd>
                  <dt className="text-muted-foreground">Requested by</dt>
                  <dd>
                    {r.requested_by?.name ?? "—"}
                    {mine && " (you)"}, {dateTime(r.requested_at)}
                  </dd>
                  {r.decided_by && (
                    <>
                      <dt className="text-muted-foreground">Decided by</dt>
                      <dd>
                        {r.decided_by.name ?? "—"}, {dateTime(r.decided_at)}
                      </dd>
                    </>
                  )}
                  {r.decision_rationale && (
                    <>
                      <dt className="text-muted-foreground">Decision rationale</dt>
                      <dd className="break-words">{r.decision_rationale}</dd>
                    </>
                  )}
                </dl>
                {pending && canDecide && !mine && r.approval_available === false && (
                  <p className="mt-2 text-sm text-muted-foreground">You cannot decide this request.</p>
                )}
                {pending && (
                  <div className="mt-3 flex flex-wrap gap-2">
                    {canDecide && !mine && r.approval_available !== false && (
                      <>
                        <Button type="button" size="sm" variant="outline" aria-expanded={a.open === `approve-${r.id}`} onClick={() => a.toggle(`approve-${r.id}`)} aria-label={`Approve redaction for case ${r.case_reference ?? ""}`}>
                          Approve
                        </Button>
                        <Button type="button" size="sm" variant="outline" aria-expanded={a.open === `reject-${r.id}`} onClick={() => a.toggle(`reject-${r.id}`)} aria-label={`Reject redaction for case ${r.case_reference ?? ""}`}>
                          Reject
                        </Button>
                      </>
                    )}
                    {mine && (
                      <Button type="button" size="sm" variant="ghost" aria-expanded={a.open === `cancel-${r.id}`} onClick={() => a.toggle(`cancel-${r.id}`)} aria-label={`Cancel your redaction request for case ${r.case_reference ?? ""}`}>
                        Cancel request
                      </Button>
                    )}
                  </div>
                )}
                {(["approve", "reject"] as const).map(
                  (decision) =>
                    a.open === `${decision}-${r.id}` && (
                      <ActionForm
                        key={decision}
                        id={`${decision}-${r.id}`}
                        title={decision === "approve" ? "Approve the redaction" : "Reject the redaction"}
                        intro={
                          decision === "approve" ? (
                            <p className="text-sm text-muted-foreground">The wording is removed from this review&apos;s record. This cannot be undone.</p>
                          ) : undefined
                        }
                        fields={[{ name: "rationale", label: "Rationale (10 to 500 characters)", kind: "textarea", max: 500 }]}
                        submitLabel={decision === "approve" ? "Approve and redact" : "Reject request"}
                        destructive={decision === "approve"}
                        onSubmit={async (body) => {
                          await api.post(`/admin/moderation/redaction-requests/${r.id}/${decision}`, body);
                          a.done(decision === "approve" ? "Redaction approved." : "Redaction rejected.");
                        }}
                        onCancel={a.close}
                      />
                    ),
                )}
                {a.open === `cancel-${r.id}` && (
                  <ActionForm
                    id={`cancel-${r.id}`}
                    title="Cancel your request"
                    fields={[]}
                    submitLabel="Cancel request"
                    onSubmit={async () => {
                      await api.post(`/admin/moderation/redaction-requests/${r.id}/cancel`, {});
                      a.done("Redaction request cancelled.");
                    }}
                    onCancel={a.close}
                  />
                )}
              </li>
            );
          })}
        </ul>
      )}
    </div>
  );
}
