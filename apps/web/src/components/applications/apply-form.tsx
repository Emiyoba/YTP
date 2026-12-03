"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { useState } from "react";

import { ProfileSnapshotView } from "@/components/applications/profile-snapshot";
import { FormMessage } from "@/components/forms/form-parts";
import { Button } from "@/components/ui/button";
import { Label } from "@/components/ui/label";
import { ApiError, api, describeError } from "@/lib/api-client";
import type { ApplicationPreview, ApplyOptions, MyApplication } from "@/lib/auth/types";
import { formatDay } from "@/lib/organisations";

function errorText(e: unknown): string {
  if (e instanceof ApiError) return Object.values(e.errors)[0]?.[0] ?? e.message;
  return describeError(e);
}

/**
 * Applying (M3.5, D-107): choose a saved CV version, up to 5 clean documents, a cover note and
 * answers; review exactly what the organisation will receive; then send. Attaching a document is
 * consent to share it with this organisation.
 */
export function ApplyForm({ options }: { options: ApplyOptions }) {
  const router = useRouter();
  const ready = options.cv_versions.filter((v) => v.ready);
  const [cv, setCv] = useState(ready[0]?.id ?? "");
  const [docs, setDocs] = useState<string[]>([]);
  const [cover, setCover] = useState("");
  const [answers, setAnswers] = useState<string[]>(options.posting.questions.map(() => ""));
  const [preview, setPreview] = useState<ApplicationPreview | null>(null);
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState<string | null>(null);
  const body = () => ({ posting_id: options.posting.id, cv_version_id: cv, document_ids: docs, cover_note: cover || null, answers });

  async function review() {
    setBusy(true);
    setMessage(null);
    try {
      const res = await api.post<{ data: ApplicationPreview }>("/me/applications/preview", body());
      setPreview(res.data);
    } catch (e) {
      setMessage(errorText(e));
    } finally {
      setBusy(false);
    }
  }

  async function send() {
    setBusy(true);
    setMessage(null);
    try {
      const res = await api.post<{ data: MyApplication }>("/me/applications", body());
      router.push(`/app/talent/jobs/applications/${res.data.id}?sent=1`);
    } catch (e) {
      setMessage(errorText(e));
      setBusy(false);
    }
  }

  if (ready.length === 0) {
    return (
      <div className="rounded-xl border border-dashed p-6 text-sm">
        <p className="font-medium">You need a saved CV to apply</p>
        <p className="mt-1 text-muted-foreground">
          Create a CV from your profile or upload one, save a version, then come back.{" "}
          <Link href="/app/talent/cvs" className="text-primary underline underline-offset-2">
            Go to My CVs
          </Link>
        </p>
      </div>
    );
  }

  if (preview) {
    return (
      <section aria-labelledby="review-heading" className="space-y-4">
        <h2 id="review-heading" className="text-lg font-semibold text-brand-navy">
          Check before sending
        </h2>
        <p className="text-sm">
          {preview.organisation} will receive exactly this for <span className="font-medium">{preview.posting}</span>. It cannot be changed after
          sending.
        </p>
        <div role="alert" aria-live="assertive">
          {message && <FormMessage tone="error">{message}</FormMessage>}
        </div>
        <dl className="grid gap-x-4 gap-y-2 rounded-xl border bg-card p-5 text-sm sm:grid-cols-[10rem_1fr]">
          <dt className="text-muted-foreground">CV</dt>
          <dd>
            {preview.cv.title} (version {preview.cv.version_number}, {preview.cv.source === "upload" ? "uploaded file" : "made on YTP"})
          </dd>
          <dt className="text-muted-foreground">Documents</dt>
          <dd>{preview.documents.length ? preview.documents.map((d) => d.name).join(", ") : "None"}</dd>
          <dt className="text-muted-foreground">Cover note</dt>
          <dd className="whitespace-pre-line">{preview.cover_note ?? "None"}</dd>
          {preview.answers.map((a, i) => (
            <div key={i} className="contents">
              <dt className="text-muted-foreground">{a.question}</dt>
              <dd className="whitespace-pre-line">{a.answer ?? "No answer"}</dd>
            </div>
          ))}
        </dl>
        <div className="rounded-xl border bg-card p-5">
          <p className="mb-2 font-medium">Your profile, as sent</p>
          <ProfileSnapshotView snapshot={preview.profile} />
        </div>
        <div className="flex flex-wrap gap-2">
          <Button type="button" className="min-h-11" disabled={busy} onClick={() => void send()}>
            {busy ? "Sending…" : "Send application"}
          </Button>
          <Button type="button" variant="outline" className="min-h-11" disabled={busy} onClick={() => setPreview(null)}>
            Make changes
          </Button>
        </div>
      </section>
    );
  }

  return (
    <form
      aria-label="Application"
      className="space-y-6"
      onSubmit={(e) => {
        e.preventDefault();
        void review();
      }}
    >
      <div role="alert" aria-live="assertive">
        {message && <FormMessage tone="error">{message}</FormMessage>}
      </div>
      <fieldset className="space-y-2 rounded-xl border bg-card p-5">
        <legend className="px-1 font-semibold text-brand-navy">Your CV</legend>
        {options.cv_versions.map((v) => (
          <div key={v.id} className="flex min-h-11 items-center gap-3">
            <input id={`cv-${v.id}`} type="radio" name="cv" value={v.id} checked={cv === v.id} disabled={!v.ready} onChange={() => setCv(v.id)} className="size-5" />
            <Label htmlFor={`cv-${v.id}`} className="font-normal">
              {v.title} · version {v.version_number} · {v.source === "upload" ? "uploaded file" : "made on YTP"} · saved {formatDay(v.saved_at)}
              {!v.ready && " (still being checked)"}
            </Label>
          </div>
        ))}
      </fieldset>

      <fieldset className="space-y-2 rounded-xl border bg-card p-5">
        <legend className="px-1 font-semibold text-brand-navy">Supporting documents (optional)</legend>
        <p className="text-sm text-muted-foreground">
          Up to {options.limits.documents}. Attaching a document shares it with this organisation only. It stays with the application until you
          withdraw and delete it, or the application is anonymised.
        </p>
        {options.documents.length === 0 ? (
          <p className="text-sm">You have no checked documents.</p>
        ) : (
          options.documents.map((d) => {
            const checked = docs.includes(d.id);
            return (
              <div key={d.id} className="flex min-h-11 items-center gap-3">
                <input
                  id={`doc-${d.id}`}
                  type="checkbox"
                  checked={checked}
                  disabled={!checked && docs.length >= options.limits.documents}
                  onChange={() => setDocs((list) => (checked ? list.filter((x) => x !== d.id) : [...list, d.id]))}
                  className="size-5"
                />
                <Label htmlFor={`doc-${d.id}`} className="font-normal break-all">
                  {d.name}
                </Label>
              </div>
            );
          })
        )}
      </fieldset>

      <div className="space-y-1.5 rounded-xl border bg-card p-5">
        <Label htmlFor="cover-note">Cover note (optional)</Label>
        <textarea
          id="cover-note"
          value={cover}
          onChange={(e) => setCover(e.target.value)}
          maxLength={options.limits.cover_note}
          rows={6}
          className="w-full rounded-md border bg-background p-2 text-sm"
        />
        <p className="text-xs text-muted-foreground">Plain text, up to {options.limits.cover_note.toLocaleString("en-GB")} characters.</p>
      </div>

      {options.posting.questions.length > 0 && (
        <fieldset className="space-y-3 rounded-xl border bg-card p-5">
          <legend className="px-1 font-semibold text-brand-navy">Questions from the organisation</legend>
          {options.posting.questions.map((q, i) => (
            <div key={i} className="space-y-1.5">
              <Label htmlFor={`answer-${i}`}>{q}</Label>
              <textarea
                id={`answer-${i}`}
                value={answers[i]}
                onChange={(e) => setAnswers((list) => list.map((a, j) => (j === i ? e.target.value : a)))}
                maxLength={options.limits.answer}
                rows={3}
                className="w-full rounded-md border bg-background p-2 text-sm"
              />
            </div>
          ))}
        </fieldset>
      )}

      <p className="text-xs text-muted-foreground">YTP and employers never ask applicants for money. Report any posting that does.</p>
      <Button type="submit" className="min-h-11" disabled={busy || !cv}>
        {busy ? "Preparing…" : "Review before sending"}
      </Button>
    </form>
  );
}
