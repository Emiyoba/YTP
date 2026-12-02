"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { useRef, useState } from "react";

import { Field, FormMessage } from "@/components/forms/form-parts";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { ApiError, api, describeError } from "@/lib/api-client";
import type { CvSeries, CvsResponse } from "@/lib/auth/types";
import { statusText } from "@/lib/documents";
import { uploadFile } from "@/lib/upload";

export const CV_ACCEPT = ".pdf,.docx";

export const templates = [
  { value: "classic", label: "Classic", hint: "Plain and traditional." },
  { value: "modern", label: "Modern", hint: "The same layout with a subtle accent colour." },
] as const;

/** A quick check before uploading a CV file; the server checks the file itself again. */
export function precheckCv(file: File): string | null {
  const extension = file.name.includes(".") ? file.name.split(".").pop()!.toLowerCase() : "";
  if (!["pdf", "docx"].includes(extension)) return "Choose a PDF or Word (DOCX) file.";
  if (file.size === 0) return "The file is empty.";
  if (file.size > 5 * 1024 * 1024) return "The file must be 5 MB or smaller.";
  return null;
}

/**
 * My CVs (M2 Stage 7, D-094): the youth's CVs and their primary CV; create a CV from the profile,
 * upload an existing CV (checked for viruses first), duplicate and delete. Each CV opens its editor.
 */
