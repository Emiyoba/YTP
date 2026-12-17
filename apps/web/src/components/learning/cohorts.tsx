"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { useState, type FormEvent } from "react";

import { Field, FormMessage } from "@/components/forms/form-parts";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { Label } from "@/components/ui/label";
import { api, ApiError, describeError } from "@/lib/api-client";
import {
  cohortDates,
  cohortHref,
  cohortsApi,
  EMAIL_PATTERN,
  formatDate,
  INVITATION_LABEL,
  joinHref,
  splitEmails,
  STATUS_HELP,
  STATUS_LABEL,
  type AgreementOption,
  type CohortBrief,
  type CohortCourseOption,
  type CohortDetail,
  type CohortInvitationRow,
  type CohortStatus,
} from "@/lib/cohorts";

type Note = { tone: "success" | "error" | "info"; text: string } | null;

const selectClass = "min-h-11 w-full rounded-md border border-input bg-background px-3 text-sm";
const textareaClass = "min-h-24 w-full rounded-md border border-input bg-background px-3 py-2 text-sm";

export function CohortStatusBadge({ status }: { status: CohortStatus }) {
  const tone =
    status === "open"
      ? "border-green-700 bg-green-50 text-green-900"
      : status === "draft"
        ? "border-slate-400 bg-slate-50 text-slate-800"
        : "border-slate-300 bg-white text-slate-700";
  return <span className={`inline-flex items-center rounded-full border px-2.5 py-0.5 text-xs font-medium ${tone}`}>{STATUS_LABEL[status]}</span>;
}

type FormValues = { name: string; note: string; places: string; starts_on: string; ends_on: string; course_ids: string[]; agreement_id: string };

function today(): string {
  return new Intl.DateTimeFormat("en-CA", { timeZone: "Africa/Lusaka" }).format(new Date());
}

