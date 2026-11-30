"use client";

import { useRouter } from "next/navigation";
import { useEffect, useRef, useState } from "react";

import { FormMessage } from "@/components/forms/form-parts";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { ApiError, api, describeError } from "@/lib/api-client";
import type { OwnerAppeal } from "@/lib/auth/types";
import { appealStatusLabel, formatDate } from "@/lib/talent-labels";

/**
 * The owner's own reviews (checkpoint 4.3 P6b, D-082). Shows only what the
 * owner endpoint returns: never a restriction reason, internal note or
 * moderator identity, and never redacted wording. Withdrawal is offered here
 * only, for pending reviews (D-082 item 4).
 *
 * Read state (D-079): once the list has been displayed it is marked read with
 * the exact `as_of` of the response it came from, so anything decided or
 * released after the list was built stays unread.
 */
export function ReviewsList({ initial, unseen, asOf }: { initial: OwnerAppeal[]; unseen: number; asOf: string }) {
  const router = useRouter();
  const [appeals, setAppeals] = useState(initial);
  const [message, setMessage] = useState<{ tone: "success" | "error"; text: string } | null>(null);
  const marked = useRef(false);

  useEffect(() => {
    if (marked.current || unseen === 0) return;
    marked.current = true;
    api
      .post("/me/moderation/notices/seen", { as_of: asOf })
      .then(() => router.refresh())
      .catch(() => {
        // Not shown to the user: the updates simply stay unread and are marked next time.
      });
  }, [asOf, unseen, router]);

  async function withdraw(appeal: OwnerAppeal) {
    setMessage(null);
    try {
      const res = await api.post<{ data: Omit<OwnerAppeal, "identity_notices"> }>(`/me/moderation/appeals/${appeal.id}/withdraw`);
      setAppeals((list) => list.map((a) => (a.id === appeal.id ? { ...a, ...res.data, identity_notices: a.identity_notices } : a)));
      setMessage({ tone: "success", text: `Review ${appeal.case_reference} withdrawn.` });
      router.refresh();
    } catch (e) {
      const text =
        e instanceof ApiError && e.status === 404
          ? "This review could not be found. Refresh the page and try again."
          : describeError(e);
      setMessage({ tone: "error", text });
    }
  }

  return (
    <div className="space-y-4">
      <p className="text-sm text-muted-foreground">
        Reviews you have requested for skills or languages hidden from other users. Quote the case reference if you contact
        support about a review.
      </p>
      {unseen > 0 && (
        <FormMessage tone="info">
          {unseen === 1 ? "1 new update since your last visit." : `${unseen} new updates since your last visit.`}
        </FormMessage>
      )}
      {message && <FormMessage tone={message.tone}>{message.text}</FormMessage>}

      {appeals.length === 0 ? (
        <div className="rounded-xl border border-dashed p-6 text-center">
          <p className="font-medium">You have not requested any reviews.</p>
          <p className="mt-1 text-sm text-muted-foreground">
            If a skill or language is hidden from other users, you can request a review from your Skills or Languages page.
          </p>
        </div>
      ) : (
        <ul className="space-y-3" aria-label="Your reviews">
          {appeals.map((appeal) => (
            <ReviewItem key={appeal.id} appeal={appeal} onWithdraw={() => withdraw(appeal)} />
          ))}
        </ul>
      )}
    </div>
  );
}

function ReviewItem({ appeal, onWithdraw }: { appeal: OwnerAppeal; onWithdraw: () => Promise<void> }) {
  const [confirming, setConfirming] = useState(false);
  const [busy, setBusy] = useState(false);
  const kind = appeal.entry_type === "language" ? "Language" : appeal.entry_type === "skill" ? "Skill" : "Entry";
  const status = appealStatusLabel(appeal.status);

  return (
    <li className="rounded-xl border bg-card p-4">
      <div className="flex flex-wrap items-start justify-between gap-2">
        <div>
          <h3 className="font-semibold">Case {appeal.case_reference}</h3>
          <p className="text-sm text-muted-foreground">{kind}</p>
        </div>
        <Badge variant="outline">{status}</Badge>
      </div>

      <dl className="mt-3 grid gap-1 text-sm sm:grid-cols-[10rem_1fr]">
        <dt className="text-muted-foreground">Wording</dt>
        <dd>{appeal.wording_redacted ? <em>Wording redacted from this appeal</em> : (appeal.wording ?? "")}</dd>
        {appeal.entry_removed && (
          <>
            <dt className="text-muted-foreground">Entry</dt>
            <dd>Entry removed</dd>
          </>
        )}
        {appeal.submitted_at && (
          <>
            <dt className="text-muted-foreground">Requested</dt>
            <dd>{formatDate(appeal.submitted_at)}</dd>
          </>
        )}
        {appeal.decided_at && (
          <>
            <dt className="text-muted-foreground">Decided</dt>
            <dd>{formatDate(appeal.decided_at)}</dd>
          </>
        )}
        {appeal.decision_note_for_owner && (
          <>
            <dt className="text-muted-foreground">Review decision</dt>
            <dd>{appeal.decision_note_for_owner}</dd>
          </>
        )}
      </dl>

      {appeal.identity_notices.length > 0 && (
        <ul className="mt-3 space-y-1 rounded-lg bg-secondary/60 p-3 text-sm" aria-label={`Identity notices for case ${appeal.case_reference}`}>
          {appeal.identity_notices.map((n, i) => (
            <li key={`${n.accessed_on}-${i}`}>
              An authorised moderator accessed your identity for case {n.case_reference} on {formatDate(n.accessed_on)}.
            </li>
          ))}
        </ul>
      )}

      {appeal.status === "pending" && (
        <div className="mt-3">
          {confirming ? (
            <div role="group" aria-label={`Confirm withdrawing review ${appeal.case_reference}`} className="flex flex-wrap items-center gap-2">
              <span className="text-sm">Withdraw this review request? The entry stays hidden.</span>
              <Button
                type="button"
                size="sm"
                variant="destructive"
                className="min-h-11"
                disabled={busy}
                onClick={async () => {
                  setBusy(true);
                  await onWithdraw();
                  setBusy(false);
                  setConfirming(false);
                }}
              >
                Withdraw
              </Button>
              <Button type="button" size="sm" variant="outline" className="min-h-11" disabled={busy} onClick={() => setConfirming(false)}>
                Cancel
              </Button>
            </div>
          ) : (
            <Button type="button" size="sm" variant="outline" className="min-h-11" onClick={() => setConfirming(true)} aria-label={`Withdraw review ${appeal.case_reference}`}>
              Withdraw
            </Button>
          )}
        </div>
      )}
    </li>
  );
}
