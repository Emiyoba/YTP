"use client";

import { useCallback, useEffect, useRef, useState } from "react";

import { FormMessage } from "@/components/forms/form-parts";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { ApiError, api, describeError } from "@/lib/api-client";
import type { DocumentItem, DocumentsResponse } from "@/lib/auth/types";
import { ACCEPT, downloadDocument, formatBytes, precheck, recordTypeLabel, statusText } from "@/lib/documents";
import { uploadFile } from "@/lib/upload";
import { cn } from "@/lib/utils";

/** How often the list is refreshed while a file is being checked. */
export const POLL_MS = 5000;

const toneClass = {
  neutral: "",
  ok: "border-green-700 text-green-800",
  warning: "border-amber-700 text-amber-900",
  error: "border-red-700 text-red-800",
} as const;

/**
 * The youth's private supporting documents (M2 Stage 6.4, D-038, D-040, D-088):
 * upload with progress, the security-check status (polled while pending and
 * announced to screen readers), download of clean files only, check again for
 * failed files, and deletion. Nothing is shown as ready before it is clean.
 */
export function DocumentsManager({ initial }: { initial: DocumentsResponse }) {
  const [documents, setDocuments] = useState<DocumentItem[]>(initial.data);
  const [meta, setMeta] = useState(initial.meta);
  const [upload, setUpload] = useState<{ name: string; percent: number } | null>(null);
  const [message, setMessage] = useState<{ tone: "error" | "success" | "info"; text: string } | null>(null);
  const [announcement, setAnnouncement] = useState("");
  const [busy, setBusy] = useState<string | null>(null);
  const [confirming, setConfirming] = useState<string | null>(null);
  const [inUse, setInUse] = useState<{ id: string; text: string } | null>(null);
  const input = useRef<HTMLInputElement>(null);
  const known = useRef(new Map(initial.data.map((d) => [d.id, d.status])));

  const refresh = useCallback(async () => {
    try {
      const res = await api.get<DocumentsResponse>("/me/documents");
      const changes = res.data
        .filter((d) => known.current.has(d.id) && known.current.get(d.id) !== d.status)
        .map((d) => `${d.name}: ${statusText[d.status].label}`);
      known.current = new Map(res.data.map((d) => [d.id, d.status]));
      setDocuments(res.data);
      setMeta(res.meta);
      if (changes.length > 0) setAnnouncement(changes.join(". "));
    } catch {
      // Keep the current list; the next poll tries again.
    }
  }, []);

  const pending = documents.some((d) => d.status === "pending");
  useEffect(() => {
    if (!pending) return;
    const timer = window.setInterval(refresh, POLL_MS);
    return () => window.clearInterval(timer);
  }, [pending, refresh]);

  async function onFileChosen(file: File | undefined) {
    if (!file) return;
    setMessage(null);
    setInUse(null);
    const problem = precheck(file);
    if (problem) {
      setMessage({ tone: "error", text: problem });
      if (input.current) input.current.value = "";
      return;
    }
    setUpload({ name: file.name, percent: 0 });
    try {
      const res = await uploadFile<{ data: DocumentItem }>("/me/documents", file, {
        onProgress: (percent) => setUpload({ name: file.name, percent }),
      });
      const added = { ...res.data, used_in: res.data.used_in ?? [] };
      known.current.set(added.id, added.status);
      setDocuments((current) => [added, ...current]);
      setMeta((m) => ({ ...m, used_bytes: m.used_bytes + added.size_bytes }));
      setMessage({ tone: "success", text: `${added.name} was uploaded. It is being checked for security.` });
      setAnnouncement(`${added.name} uploaded. Checking for security.`);
    } catch (error) {
      setMessage({ tone: "error", text: error instanceof ApiError ? (error.field("file") ?? describeError(error)) : describeError(error) });
    } finally {
      setUpload(null);
      if (input.current) input.current.value = "";
    }
  }

  async function onDownload(doc: DocumentItem) {
    setBusy(doc.id);
    setMessage(null);
    try {
      await downloadDocument(doc.id);
    } catch (error) {
      setMessage({ tone: "error", text: describeError(error) });
      void refresh();
    } finally {
      setBusy(null);
    }
  }

  async function onRetry(doc: DocumentItem) {
    setBusy(doc.id);
    setMessage(null);
    try {
      const res = await api.post<{ data: DocumentItem }>(`/me/documents/${doc.id}/retry`);
      known.current.set(doc.id, res.data.status);
      setDocuments((current) => current.map((d) => (d.id === doc.id ? { ...d, ...res.data, used_in: d.used_in } : d)));
      setAnnouncement(`${doc.name}: ${statusText.pending.label}`);
    } catch (error) {
      setMessage({ tone: "error", text: describeError(error) });
    } finally {
      setBusy(null);
    }
  }

  async function onDelete(doc: DocumentItem) {
    setBusy(doc.id);
    setMessage(null);
    setInUse(null);
    try {
      await api.delete(`/me/documents/${doc.id}`);
      known.current.delete(doc.id);
      setDocuments((current) => current.filter((d) => d.id !== doc.id));
      if (doc.status !== "infected") setMeta((m) => ({ ...m, used_bytes: Math.max(0, m.used_bytes - doc.size_bytes) }));
      setMessage({ tone: "success", text: `${doc.name} was deleted.` });
    } catch (error) {
      if (error instanceof ApiError && error.status === 409) {
        const where = doc.used_in.map((u) => recordTypeLabel[u.record_type]).join(", ");
        setInUse({ id: doc.id, text: `${error.message}${where ? ` Attached to: ${where}.` : ""}` });
      } else {
        setMessage({ tone: "error", text: describeError(error) });
      }
    } finally {
      setBusy(null);
      setConfirming(null);
    }
  }

  const usedPercent = meta.limit_bytes > 0 ? Math.min(100, Math.round((meta.used_bytes / meta.limit_bytes) * 100)) : 0;

  return (
    <div className="space-y-6">
      <div role="status" aria-live="polite" aria-label="Document status updates" className="sr-only">
        {announcement}
      </div>

      {!meta.scanner_available && (
        <FormMessage tone="info">
          Security checks are delayed at the moment. You can still upload: new files stay unavailable until they have been checked.
        </FormMessage>
      )}

      <section aria-labelledby="upload-heading" className="rounded-xl border bg-card p-4">
        <h3 id="upload-heading" className="font-semibold">
          Upload a document
        </h3>
        <p id="upload-hint" className="mt-1 text-sm text-muted-foreground">
          PDF, JPG or PNG, up to 5 MB each. Every file is checked for viruses before you can use it.
        </p>
        <p className="mt-1 text-sm text-muted-foreground">
          Photos can contain hidden details, such as where they were taken. Remove them first if you prefer not to keep them.
        </p>
        <div className="mt-3 flex flex-wrap items-center gap-3">
          <input
            ref={input}
            id="document-file"
            type="file"
            accept={ACCEPT}
            aria-describedby="upload-hint"
            disabled={upload !== null}
            onChange={(e) => onFileChosen(e.target.files?.[0])}
            // Opened by the button below, so keyboard and screen-reader users meet one control.
            className="hidden"
            tabIndex={-1}
          />
          <Button
            type="button"
            className="min-h-11"
            disabled={upload !== null}
            aria-describedby="upload-hint"
            onClick={() => input.current?.click()}
          >
            Choose a file to upload
          </Button>
        </div>
        {upload && (
          <div className="mt-3">
            <p className="text-sm" id="upload-progress-label">
              Uploading {upload.name}…
            </p>
            <div
              role="progressbar"
              aria-labelledby="upload-progress-label"
              aria-valuemin={0}
              aria-valuemax={100}
              aria-valuenow={upload.percent}
              className="mt-1 h-2 w-full overflow-hidden rounded bg-secondary"
            >
              <div className="h-full bg-primary transition-[width]" style={{ width: `${upload.percent}%` }} />
            </div>
          </div>
        )}
        <p className="mt-3 text-sm">
          Storage used: {formatBytes(meta.used_bytes)} of {formatBytes(meta.limit_bytes)} ({usedPercent}%)
        </p>
      </section>

      {message && <FormMessage tone={message.tone}>{message.text}</FormMessage>}

      {documents.length === 0 ? (
        <div className="rounded-xl border border-dashed p-6 text-center">
          <p className="font-medium">No documents yet</p>
          <p className="mt-1 text-sm text-muted-foreground">
            Upload certificates, transcripts or other proof, then attach them to your education, certifications, experience or projects.
          </p>
        </div>
      ) : (
        <ul className="space-y-3" aria-label="Your documents">
          {documents.map((doc) => {
            const status = statusText[doc.status];
            return (
              <li key={doc.id} className="rounded-xl border bg-card p-4">
                <div className="flex flex-wrap items-start justify-between gap-2">
                  <div className="min-w-0">
                    <h4 className="font-semibold break-all">{doc.name}</h4>
                    <p className="text-sm text-muted-foreground">
                      {doc.type.toUpperCase()} · {formatBytes(doc.size_bytes)}
                      {doc.used_in.length > 0 &&
                        ` · Attached to ${doc.used_in.length} ${doc.used_in.length === 1 ? "record" : "records"}`}
                    </p>
                  </div>
                  <Badge variant="outline" className={cn(toneClass[status.tone])}>
                    {status.label}
                  </Badge>
                </div>
                <p className="mt-2 text-sm">{status.detail}</p>
                {inUse?.id === doc.id && (
                  <div className="mt-2">
                    <FormMessage tone="error">{inUse.text}</FormMessage>
                  </div>
                )}
                <div className="mt-3 flex flex-wrap gap-2">
                  {doc.status === "clean" && (
                    <Button type="button" variant="outline" className="min-h-11" disabled={busy === doc.id} onClick={() => onDownload(doc)} aria-label={`Download ${doc.name}`}>
                      Download
                    </Button>
                  )}
                  {doc.status === "failed" && (
                    <Button type="button" variant="outline" className="min-h-11" disabled={busy === doc.id} onClick={() => onRetry(doc)} aria-label={`Check ${doc.name} again`}>
                      Check again
                    </Button>
                  )}
                  {confirming === doc.id ? (
                    <div role="group" aria-label={`Confirm deleting ${doc.name}`} className="flex flex-wrap items-center gap-2">
                      <span className="text-sm">Delete this document? This cannot be undone.</span>
                      <Button type="button" variant="destructive" className="min-h-11" disabled={busy === doc.id} onClick={() => onDelete(doc)}>
                        Delete
                      </Button>
                      <Button type="button" variant="outline" className="min-h-11" onClick={() => setConfirming(null)}>
                        Cancel
                      </Button>
                    </div>
                  ) : (
                    <Button type="button" variant="ghost" className="min-h-11" onClick={() => setConfirming(doc.id)} aria-label={`Delete ${doc.name}`}>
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