/** S1, S2, S8: a cohort's details. While open only the name, note and places change; the rest is fixed. */
function CohortForm({
  initial,
  status,
  courses,
  agreements,
  submitLabel,
  formLabel,
  onSubmit,
}: {
  initial: FormValues;
  status: CohortStatus | null;
  courses: CohortCourseOption[];
  agreements: AgreementOption[];
  submitLabel: string;
  formLabel: string;
  onSubmit: (values: Partial<FormValues>) => Promise<void>;
}) {
  const [values, setValues] = useState(initial);
  const [errors, setErrors] = useState<Record<string, string[]>>({});
  const [note, setNote] = useState<Note>(null);
  const [pending, setPending] = useState(false);
  const draft = status === null || status === "draft";
  const set = (patch: Partial<FormValues>) => setValues((v) => ({ ...v, ...patch }));
  const err = (name: string) => errors[name]?.[0] ?? Object.entries(errors).find(([k]) => k.startsWith(`${name}.`))?.[1][0];

  async function submit(e: FormEvent) {
    e.preventDefault();
    setPending(true);
    setErrors({});
    setNote(null);
    try {
      const body: Partial<FormValues> = { name: values.name, note: values.note, places: values.places };
      if (draft) Object.assign(body, { starts_on: values.starts_on, ends_on: values.ends_on || null, course_ids: values.course_ids, agreement_id: values.agreement_id || null });
      await onSubmit(body);
      setNote({ tone: "success", text: "Saved." });
    } catch (ex) {
      if (ex instanceof ApiError && ex.status === 422) setErrors(ex.errors);
      setNote({ tone: "error", text: describeError(ex) });
    } finally {
      setPending(false);
    }
  }

  return (
    <form aria-label={formLabel} onSubmit={submit} className="space-y-4" noValidate>
      {note && <FormMessage tone={note.tone}>{note.text}</FormMessage>}
      <Field id="cohort-name" label="Cohort name" required minLength={3} maxLength={120} value={values.name} error={err("name")} onChange={(e) => set({ name: e.target.value })} inputClassName="min-h-11" />
      <div className="space-y-1.5">
        <Label htmlFor="cohort-note">Note to learners (optional)</Label>
        <textarea id="cohort-note" className={textareaClass} maxLength={1000} value={values.note} onChange={(e) => set({ note: e.target.value })} aria-describedby="cohort-note-hint" />
        <p id="cohort-note-hint" className="text-xs text-muted-foreground">
          Shown on the invitation, for example when sessions meet. Up to 1,000 characters.
        </p>
      </div>
      <Field
        id="cohort-places"
        label="Places"
        type="number"
        min={1}
        max={1000}
        required
        value={values.places}
        error={err("places")}
        hint="How many learners can join. You can raise it later."
        onChange={(e) => set({ places: e.target.value })}
        inputClassName="min-h-11 w-32"
      />
      {draft ? (
        <>
          <div className="grid gap-4 sm:grid-cols-2">
            <Field id="cohort-starts" label="Starts on" type="date" required value={values.starts_on} error={err("starts_on")} onChange={(e) => set({ starts_on: e.target.value })} inputClassName="min-h-11" />
            <Field
              id="cohort-ends"
              label="Ends on (optional)"
              type="date"
              value={values.ends_on}
              error={err("ends_on")}
              hint="Courses the cohort enrols end on this day."
              onChange={(e) => set({ ends_on: e.target.value })}
              inputClassName="min-h-11"
            />
          </div>
          <fieldset className="space-y-2" aria-describedby={err("course_ids") ? "cohort-courses-error" : undefined}>
            <legend className="text-sm font-medium">Courses (1 to 10)</legend>
            {courses.length === 0 ? (
              <p className="text-sm text-muted-foreground">The organisation has no published courses yet. A cohort needs at least one.</p>
            ) : (
              courses.map((c) => (
                <label key={c.id} className="flex min-h-11 items-center gap-3 text-sm">
                  <input
                    type="checkbox"
                    className="size-5"
                    checked={values.course_ids.includes(c.id)}
                    onChange={(e) => set({ course_ids: e.target.checked ? [...values.course_ids, c.id] : values.course_ids.filter((x) => x !== c.id) })}
                  />
                  <span>
                    {c.title}
                    {c.access === "cohort" && <span className="text-muted-foreground"> (only through a cohort)</span>}
                  </span>
                </label>
              ))
            )}
            {err("course_ids") && (
              <p id="cohort-courses-error" className="text-sm text-destructive">
                {err("course_ids")}
              </p>
            )}
          </fieldset>
          {agreements.length > 0 && (
            <div className="space-y-1.5">
              <Label htmlFor="cohort-agreement">Sponsor (optional)</Label>
              <select id="cohort-agreement" className={selectClass} value={values.agreement_id} onChange={(e) => set({ agreement_id: e.target.value })} aria-describedby="cohort-agreement-hint">
                <option value="">No sponsor</option>
                {agreements.map((a) => (
                  <option key={a.id} value={a.id}>
                    {a.partner_name} (until {formatDate(a.ends_at)})
                  </option>
                ))}
              </select>
              <p id="cohort-agreement-hint" className="text-xs text-muted-foreground">
                A partner agreement that covers this organisation. The partner sees totals only, never names. Fixed once the cohort opens.
              </p>
              {err("agreement_id") && <p className="text-sm text-destructive">{err("agreement_id")}</p>}
            </div>
          )}
        </>
      ) : (
        <p className="text-sm text-muted-foreground">The dates, courses and sponsor are fixed once a cohort opens.</p>
      )}
      <Button type="submit" className="min-h-11" disabled={pending}>
        {pending ? "Saving…" : submitLabel}
      </Button>
    </form>
  );
}

