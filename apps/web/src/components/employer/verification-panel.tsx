"use client";

import { useRouter } from "next/navigation";
import { useRef, useState, type FormEvent } from "react";

import { FormMessage } from "@/components/forms/form-parts";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { ApiError, api, describeError } from "@/lib/api-client";
import type { VerificationOverview } from "@/lib/auth/types";
import { FILE_STATUS, VERIFICATION_LABELS, formatDay } from "@/lib/organisations";
import { useRefreshWhile } from "@/lib/hooks/use-refresh-while";
import { uploadFile } from "@/lib/upload";

type Message = { tone: "success" | "error" | "info"; text: string } | null;

const STATUS_HELP: Record<VerificationOverview["status"], string> = {
  unverified: "Verification lets your organisation publish jobs and internships. Upload the documents below, then submit.",
  pending: "The YTP team is reviewing your documents. You will see the decision here.",
  verified: "Your organisation is verified. The verification is checked again after 12 months.",
  changes_requested: "The YTP team asked for changes. Update your documents and submit again.",
  rejected: "Your application was not approved. You can correct the documents and apply again.",
  expired: "Your verification has expired. Upload current documents and submit again.",
  suspended: "Your organisation is suspended. Contact the YTP team.",
};

function errorText(e: unknown, field?: string): string {
  if (e instanceof ApiError) {
    if (e.status === 403) return "Only an owner of this organisation can do this.";
    const first = (field && e.field(field)) || Object.values(e.errors)[0]?.[0];
    if (first) return first;
    return e.message;
  }
  return describeError(e);
}

/**
 * Organisation verification for its members (M3.2, D-104). Owners upload evidence by kind, give the
 * representative and the declaration, and submit or withdraw. Recruiters see the status and history.
 * The API re-checks every action.
 */
