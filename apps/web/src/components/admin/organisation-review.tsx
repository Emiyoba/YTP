"use client";

import { useRouter } from "next/navigation";
import { useState, type FormEvent } from "react";

import { FormMessage } from "@/components/forms/form-parts";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Label } from "@/components/ui/label";
import { ApiError, api, describeError } from "@/lib/api-client";
import type { OrganisationReview } from "@/lib/auth/types";
import { FILE_STATUS, VERIFICATION_LABELS, formatDay } from "@/lib/organisations";

type Message = { tone: "success" | "error"; text: string } | null;

const DECISIONS = [
  { value: "verified", label: "Verify the organisation" },
  { value: "changes_requested", label: "Ask for changes" },
  { value: "rejected", label: "Reject" },
] as const;

function errorText(e: unknown): string {
  if (e instanceof ApiError) {
    const first = Object.values(e.errors)[0]?.[0];
    return first ?? e.message;
  }
  return describeError(e);
}

/**
 * A reviewer's view of one organisation (M3.2, D-104): profile, owners, submitted documents (each
 * opening recorded), the representative's declaration, the decision form and the history. Members of
 * the organisation see a conflict-of-interest notice instead of the form; the API enforces it too.
 */
export function OrganisationReviewPanel({ review, open = (url) => window.location.assign(url) }: { review: OrganisationReview; open?: (url: string) => void }) {
  const router = useRouter();
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState<Message>(null);
  const o = review.organisation;
  const request = review.request;
  const pending = o.verification.status === "pending" && request?.status === "pending";

  async function openFile(id: string) {
    setBusy(true);
    setMessage(null);
    try {
      const res = await api.post<{ data: { url: string } }>(`/admin/organisations/${o.id}/evidence/${id}/access`);
      open(res.data.url);
    } catch (e) {
      setMessage({ tone: "error", text: errorText(e) });
    } finally {
      setBusy(false);
    }
  }

  async function onDecide(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!request) return;
    const form = new FormData(event.currentTarget);
    setBusy(true);
    setMessage(null);
    try {
      await api.post(`/admin/organisations/${o.id}/verification/decision`, {
        request_id: request.id,
        decision: form.get("decision"),
        reason: form.get("reason"),
      });
      setMessage({ tone: "success", text: "Decision recorded." });
      router.refresh();
    } catch (e) {
      setMessage({ tone: "error", text: errorText(e) });
    } finally {
      setBusy(false);
    }
  }

  return (
    <div className="space-y-6">
      <div role="status" aria-live="polite" aria-label="Review messages">
        {message && <FormMessage tone={message.tone}>{message.text}</FormMessage>}
      </div>

      <section aria-labelledby="org-heading" className="space-y-3 rounded-xl border bg-card p-5 text-sm">
        <div className="flex flex-wrap items-center justify-between gap-2">
          <h2 id="org-heading" className="font-semibold text-brand-navy">
            Organisation
          </h2>
          <Badge variant="outline">{VERIFICATION_LABELS[o.verification.status]}</Badge>
        </div>
        {o.description && <p className="whitespace-pre-line">{o.description}</p>}
        <dl className="grid gap-x-4 gap-y-1 sm:grid-cols-[10rem_1fr]">
          <dt className="text-muted-foreground">Location</dt>
          <dd>{[o.town, o.province?.name].filter(Boolean).join(", ") || "—"}</dd>
          <dt className="text-muted-foreground">Industry</dt>
          <dd>{o.industry?.name ?? "—"}</dd>
          <dt className="text-muted-foreground">Website</dt>
          <dd className="break-all">{o.website ?? "—"}</dd>
          <dt className="text-muted-foreground">Contact</dt>
          <dd className="break-all">{[o.contact_email, o.contact_phone].filter(Boolean).join(" · ")}</dd>
          <dt className="text-muted-foreground">Owners</dt>
          <dd>
            <ul>
              {review.owners.map((owner) => (
                <li key={owner.email} className="break-all">
                  {owner.name} ({owner.email})
                </li>
              ))}
            </ul>
          </dd>
          <dt className="text-muted-foreground">Members</dt>
          <dd>{review.members_count}</dd>
          <dt className="text-muted-foreground">Created</dt>
          <dd>{formatDay(o.created_at)}</dd>
        </dl>
      </section>

      <section aria-labelledby="evidence-heading" className="space-y-3 rounded-xl border bg-card p-5 text-sm">
        <h2 id="evidence-heading" className="font-semibold text-brand-navy">
          Documents
        </h2>
        <p className="text-muted-foreground">Required for this type: {review.checklist.map((c) => c.label).join("; ") || "—"}.</p>
        {review.evidence.length === 0 ? (
          <p>No documents.</p>
        ) : (
          <ul className="divide-y rounded-lg border" aria-label="Submitted documents">
            {review.evidence.map((e) => (
              <li key={e.id} className="flex flex-wrap items-center justify-between gap-2 px-4 py-3">
                <div className="min-w-0">
                  <p className="font-medium break-words">{e.name ?? "File"}</p>
                  <p className="text-muted-foreground">
                    {e.kind_label} · {FILE_STATUS[e.status]}
                  </p>
                </div>
                {e.status === "clean" && (
                  <Button type="button" variant="outline" className="min-h-11" disabled={busy} onClick={() => void openFile(e.id)}>
                    Open<span className="sr-only"> {e.name}</span>
                  </Button>
                )}
              </li>
            ))}
          </ul>
        )}
        <p className="text-xs text-muted-foreground">Each time you open a document it is recorded in the audit log.</p>
      </section>

      {request && (
        <section aria-labelledby="request-heading" className="space-y-2 rounded-xl border bg-card p-5 text-sm">
          <h2 id="request-heading" className="font-semibold text-brand-navy">
            {pending ? "Request waiting for review" : "Latest request"}
          </h2>
          <p>
            Representative: <span className="font-medium">{request.representative_name}</span>, {request.representative_position}
          </p>
          {request.submitted_by && (
            <p className="break-all text-muted-foreground">
              Submitted on {formatDay(request.submitted_at)} by {request.submitted_by.name} ({request.submitted_by.email})
            </p>
          )}
          {request.declaration && <blockquote className="border-l-4 pl-3 italic">“{request.declaration}”</blockquote>}
          {!pending && request.decided_at && (
            <p className="text-muted-foreground">
              Outcome: {request.status === "withdrawn" ? "Withdrawn by the organisation" : VERIFICATION_LABELS[request.status as keyof typeof VERIFICATION_LABELS]} on{" "}
              {formatDay(request.decided_at)}
              {request.reviewer && <> by {request.reviewer}</>}
              {request.decision_reason && <>: {request.decision_reason}</>}
            </p>
          )}
        </section>
      )}

      {pending && review.is_member && (
        <FormMessage tone="error">You belong to this organisation, so you cannot decide on it. Ask another reviewer.</FormMessage>
      )}

      {pending && !review.is_member && (
        <form aria-label="Decision" onSubmit={onDecide} className="space-y-3 rounded-xl border bg-card p-5">
          <fieldset className="space-y-2">
            <legend className="font-semibold text-brand-navy">Decision</legend>
            {DECISIONS.map((d, i) => (
              <div key={d.value} className="flex min-h-11 items-center gap-3">
                <input id={`decision-${d.value}`} type="radio" name="decision" value={d.value} defaultChecked={i === 0} className="size-5" />
                <Label htmlFor={`decision-${d.value}`} className="font-normal">
                  {d.label}
                </Label>
              </div>
            ))}
          </fieldset>
          <div className="space-y-1.5">
            <Label htmlFor="reason">Reason</Label>
            <textarea id="reason" name="reason" required minLength={3} maxLength={1000} rows={3} className="w-full rounded-md border bg-background p-2 text-sm" />
            <p className="text-xs text-muted-foreground">
              Kept in the history. When you ask for changes or reject, the organisation&apos;s owners see this reason.
            </p>
          </div>
          <Button type="submit" className="min-h-11" disabled={busy}>
            {busy ? "Saving…" : "Record decision"}
          </Button>
        </form>
      )}

      {review.history.length > 0 && (
        <section aria-labelledby="history-heading" className="space-y-2 rounded-xl border bg-card p-5 text-sm">
          <h2 id="history-heading" className="font-semibold text-brand-navy">
            History
          </h2>
          <ol className="space-y-2">
            {review.history.map((h, i) => (
              <li key={`${h.at}-${i}`}>
                <span className="font-medium">{VERIFICATION_LABELS[h.to]}</span>{" "}
                <span className="text-muted-foreground">
                  · {formatDay(h.at)}
                  {h.actor && <> · {h.actor}</>}
                </span>
                {h.reason && <p className="whitespace-pre-line text-muted-foreground">{h.reason}</p>}
              </li>
            ))}
          </ol>
        </section>
      )}
    </div>
  );
}