/** M8.9 (S1): the organisation's cohorts, and a new one. First data comes from the server page. */
export function CohortsManager({ organisationId, cohorts, courses, agreements }: { organisationId: string; cohorts: CohortBrief[]; courses: CohortCourseOption[]; agreements: AgreementOption[] }) {
  const router = useRouter();
  const [creating, setCreating] = useState(cohorts.length === 0);
  const live = cohorts.filter((c) => c.status !== "archived");
  const archived = cohorts.filter((c) => c.status === "archived");

  async function create(values: Partial<FormValues>) {
    const made = await api.post<{ data: CohortDetail }>(cohortsApi(organisationId), values);
    router.push(cohortHref(organisationId, made.data.id));
  }

  const row = (c: CohortBrief) => (
    <li key={c.id} className="rounded-lg border p-4">
      <div className="flex flex-wrap items-center gap-2">
        <Link href={cohortHref(organisationId, c.id)} className="inline-flex min-h-11 items-center font-medium text-primary underline underline-offset-2">
          {c.name}
        </Link>
        <CohortStatusBadge status={c.status} />
      </div>
      <p className="text-sm text-muted-foreground">
        {cohortDates(c)} · {c.joined} of {c.places} places taken{c.sponsor ? ` · Supported by ${c.sponsor}` : ""}
      </p>
    </li>
  );

  return (
    <div className="space-y-6">
      <Card>
        <CardHeader>
          <CardTitle>
            <h2 className="text-lg font-semibold text-brand-navy">Cohorts</h2>
          </CardTitle>
          <CardDescription>
            A cohort is a group of learners you invite to take some of your courses together. You see their first names and progress; anyone else sees totals only.
          </CardDescription>
        </CardHeader>
        <CardContent>
          {live.length === 0 ? <p className="text-sm text-muted-foreground">No cohorts yet.</p> : <ul className="space-y-3">{live.map(row)}</ul>}
          {archived.length > 0 && (
            <details className="mt-4">
              <summary className="min-h-11 cursor-pointer py-2 text-sm font-medium">Archived cohorts ({archived.length})</summary>
              <ul className="mt-2 space-y-3">{archived.map(row)}</ul>
            </details>
          )}
        </CardContent>
      </Card>
      <Card>
        <CardHeader>
          <CardTitle>
            <h2 className="text-lg font-semibold text-brand-navy">New cohort</h2>
          </CardTitle>
          <CardDescription>It starts as a draft. Open it when you are ready to invite learners.</CardDescription>
        </CardHeader>
        <CardContent>
          {creating ? (
            <CohortForm
              initial={{ name: "", note: "", places: "20", starts_on: today(), ends_on: "", course_ids: [], agreement_id: "" }}
              status={null}
              courses={courses}
              agreements={agreements}
              submitLabel="Create the cohort"
              formLabel="Create a cohort"
              onSubmit={create}
            />
          ) : (
            <Button type="button" className="min-h-11" onClick={() => setCreating(true)}>
              Start a new cohort
            </Button>
          )}
        </CardContent>
      </Card>
    </div>
  );
}

