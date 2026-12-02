"use client";

import { useEffect, useRef, useState } from "react";

import { FormMessage } from "@/components/forms/form-parts";
import { CvVersions } from "@/components/talent/cv-versions";
import { CV_ACCEPT, precheckCv } from "@/components/talent/cvs-overview";
import { Button } from "@/components/ui/button";
import { ApiError, api, describeError } from "@/lib/api-client";
import type { CvSeries, CvVersionSummary } from "@/lib/auth/types";
import { statusText } from "@/lib/documents";
import { uploadFile } from "@/lib/upload";

export const UPLOAD_POLL_MS = 5000;

/**
 * An uploaded CV (M2 Stage 7, D-041, D-094): the latest file's security check, uploading the next
 * version, and the saved versions. A file becomes a version only once it is clean.
 */
export function CvUploaded({ initial }: { initial: CvSeries }) {
  const [cv, setCv] = useState<CvSeries>(initial);
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState<{ tone: "error" | "success" | "info"; text: string } | null>(null);
  const [announcement, setAnnouncement] = useState("");
  const input = useRef<HTMLInputElement>(null);
  const checking = cv.pending_upload?.status === "pending";

  useEffect(() => {
    if (!checking) return;
    const timer = window.setInterval(async () => {
      try {
        const res = await api.get<{ data: CvSeries }>(`/me/cvs/${cv.id}`);
        if (res.data.pending_upload?.status !== "pending") {
          setAnnouncement(res.data.pending_upload ? `${res.data.pending_upload.name}: ${statusText[res.data.pending_upload.status].label}` : "The file passed the security check and was saved as a new version.");
        }
        setCv(res.data);
      } catch {
        // Try again on the next tick.
      }
    }, UPLOAD_POLL_MS);
    return () => window.clearInterval(timer);
  }, [checking, cv.id]);

  async function onFile(file: File | undefined) {
    if (!file) return;
    setMessage(null);
    const problem = precheckCv(file);
    if (problem) {
      setMessage({ tone: "error", text: problem });
      return;
    }
    setBusy(true);
    try {
      const res = await uploadFile<{ data: CvSeries }>(`/me/cvs/${cv.id}/upload`, file);
      setCv(res.data);
      setMessage({ tone: "success", text: `${file.name} was uploaded. It becomes the next version once it has passed the security check.` });
    } catch (e) {
      setMessage({ tone: "error", text: e instanceof ApiError ? (e.field("file") ?? describeError(e)) : describeError(e) });
    } finally {
      setBusy(false);
      if (input.current) input.current.value = "";
    }
  }

  return (
    <div className="max-w-3xl space-y-6">
      <div role="status" aria-live="polite" aria-label="CV upload status" className="sr-only">
        {announcement}
      </div>
      {cv.pending_upload && (
        <FormMessage tone={cv.pending_upload.status === "infected" || cv.pending_upload.status === "failed" ? "error" : "info"}>
          Latest file: {cv.pending_upload.name} — {statusText[cv.pending_upload.status].label}. {statusText[cv.pending_upload.status].detail}
        </FormMessage>
      )}
      <section aria-labelledby="upload-version-heading" className="rounded-xl border bg-card p-4">
        <h3 id="upload-version-heading" className="font-semibold">
          Upload a new version
        </h3>
        <p className="mt-1 text-sm text-muted-foreground">PDF or Word (DOCX) without macros, up to 5 MB. Every file is checked for viruses first.</p>
        <input ref={input} id="cv-version-file" type="file" accept={CV_ACCEPT} className="hidden" tabIndex={-1} onChange={(e) => onFile(e.target.files?.[0])} />
        <Button type="button" className="mt-3 min-h-11" disabled={busy || checking} onClick={() => input.current?.click()}>
          {checking ? "Checking the latest file…" : "Choose a file to upload"}
        </Button>
      </section>
      {message && <FormMessage tone={message.tone}>{message.text}</FormMessage>}
      <CvVersions cvId={cv.id} versions={cv.versions} onChange={(versions: CvVersionSummary[]) => setCv((c) => ({ ...c, versions }))} />
    </div>
  );
}