export function CvsOverview({ initial }: { initial: CvsResponse }) {
  const router = useRouter();
  const [cvs, setCvs] = useState<CvSeries[]>(initial.data);
  const [mode, setMode] = useState<"none" | "create" | "upload">("none");
  const [title, setTitle] = useState("");
  const [template, setTemplate] = useState<"classic" | "modern">("classic");
  const [file, setFile] = useState<File | null>(null);
  const [busy, setBusy] = useState(false);
  const [confirming, setConfirming] = useState<string | null>(null);
  const [message, setMessage] = useState<{ tone: "error" | "success" | "info"; text: string } | null>(null);
  const [errors, setErrors] = useState<Record<string, string | undefined>>({});
  const fileInput = useRef<HTMLInputElement>(null);
  const atLimit = cvs.length >= initial.meta.limit;
  const primaryId = cvs.flatMap((c) => c.versions).find((v) => v.is_primary)?.id ?? null;

  function reset() {
    setMode("none");
    setTitle("");
    setFile(null);
    setErrors({});
  }

  async function create() {
    setBusy(true);
    setErrors({});
    try {
      const res = await api.post<{ data: CvSeries }>("/me/cvs", { title, template });
      router.push(`/app/talent/cvs/${res.data.id}`);
    } catch (e) {
      if (e instanceof ApiError && e.status === 422) setErrors({ title: e.field("title") ?? e.field("cv") ?? e.message });
      else setMessage({ tone: "error", text: describeError(e) });
      setBusy(false);
    }
  }

  async function upload() {
    if (!file) {
      setErrors({ file: "Choose a file to upload." });
      return;
    }
    const problem = precheckCv(file);
    if (problem) {
      setErrors({ file: problem });
      return;
    }
    setBusy(true);
    setErrors({});
    try {
      const form = { title };
      const res = await uploadFile<{ data: CvSeries }>("/me/cvs/upload", file, { extra: form });
      setCvs((current) => [res.data, ...current]);
      setMessage({ tone: "success", text: `${res.data.title} was uploaded. It becomes a version once it has passed the security check.` });
      reset();
    } catch (e) {
      if (e instanceof ApiError && e.status === 422) setErrors({ title: e.field("title"), file: e.field("file") ?? e.field("cv") });
      else setMessage({ tone: "error", text: describeError(e) });
    } finally {
      setBusy(false);
    }
  }

  async function duplicate(cv: CvSeries) {
    setMessage(null);
    try {
      const res = await api.post<{ data: CvSeries }>(`/me/cvs/${cv.id}/duplicate`);
      setCvs((current) => [res.data, ...current]);
      setMessage({ tone: "success", text: `${res.data.title} was created.` });
    } catch (e) {
      setMessage({ tone: "error", text: e instanceof ApiError && e.status === 422 ? (e.field("cv") ?? e.message) : describeError(e) });
    }
  }

  async function remove(cv: CvSeries) {
    setMessage(null);
    try {
      await api.delete(`/me/cvs/${cv.id}`);
      setCvs((current) => current.filter((c) => c.id !== cv.id));
      setMessage({ tone: "success", text: `${cv.title} was deleted.` });
    } catch (e) {
      setMessage({ tone: "error", text: describeError(e) });
    } finally {
      setConfirming(null);
    }
  }

  return (
    <div className="space-y-6">
      <p className="text-sm text-muted-foreground">
        {primaryId
          ? "Your primary CV is the version marked Primary CV."
          : "You have no primary CV yet. Save a version, then choose Make primary."}
      </p>

      {message && <FormMessage tone={message.tone}>{message.text}</FormMessage>}

      {mode === "none" && (
        <div className="flex flex-wrap gap-2">
          <Button type="button" className="min-h-11" disabled={atLimit} onClick={() => setMode("create")}>
            Create a CV from my profile
          </Button>
          <Button type="button" variant="outline" className="min-h-11" disabled={atLimit} onClick={() => setMode("upload")}>
            Upload a CV
          </Button>
        </div>
      )}
      {atLimit && <p className="text-sm">You have {initial.meta.limit} CVs, the most you can keep. Delete one to add another.</p>}

      {mode !== "none" && (
        <form
          aria-label={mode === "create" ? "Create a CV" : "Upload a CV"}
          className="space-y-4 rounded-xl border bg-card p-5"
          noValidate
          onSubmit={(e) => {
            e.preventDefault();
            void (mode === "create" ? create() : upload());
          }}
        >
          <h3 className="font-semibold text-brand-navy">{mode === "create" ? "Create a CV from my profile" : "Upload a CV"}</h3>
          <Field id="cv-title" label="Title" value={title} maxLength={80} onChange={(e) => setTitle(e.target.value)} error={errors.title} hint="For example: Network technician jobs" />
          {mode === "create" ? (
            <fieldset className="space-y-2">
              <legend className="text-sm font-medium">Template</legend>
              {templates.map((t) => (
                <label key={t.value} className="flex items-center gap-2 text-sm">
                  <input type="radio" name="cv-template" value={t.value} checked={template === t.value} onChange={() => setTemplate(t.value)} className="size-4" />
                  <span className="font-medium">{t.label}</span> <span className="text-muted-foreground">{t.hint}</span>
                </label>
              ))}
            </fieldset>
          ) : (
            <div className="space-y-1.5">
              <label htmlFor="cv-file" className="text-sm font-medium">
                File (PDF or Word DOCX, up to 5 MB)
              </label>
              <input
                ref={fileInput}
                id="cv-file"
                type="file"
                accept={CV_ACCEPT}
                aria-invalid={errors.file ? true : undefined}
                aria-describedby={errors.file ? "cv-file-error" : "cv-file-hint"}
                onChange={(e) => setFile(e.target.files?.[0] ?? null)}
                className="block min-h-11 text-sm"
              />
              <p id="cv-file-hint" className="text-xs text-muted-foreground">
                Word files with macros are not accepted. Every file is checked for viruses first.
              </p>
              {errors.file && (
                <p id="cv-file-error" className="text-sm text-destructive">
                  {errors.file}
                </p>
              )}
            </div>
          )}
          <div className="flex gap-2">
            <Button type="submit" className="min-h-11" disabled={busy}>
              {busy ? "Working…" : mode === "create" ? "Create CV" : "Upload CV"}
            </Button>
            <Button type="button" variant="outline" className="min-h-11" onClick={reset}>
              Cancel
            </Button>
          </div>
        </form>
      )}

      {cvs.length === 0 ? (
        <div className="rounded-xl border border-dashed p-6 text-center">
          <p className="font-medium">No CVs yet</p>
          <p className="mt-1 text-sm text-muted-foreground">Create a CV from your profile, or upload one you already have.</p>
        </div>
      ) : (
        <ul className="space-y-3" aria-label="Your CVs">
          {cvs.map((cv) => {
            const latest = cv.versions[0];
            return (
              <li key={cv.id} className="rounded-xl border bg-card p-4">
                <div className="flex flex-wrap items-start justify-between gap-2">
                  <div className="min-w-0">
                    <h3 className="font-semibold break-words">
                      <Link href={`/app/talent/cvs/${cv.id}`} className="underline-offset-2 hover:underline">
                        {cv.title}
                      </Link>
                    </h3>
                    <p className="text-sm text-muted-foreground">
                      {cv.kind === "built" ? `Built from my profile · ${cv.template === "modern" ? "Modern" : "Classic"}` : "Uploaded file"}
                      {" · "}
                      {latest ? `${cv.versions.length} saved ${cv.versions.length === 1 ? "version" : "versions"}` : "No saved versions yet"}
                    </p>
                    {cv.pending_upload && (
                      <p className="text-sm">
                        Latest file: {cv.pending_upload.name} — {statusText[cv.pending_upload.status].label}
                      </p>
                    )}
                  </div>
                  {cv.versions.some((v) => v.is_primary) && <Badge variant="outline">Primary CV</Badge>}
                </div>
                <div className="mt-3 flex flex-wrap gap-2">
                  <Button type="button" variant="outline" className="min-h-11" onClick={() => router.push(`/app/talent/cvs/${cv.id}`)} aria-label={`Open ${cv.title}`}>
                    Open
                  </Button>
                  {cv.kind === "built" && (
                    <Button type="button" variant="outline" className="min-h-11" disabled={atLimit} onClick={() => duplicate(cv)} aria-label={`Duplicate ${cv.title}`}>
                      Duplicate
                    </Button>
                  )}
                  {confirming === cv.id ? (
                    <span role="group" aria-label={`Confirm deleting ${cv.title}`} className="flex flex-wrap items-center gap-2">
                      <span className="text-sm">Delete this CV and all its versions?</span>
                      <Button type="button" variant="destructive" className="min-h-11" onClick={() => remove(cv)}>
                        Delete
                      </Button>
                      <Button type="button" variant="outline" className="min-h-11" onClick={() => setConfirming(null)}>
                        Cancel
                      </Button>
                    </span>
                  ) : (
                    <Button type="button" variant="ghost" className="min-h-11" onClick={() => setConfirming(cv.id)} aria-label={`Delete ${cv.title}`}>
                      Delete
                    </Button>
                  )}
                </div>
              </li>
            );
          })}
        </ul>
      )}
    </div>
  );
}