/** M8.9: one cohort: its state, details, link, invitations and members (S2 to S5, S10, R14). */
export function CohortManager({ organisationId, initial, courses, agreements }: { organisationId: string; initial: CohortDetail; courses: CohortCourseOption[]; agreements: AgreementOption[] }) {
  const [cohort, setCohort] = useState(initial);
  const [note, setNote] = useState<Note>(null);
  const [pending, setPending] = useState(false);
  const base = `${cohortsApi(organisationId)}/${cohort.id}`;
  const chosen = courses.filter((c) => cohort.courses.some((x) => x.id === c.id));

  async function step(path: string, confirmText: string | null, done: string, body?: unknown) {
    if (confirmText && !window.confirm(confirmText)) return;
    setPending(true);
    setNote(null);
    try {
      setCohort((await api.post<{ data: CohortDetail }>(`${base}/${path}`, body)).data);
      setNote({ tone: "success", text: done });
    } catch (e) {
      setNote({ tone: "error", text: describeError(e) });
    } finally {
      setPending(false);
    }
  }

  return (
    <div className="space-y-6">
      <Card>
        <CardHeader>
          <CardTitle>
            <h2 className="flex flex-wrap items-center gap-2 text-lg font-semibold text-brand-navy">
              <span>{cohort.name}</span>
              <CohortStatusBadge status={cohort.status} />
            </h2>
          </CardTitle>
          <CardDescription>{STATUS_HELP[cohort.status]}</CardDescription>
        </CardHeader>
        <CardContent className="space-y-4">
          {note && <FormMessage tone={note.tone}>{note.text}</FormMessage>}
          {cohort.agreement_cancelled && (
            <FormMessage tone="info">The partner agreement behind this cohort has ended or was cancelled. Learners already in it keep their courses.</FormMessage>
          )}
          <dl className="grid gap-2 text-sm sm:grid-cols-[10rem_1fr]">
            <dt className="text-muted-foreground">Dates</dt>
            <dd>{cohortDates(cohort)}</dd>
            <dt className="text-muted-foreground">Places</dt>
            <dd>
              {cohort.joined} of {cohort.places} taken
            </dd>
            <dt className="text-muted-foreground">Courses</dt>
            <dd>{chosen.map((c) => c.title).join(", ") || `${cohort.courses.length} course(s)`}</dd>
            {cohort.sponsor && (
              <>
                <dt className="text-muted-foreground">Sponsor</dt>
                <dd>{cohort.sponsor}</dd>
              </>
            )}
          </dl>
          <div className="flex flex-wrap gap-3">
            {cohort.status === "draft" && (
              <Button type="button" className="min-h-11" disabled={pending} onClick={() => step("open", "Open the cohort? Its dates, courses and sponsor are then fixed.", "The cohort is open.")}>
                Open the cohort
              </Button>
            )}
            {cohort.status === "open" && (
              <Button
                type="button"
                variant="outline"
                className="min-h-11"
                disabled={pending}
                onClick={() => step("close", "Close the cohort? No one new can join; open invitations end and the link stops working.", "The cohort is closed.")}
              >
                Close the cohort
              </Button>
            )}
            {(cohort.status === "draft" || cohort.status === "closed") && (
              <Button type="button" variant="outline" className="min-h-11" disabled={pending} onClick={() => step("archive", "Archive the cohort? It can't be changed afterwards.", "The cohort is archived.")}>
                Archive
              </Button>
            )}
          </div>
        </CardContent>
      </Card>

      {(cohort.status === "draft" || cohort.status === "open") && (
        <Card>
          <CardHeader>
            <CardTitle>
              <h2 className="text-lg font-semibold text-brand-navy">Cohort details</h2>
            </CardTitle>
          </CardHeader>
          <CardContent>
            <CohortForm
              key={`${cohort.status}-${cohort.places}`}
              initial={{
                name: cohort.name,
                note: cohort.note ?? "",
                places: String(cohort.places),
                starts_on: cohort.starts_on,
                ends_on: cohort.ends_on ?? "",
                course_ids: cohort.courses.map((c) => c.id),
                agreement_id: cohort.agreement_id ?? "",
              }}
              status={cohort.status}
              courses={courses}
              agreements={agreements}
              submitLabel="Save the details"
              formLabel="Change the cohort"
              onSubmit={async (values) => setCohort((await api.patch<{ data: CohortDetail }>(base, values)).data)}
            />
          </CardContent>
        </Card>
      )}

      {cohort.status === "open" && (
        <>
          <LinkSection cohort={cohort} pending={pending} onStep={(action, confirmText, done) => step("link", confirmText, done, { action })} />
          <InviteSection base={base} onInvited={(invitations) => setCohort((c) => ({ ...c, invitations }))} />
        </>
      )}

      <InvitationsSection
        invitations={cohort.invitations}
        canCancel={cohort.status === "open"}
        onCancel={async (id) => {
          const result = await api.post<{ data: CohortInvitationRow[] }>(`${base}/invitations/${id}/cancel`);
          setCohort((c) => ({ ...c, invitations: result.data }));
        }}
      />

      <Card>
        <CardHeader>
          <CardTitle>
            <h2 className="text-lg font-semibold text-brand-navy">Learners</h2>
          </CardTitle>
          <CardDescription>First names and progress only. Learners were told this before joining.</CardDescription>
        </CardHeader>
        <CardContent>
          {cohort.members.length === 0 ? (
            <p className="text-sm text-muted-foreground">No one has joined yet.</p>
          ) : (
            <div role="region" aria-label="Learners table" tabIndex={0} className="overflow-x-auto focus-visible:ring-3 focus-visible:ring-ring/50 focus-visible:outline-none">
              <table className="w-full text-left text-sm">
                <caption className="sr-only">Learners in {cohort.name}</caption>
                <thead>
                  <tr className="border-b">
                    <th scope="col" className="py-2 pr-4 font-medium">
                      First name
                    </th>
                    <th scope="col" className="py-2 pr-4 font-medium">
                      Joined
                    </th>
                    <th scope="col" className="py-2 font-medium">
                      Progress
                    </th>
                  </tr>
                </thead>
                <tbody>
                  {cohort.members.map((m, i) => (
                    <tr key={i} className="border-b align-top last:border-0">
                      <td className="py-2 pr-4">
                        {m.first_name ?? "A learner"}
                        {m.left && <span className="block text-xs text-muted-foreground">Left the cohort</span>}
                      </td>
                      <td className="py-2 pr-4">{formatDate(m.joined_on)}</td>
                      <td className="py-2">
                        <ul className="space-y-1">
                          {m.courses.map((c) => (
                            <li key={c.course_id}>
                              {c.title}: {c.status === "completed" ? "completed" : c.status === "active" ? `${c.percent}%` : c.status}
                            </li>
                          ))}
                        </ul>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
        </CardContent>
      </Card>
    </div>
  );
}

/** S5: the cohort link, off until turned on; replacing it stops the old one. */
function LinkSection({ cohort, pending, onStep }: { cohort: CohortDetail; pending: boolean; onStep: (action: "on" | "off" | "replace", confirmText: string | null, done: string) => void }) {
  const [copied, setCopied] = useState(false);
  const url = cohort.link.code ? `${typeof window === "undefined" ? "" : window.location.origin}${joinHref(cohort.link.code)}` : null;

  return (
    <Card>
      <CardHeader>
        <CardTitle>
          <h2 className="text-lg font-semibold text-brand-navy">Cohort link</h2>
        </CardTitle>
        <CardDescription>Anyone with a YTP account who has the link can join while there are places. Share it only with the people you mean.</CardDescription>
      </CardHeader>
      <CardContent className="space-y-3">
        {url ? (
          <>
            <p className="break-all rounded-md border bg-muted/40 px-3 py-2 font-mono text-sm">{url}</p>
            <div className="flex flex-wrap gap-3">
              <Button
                type="button"
                variant="outline"
                className="min-h-11"
                onClick={async () => {
                  await navigator.clipboard?.writeText(url);
                  setCopied(true);
                }}
              >
                {copied ? "Copied" : "Copy the link"}
              </Button>
              <Button type="button" variant="outline" className="min-h-11" disabled={pending} onClick={() => onStep("replace", "Make a new link? The old one stops working.", "A new link is ready. The old one no longer works.")}>
                Make a new link
              </Button>
              <Button type="button" variant="outline" className="min-h-11" disabled={pending} onClick={() => onStep("off", null, "The link is off.")}>
                Turn the link off
              </Button>
            </div>
          </>
        ) : (
          <Button type="button" variant="outline" className="min-h-11" disabled={pending} onClick={() => onStep("on", null, "The link is on.")}>
            Turn the link on
          </Button>
        )}
      </CardContent>
    </Card>
  );
}

/** S4: invite by email, up to 100 at a time; the answer never says who has an account. */
function InviteSection({ base, onInvited }: { base: string; onInvited: (invitations: CohortInvitationRow[]) => void }) {
  const [text, setText] = useState("");
  const [note, setNote] = useState<Note>(null);
  const [pending, setPending] = useState(false);
  const emails = splitEmails(text);
  const wrong = emails.filter((e) => !EMAIL_PATTERN.test(e));

  async function submit(e: FormEvent) {
    e.preventDefault();
    if (emails.length === 0) return setNote({ tone: "error", text: "Enter at least one email address." });
    if (wrong.length > 0) return setNote({ tone: "error", text: `Check these addresses: ${wrong.slice(0, 5).join(", ")}` });
    if (emails.length > 100) return setNote({ tone: "error", text: "Invite at most 100 addresses at a time." });
    setPending(true);
    setNote(null);
    try {
      const result = await api.post<{ data: { sent: number }; invitations: CohortInvitationRow[] }>(`${base}/invitations`, { emails });
      onInvited(result.invitations);
      setText("");
      const skipped = emails.length - result.data.sent;
      setNote({
        tone: "success",
        text: `${result.data.sent} ${result.data.sent === 1 ? "invitation" : "invitations"} sent.${skipped > 0 ? ` ${skipped} already had an open invitation or had joined.` : ""}`,
      });
    } catch (ex) {
      setNote({ tone: "error", text: describeError(ex) });
    } finally {
      setPending(false);
    }
  }

  return (
    <Card>
      <CardHeader>
        <CardTitle>
          <h2 className="text-lg font-semibold text-brand-navy">Invite learners</h2>
        </CardTitle>
        <CardDescription>
          People with a YTP account see the invitation in My learning and get an email. Others find it after they register with the same address. Invitations last 30
          days.
        </CardDescription>
      </CardHeader>
      <CardContent>
        <form aria-label="Send cohort invitations" onSubmit={submit} className="space-y-3" noValidate>
          {note && <FormMessage tone={note.tone}>{note.text}</FormMessage>}
          <div className="space-y-1.5">
            <Label htmlFor="cohort-emails">Email addresses</Label>
            <textarea id="cohort-emails" className={textareaClass} value={text} onChange={(e) => setText(e.target.value)} aria-describedby="cohort-emails-hint" />
            <p id="cohort-emails-hint" className="text-xs text-muted-foreground">
              Separate them with commas or new lines. Up to 100 at a time.{emails.length > 0 && ` ${emails.length} entered.`}
            </p>
          </div>
          <Button type="submit" className="min-h-11" disabled={pending}>
            {pending ? "Sending…" : "Send the invitations"}
          </Button>
        </form>
      </CardContent>
    </Card>
  );
}

/** S10: sent, joined or not joined; a decline is never shown as such. */
function InvitationsSection({ invitations, canCancel, onCancel }: { invitations: CohortInvitationRow[]; canCancel: boolean; onCancel: (id: string) => Promise<void> }) {
  const [note, setNote] = useState<Note>(null);
  const [busy, setBusy] = useState<string | null>(null);

  return (
    <Card>
      <CardHeader>
        <CardTitle>
          <h2 className="text-lg font-semibold text-brand-navy">Invitations</h2>
        </CardTitle>
        <CardDescription>Addresses are cleared 90 days after an invitation ends.</CardDescription>
      </CardHeader>
      <CardContent className="space-y-3">
        {note && <FormMessage tone={note.tone}>{note.text}</FormMessage>}
        {invitations.length === 0 ? (
          <p className="text-sm text-muted-foreground">No invitations sent.</p>
        ) : (
          <ul className="divide-y">
            {invitations.map((i) => (
              <li key={i.id} className="flex flex-wrap items-center justify-between gap-2 py-2 text-sm">
                <span className="break-all">{i.email ?? "Address cleared"}</span>
                <span className="flex items-center gap-3">
                  <span className="text-muted-foreground">
                    {INVITATION_LABEL[i.status]} · {formatDate(i.sent_at)}
                  </span>
                  {canCancel && i.status === "sent" && (
                    <Button
                      type="button"
                      variant="outline"
                      className="min-h-11"
                      disabled={busy !== null}
                      onClick={async () => {
                        setBusy(i.id);
                        setNote(null);
                        try {
                          await onCancel(i.id);
                          setNote({ tone: "success", text: "Invitation cancelled." });
                        } catch (e) {
                          setNote({ tone: "error", text: describeError(e) });
                        } finally {
                          setBusy(null);
                        }
                      }}
                    >
                      Cancel<span className="sr-only">: invitation to {i.email ?? "this address"}</span>
                    </Button>
                  )}
                </span>
              </li>
            ))}
          </ul>
        )}
      </CardContent>
    </Card>
  );
}
