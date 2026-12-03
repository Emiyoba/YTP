"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { useState } from "react";

import { FormMessage } from "@/components/forms/form-parts";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { ApiError, api, describeError } from "@/lib/api-client";
import type { Posting } from "@/lib/auth/types";
import { formatDay } from "@/lib/organisations";
import { POSTING_STATUS, TERM_LABELS } from "@/lib/postings";

function errorText(e: unknown): string {
  if (e instanceof ApiError) {
    if (e.status === 403) return "Only an owner or the person who created this posting can do this.";
    return e.field("publish") ?? Object.values(e.errors)[0]?.[0] ?? e.message;
  }
  return describeError(e);
}

/**
 * Status and lifecycle of one posting (M3.3): publish (verified organisations only, complete
 * postings, with the no-fees confirmation), close, archive, or delete a draft. The API re-checks
 * everything.
 */
export function PostingActions({ organisationId, posting, canPublish }: { organisationId: string; posting: Posting; canPublish: boolean }) {
  const router = useRouter();
  const [busy, setBusy] = useState(false);
  const [confirmed, setConfirmed] = useState(false);
  const [message, setMessage] = useState<{ tone: "success" | "error"; text: string } | null>(null);
  const base = `/employer/organisations/${organisationId}/postings/${posting.id}`;

  async function run(action: () => Promise<unknown>, success: string, then?: () => void) {
    setBusy(true);
    setMessage(null);
    try {
      await action();
      setMessage({ tone: "success", text: success });
      if (then) then();
      else router.refresh();
    } catch (e) {
      setMessage({ tone: "error", text: errorText(e) });
    } finally {
      setBusy(false);
    }
  }

  const termChanges = posting.revisions.map((r) => ({
    at: r.at,
    fields: [...new Set(r.fields.map((f) => TERM_LABELS[f] ?? f))],
  }));

  return (
    <section aria-labelledby="posting-status-heading" className="space-y-3 rounded-xl border bg-card p-5">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <h2 id="posting-status-heading" className="font-semibold text-brand-navy">
          Status
        </h2>
        <Badge variant={posting.status === "published" ? "default" : "outline"}>{POSTING_STATUS[posting.status]}</Badge>
      </div>
      {posting.moderation_status && posting.moderation_status !== "visible" && (
        <FormMessage tone="error">
          {posting.moderation_status === "removed" ? "YTP removed this posting." : "YTP has hidden this posting."} It is not public and takes no applications.{" "}
          <Link href={`/app/employer/organisations/${organisationId}/notices`} className="underline underline-offset-2">
            See the reason and ask for a review
          </Link>
        </FormMessage>
      )}
      <div role="status" aria-live="polite" aria-label="Posting status messages">
        {message && <FormMessage tone={message.tone}>{message.text}</FormMessage>}
      </div>

      {posting.status === "draft" && (
        <>
          {!canPublish && (
            <p className="text-sm">
              Only a verified organisation can publish. Keep this as a draft until your organisation is verified.{" "}
              <Link href={`/app/employer/organisations/${organisationId}/verification`} className="text-primary underline underline-offset-2">
                Go to verification
              </Link>
            </p>
          )}
          {posting.missing.length > 0 && (
            <p className="text-sm">Still needed before publishing: {posting.missing.map((m) => m.label).join(", ")}.</p>
          )}
          {posting.can_manage && canPublish && (
            <div className="space-y-3">
              <div className="flex items-start gap-3">
                <input id="confirm-no-fees" type="checkbox" checked={confirmed} onChange={(e) => setConfirmed(e.target.checked)} className="mt-1 size-5" />
                <label htmlFor="confirm-no-fees" className="text-sm leading-snug">
                  I confirm that applicants are never asked to pay anything to apply or to be selected.
                </label>
              </div>
              <Button
                type="button"
                className="min-h-11"
                disabled={busy || !confirmed}
                onClick={() => void run(() => api.post(`${base}/publish`, { confirm_no_fees: true }), "Published.")}
              >
                Publish
              </Button>
            </div>
          )}
          {posting.can_manage && (
            <Button
              type="button"
              variant="outline"
              className="min-h-11"
              disabled={busy}
              onClick={() =>
                void run(() => api.delete(base), "Draft deleted.", () => router.push(`/app/employer/organisations/${organisationId}/postings`))
              }
            >
              Delete draft
            </Button>
          )}
        </>
      )}

      {posting.status !== "draft" && posting.can_manage && (
        <p>
          <Link href={`/app/employer/organisations/${organisationId}/postings/${posting.id}/applications`} className="inline-flex min-h-11 items-center text-primary underline underline-offset-2">
            See the applications
          </Link>
        </p>
      )}
      {posting.status === "published" && (
        <>
          <p className="text-sm">
            Accepting applications until the end of {posting.closing_date ? formatDay(posting.closing_date) : "the closing date"}. Changes to pay,
            location, arrangement or closing date are recorded and shown.
          </p>
          {posting.can_manage && (
            <Button type="button" variant="outline" className="min-h-11" disabled={busy} onClick={() => void run(() => api.post(`${base}/close`), "Posting closed.")}>
              Close now
            </Button>
          )}
        </>
      )}

      {posting.status === "closed" && (
        <>
          <p className="text-sm">
            Closed{posting.closed_at ? ` on ${formatDay(posting.closed_at)}` : ""}
            {posting.closed_reason === "deadline" ? " at the closing date" : posting.closed_reason === "by_hand" ? " by hand" : ""}. A closed posting cannot be
            changed.
          </p>
          {posting.can_manage && (
            <Button type="button" variant="outline" className="min-h-11" disabled={busy} onClick={() => void run(() => api.post(`${base}/archive`), "Posting archived.")}>
              Archive
            </Button>
          )}
        </>
      )}

      {posting.status === "archived" && <p className="text-sm">Archived. It is kept for your records.</p>}

      {termChanges.length > 0 && (
        <div className="text-sm">
          <p className="font-medium">Changes to the terms after publication</p>
          <ul className="text-muted-foreground">
            {termChanges.map((t, i) => (
              <li key={`${t.at}-${i}`}>
                {formatDay(t.at)}: {t.fields.join(", ")}
              </li>
            ))}
          </ul>
        </div>
      )}
      {!posting.can_manage && <p className="text-sm text-muted-foreground">Only an owner or the person who created this posting can change it.</p>}
    </section>
  );
}
