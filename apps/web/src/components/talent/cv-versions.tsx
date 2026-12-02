"use client";

import { useState } from "react";

import { FormMessage } from "@/components/forms/form-parts";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { api, describeError } from "@/lib/api-client";
import type { CvVersionSummary } from "@/lib/auth/types";

const dateTime = new Intl.DateTimeFormat("en-GB", { dateStyle: "medium", timeStyle: "short" });

/**
 * Saved versions of one CV (M2 Stage 7, D-041): each is a fixed copy. Download, choose the primary CV,
 * or delete a version (its number is never reused; deleting the primary leaves no primary).
 */
export function CvVersions({
  cvId,
  versions,
  onChange,
  open = (url) => window.location.assign(url),
}: {
  cvId: string;
  versions: CvVersionSummary[];
  onChange: (versions: CvVersionSummary[]) => void;
  open?: (url: string) => void;
}) {
  const [busy, setBusy] = useState<number | null>(null);
  const [confirming, setConfirming] = useState<number | null>(null);
  const [message, setMessage] = useState<{ tone: "error" | "success" | "info"; text: string } | null>(null);

  async function download(v: CvVersionSummary) {
    setBusy(v.version_number);
    setMessage(null);
    try {
      const res = await api.post<{ data: { url: string } }>(`/me/cvs/${cvId}/versions/${v.version_number}/download`);
      open(res.data.url);
    } catch (e) {
      setMessage({ tone: "error", text: describeError(e) });
    } finally {
      setBusy(null);
    }
  }

  async function makePrimary(v: CvVersionSummary) {
    setBusy(v.version_number);
    setMessage(null);
    try {
      await api.put(`/me/cvs/${cvId}/versions/${v.version_number}/primary`);
      onChange(versions.map((x) => ({ ...x, is_primary: x.id === v.id })));
      setMessage({ tone: "success", text: `Version ${v.version_number} is now your primary CV.` });
    } catch (e) {
      setMessage({ tone: "error", text: describeError(e) });
    } finally {
      setBusy(null);
    }
  }

  async function remove(v: CvVersionSummary) {
    setBusy(v.version_number);
    setMessage(null);
    try {
      const res = await api.delete<{ data: { primary_cleared: boolean; message: string | null } }>(`/me/cvs/${cvId}/versions/${v.version_number}`);
      onChange(versions.filter((x) => x.id !== v.id));
      setMessage({ tone: res?.data.primary_cleared ? "info" : "success", text: res?.data.message ?? `Version ${v.version_number} was deleted.` });
    } catch (e) {
      setMessage({ tone: "error", text: describeError(e) });
    } finally {
      setBusy(null);
      setConfirming(null);
    }
  }

  return (
    <section aria-labelledby={`versions-${cvId}`}>
      <h3 id={`versions-${cvId}`} className="font-semibold">
        Saved versions
      </h3>
      <p className="mt-1 text-sm text-muted-foreground">Saved versions never change, even when you edit your profile.</p>
      {message && (
        <div className="mt-2">
          <FormMessage tone={message.tone}>{message.text}</FormMessage>
        </div>
      )}
      {versions.length === 0 ? (
        <p className="mt-3 text-sm">No saved versions yet.</p>
      ) : (
        <ul className="mt-3 space-y-2" aria-label="Saved versions">
          {versions.map((v) => (
            <li key={v.id} className="flex flex-wrap items-center justify-between gap-2 rounded-lg border p-3">
              <div>
                <span className="font-medium">Version {v.version_number}</span>{" "}
                <span className="text-sm text-muted-foreground">· saved {dateTime.format(new Date(v.created_at))}</span>{" "}
                {v.is_primary && <Badge variant="outline">Primary CV</Badge>}
              </div>
              <div className="flex flex-wrap gap-2">
                <Button type="button" variant="outline" className="min-h-11" disabled={busy === v.version_number} onClick={() => download(v)} aria-label={`Download version ${v.version_number}`}>
                  Download
                </Button>
                {!v.is_primary && (
                  <Button type="button" variant="outline" className="min-h-11" disabled={busy === v.version_number} onClick={() => makePrimary(v)} aria-label={`Make version ${v.version_number} my primary CV`}>
                    Make primary
                  </Button>
                )}
                {confirming === v.version_number ? (
                  <span role="group" aria-label={`Confirm deleting version ${v.version_number}`} className="flex flex-wrap items-center gap-2">
                    <span className="text-sm">Delete this version?</span>
                    <Button type="button" variant="destructive" className="min-h-11" disabled={busy === v.version_number} onClick={() => remove(v)}>
                      Delete
                    </Button>
                    <Button type="button" variant="outline" className="min-h-11" onClick={() => setConfirming(null)}>
                      Cancel
                    </Button>
                  </span>
                ) : (
                  <Button type="button" variant="ghost" className="min-h-11" onClick={() => setConfirming(v.version_number)} aria-label={`Delete version ${v.version_number}`}>
                    Delete
                  </Button>
                )}
              </div>
            </li>
          ))}
        </ul>
      )}
    </section>
  );
}