export function VerificationPanel({
  organisationId,
  overview,
  isOwner,
  open = (url) => window.location.assign(url),
}: {
  organisationId: string;
  overview: VerificationOverview;
  isOwner: boolean;
  open?: (url: string) => void;
}) {
  const router = useRouter();
  const file = useRef<HTMLInputElement>(null);
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState<Message>(null);
  const base = `/employer/organisations/${organisationId}/verification`;
  const missing = overview.checklist.filter((c) => c.required && !c.provided);
  const canEdit = isOwner && !overview.locked;
  // Files are checked in a few seconds: refresh until no file is still being checked.
  useRefreshWhile(overview.evidence.some((e) => e.status === "checking"));

  async function run(action: () => Promise<unknown>, success: string, field?: string) {
    setBusy(true);
    setMessage(null);
    try {
      await action();
      setMessage({ tone: "success", text: success });
      router.refresh();
    } catch (e) {
      setMessage({ tone: "error", text: errorText(e, field) });
    } finally {
      setBusy(false);
    }
  }

  function onUpload(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const kind = String(new FormData(event.currentTarget).get("kind") ?? "");
    const chosen = file.current?.files?.[0];
    if (!chosen) {
      setMessage({ tone: "error", text: "Choose a file to upload." });
      return;
    }
    if (!/\.(pdf|png|jpe?g)$/i.test(chosen.name) || chosen.size > 5 * 1024 * 1024) {
      setMessage({ tone: "error", text: "Choose a PDF, JPG or PNG file of 5 MB or less." });
      return;
    }
    void run(async () => {
      await uploadFile(`${base}/evidence`, chosen, { extra: { kind } });
      if (file.current) file.current.value = "";
    }, "File uploaded. It is being checked for security.", "file");
  }

  function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    void run(
      () =>
        api.post(base, {
          representative_name: form.get("representative_name"),
          representative_position: form.get("representative_position"),
          declaration: form.get("declaration") === "on",
        }),
      "Submitted. The YTP team will review your organisation.",
    );
  }

  async function download(id: string) {
    setBusy(true);
    setMessage(null);
    try {
      const res = await api.post<{ data: { url: string } }>(`${base}/evidence/${id}/download`);
      open(res.data.url);
    } catch (e) {
      setMessage({ tone: "error", text: errorText(e) });
    } finally {
      setBusy(false);
    }
  }

  return (
    <div className="space-y-6">
      <section aria-labelledby="status-heading" className="space-y-2 rounded-xl border bg-card p-5">
        <div className="flex flex-wrap items-center justify-between gap-2">
          <h2 id="status-heading" className="font-semibold text-brand-navy">
            Verification status
          </h2>
          <Badge variant={overview.status === "rejected" || overview.status === "suspended" ? "destructive" : "outline"}>
            {VERIFICATION_LABELS[overview.status]}
          </Badge>
        </div>
        <p className="text-sm">{STATUS_HELP[overview.status]}</p>
        {overview.status === "verified" && overview.verified_at && overview.expires_at && (
          <p className="text-sm text-muted-foreground">
            Verified on {formatDay(overview.verified_at)}; valid until {formatDay(overview.expires_at)}.
          </p>
        )}
        {overview.request?.decision_reason && (overview.status === "changes_requested" || overview.status === "rejected") && (
          <div className="rounded-lg border-l-4 border-amber-500 bg-secondary p-3 text-sm">
            <p className="font-medium">Note from the YTP team</p>
            <p className="whitespace-pre-line">{overview.request.decision_reason}</p>
          </div>
        )}
        <p className="text-xs text-muted-foreground">
          Verification confirms the organisation is genuine. It does not mean YTP vouches for individual postings.
        </p>
      </section>

      <div role="status" aria-live="polite" aria-label="Verification status messages">
        {message && <FormMessage tone={message.tone}>{message.text}</FormMessage>}
      </div>

      <section aria-labelledby="checklist-heading" className="space-y-3 rounded-xl border bg-card p-5">
        <h2 id="checklist-heading" className="font-semibold text-brand-navy">
          Documents needed
        </h2>
        <ul className="space-y-2 text-sm">
          {overview.checklist.map((item) => (
            <li key={item.kind} className="flex items-start gap-2">
              <span aria-hidden="true">{item.provided ? "✓" : item.required ? "○" : "+"}</span>
              <span>
                {item.label}
                {!item.required && " (optional)"}
                <span className="sr-only">{item.provided ? ": uploaded" : item.required ? ": still needed" : ""}</span>
              </span>
            </li>
          ))}
        </ul>
        {isOwner ? (
          <>
            {overview.evidence.length > 0 && (
              <ul className="divide-y rounded-lg border" aria-label="Uploaded documents">
                {overview.evidence.map((e) => (
                  <li key={e.id} className="flex flex-wrap items-center justify-between gap-2 px-4 py-3 text-sm">
                    <div className="min-w-0">
                      <p className="font-medium break-words">{e.name ?? "File"}</p>
                      <p className="text-muted-foreground">
                        {e.kind_label} · {FILE_STATUS[e.status]}
                      </p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                      {e.status === "clean" && (
                        <Button type="button" variant="outline" className="min-h-11" disabled={busy} onClick={() => void download(e.id)}>
                          Download<span className="sr-only"> {e.name}</span>
                        </Button>
                      )}
                      {canEdit && (
                        <Button
                          type="button"
                          variant="outline"
                          className="min-h-11"
                          disabled={busy}
                          onClick={() => void run(() => api.delete(`${base}/evidence/${e.id}`), "File removed.")}
                        >
                          Remove<span className="sr-only"> {e.name}</span>
                        </Button>
                      )}
                    </div>
                  </li>
                ))}
              </ul>
            )}
            {canEdit && overview.evidence.length < overview.max_files && (
              <form aria-label="Upload a document" onSubmit={onUpload} className="space-y-3 rounded-lg border border-dashed p-4">
                <div className="space-y-1.5">
                  <Label htmlFor="evidence-kind">What is this document?</Label>
                  <select id="evidence-kind" name="kind" className="min-h-11 w-full rounded-md border bg-background px-2 text-sm">
                    {overview.checklist.map((c) => (
                      <option key={c.kind} value={c.kind}>
                        {c.label}
                      </option>
                    ))}
                  </select>
                </div>
                <div className="space-y-1.5">
                  <Label htmlFor="evidence-file">File</Label>
                  <Input ref={file} id="evidence-file" type="file" accept=".pdf,.png,.jpg,.jpeg,application/pdf,image/png,image/jpeg" disabled={busy} />
                  <p className="text-xs text-muted-foreground">PDF, JPG or PNG, up to 5 MB. Files are checked for security and kept private.</p>
                </div>
                <Button type="submit" className="min-h-11" disabled={busy}>
                  {busy ? "Uploading…" : "Upload"}
                </Button>
              </form>
            )}
            {canEdit && overview.evidence.length >= overview.max_files && (
              <p className="text-sm">You have uploaded the most files possible ({overview.max_files}). Remove one to add another.</p>
            )}
          </>
        ) : (
          <p className="text-sm text-muted-foreground">Only owners can see and manage the documents.</p>
        )}
      </section>

      {overview.can_submit && (
        <form aria-label="Submit for verification" onSubmit={onSubmit} className="space-y-3 rounded-xl border bg-card p-5">
          <h2 className="font-semibold text-brand-navy">Submit for verification</h2>
          {missing.length > 0 && (
            <p className="text-sm">
              Still needed: {missing.map((m) => m.label).join("; ")}.
            </p>
          )}
          <div className="grid gap-3 sm:grid-cols-2">
            <div className="space-y-1.5">
              <Label htmlFor="representative_name">Your full name</Label>
              <Input id="representative_name" name="representative_name" required maxLength={150} autoComplete="name" className="min-h-11" />
            </div>
            <div className="space-y-1.5">
              <Label htmlFor="representative_position">Your position in the organisation</Label>
              <Input id="representative_position" name="representative_position" required maxLength={100} autoComplete="organization-title" className="min-h-11" />
            </div>
          </div>
          <div className="flex items-start gap-3">
            <input id="declaration" name="declaration" type="checkbox" required className="mt-1 size-5" />
            <Label htmlFor="declaration" className="font-normal leading-snug">
              {overview.declaration}
            </Label>
          </div>
          <Button type="submit" className="min-h-11" disabled={busy}>
            {busy ? "Submitting…" : "Submit for verification"}
          </Button>
        </form>
      )}

      {isOwner && overview.status === "pending" && (
        <section aria-labelledby="withdraw-heading" className="space-y-2 rounded-xl border bg-card p-5">
          <h2 id="withdraw-heading" className="font-semibold text-brand-navy">
            Waiting for review
          </h2>
          {overview.request && (
            <p className="text-sm text-muted-foreground">
              Submitted on {formatDay(overview.request.submitted_at)} by {overview.request.representative_name} (
              {overview.request.representative_position}). Documents cannot change until the review is finished.
            </p>
          )}
          <Button
            type="button"
            variant="outline"
            className="min-h-11"
            disabled={busy}
            onClick={() => void run(() => api.delete(base), "Request withdrawn. You can change your documents and submit again.")}
          >
            Withdraw the request
          </Button>
        </section>
      )}

      {overview.history.length > 0 && (
        <section aria-labelledby="history-heading" className="space-y-2 rounded-xl border bg-card p-5">
          <h2 id="history-heading" className="font-semibold text-brand-navy">
            History
          </h2>
          <ol className="space-y-2 text-sm">
            {overview.history.map((h, i) => (
              <li key={`${h.at}-${i}`}>
                <span className="font-medium">{VERIFICATION_LABELS[h.to]}</span>{" "}
                <span className="text-muted-foreground">· {formatDay(h.at)}</span>
                {h.reason && <p className="whitespace-pre-line text-muted-foreground">{h.reason}</p>}
              </li>
            ))}
          </ol>
        </section>
      )}
    </div>
  );
}
