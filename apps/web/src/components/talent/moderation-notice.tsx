"use client";

import { useId, useState, type FormEvent } from "react";

import { FormMessage } from "@/components/forms/form-parts";
import { Button } from "@/components/ui/button";
import { Label } from "@/components/ui/label";
import { ApiError, api, describeError } from "@/lib/api-client";
import type { EntryModeration } from "@/lib/auth/types";
import { formatDateTime, moderationText } from "@/lib/talent-labels";

const MESSAGE_MAX = 500;

/**
 * Inline moderation notice for one of the owner's own skills or languages
 * (checkpoint 4.3 P6, M2_PLAN §1c rule 4, D-082). Shows only the approved
 * neutral texts, the owner's case reference and the decision note written for
 * them; never a restriction reason or internal note. Requesting a review is
 * offered here; withdrawal is offered on the Reviews page only (D-082 item 4).
 */
export function ModerationNotice({
  kind,
  entryId,
  entryName,
  moderation,
  onRequested,
}: {
  kind: "skill" | "language";
  entryId: string;
  entryName: string;
  moderation: EntryModeration | undefined;
  onRequested: (text: string) => Promise<void> | void;
}) {
  const [requesting, setRequesting] = useState(false);
  if (!moderation) return null;

  if (moderation.exception) {
    return (
      <div className="mt-3 rounded-lg border border-emerald-600/30 bg-emerald-50 p-3 text-sm text-emerald-900">
        <p>{moderationText.exception}</p>
      </div>
    );
  }
  if (!moderation.hidden_from_others) return null;

  const appeal = moderation.appeal;
  const pending = appeal?.status === "pending";

  return (
    <div className="mt-3 space-y-2 rounded-lg border border-amber-600/40 bg-amber-50 p-3 text-sm text-amber-950">
      <p>
        <span className="font-semibold">Hidden from other users. </span>
        {moderationText.hidden(kind)}
      </p>
      {pending && appeal && (
        <p>
          <span className="font-semibold">{moderationText.reviewRequested}</span> Case reference: {appeal.case_reference}
        </p>
      )}
      {appeal?.status === "upheld" && appeal.decision_note_for_owner && (
        <p>
          <span className="font-semibold">Review decision: </span>
          {appeal.decision_note_for_owner}
        </p>
      )}
      {!pending &&
        (requesting ? (
          <ReviewRequestForm
            kind={kind}
            entryId={entryId}
            entryName={entryName}
            onCancel={() => setRequesting(false)}
            onDone={async () => {
              setRequesting(false);
              await onRequested(`Review requested for ${entryName}.`);
            }}
          />
        ) : (
          <Button type="button" size="sm" variant="outline" className="min-h-11" onClick={() => setRequesting(true)} aria-label={`Request a review of ${entryName}`}>
            Request a review
          </Button>
        ))}
    </div>
  );
}

function ReviewRequestForm({
  kind,
  entryId,
  entryName,
  onCancel,
  onDone,
}: {
  kind: "skill" | "language";
  entryId: string;
  entryName: string;
  onCancel: () => void;
  onDone: () => Promise<void>;
}) {
  const id = useId();
  const messageId = `${id}-message`;
  const [length, setLength] = useState(0);
  const [busy, setBusy] = useState(false);
  const [fieldError, setFieldError] = useState<string | null>(null);
  const [formError, setFormError] = useState<string | null>(null);

  async function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const text = String(new FormData(event.currentTarget).get("message") ?? "").trim();
    setBusy(true);
    setFieldError(null);
    setFormError(null);
    try {
      await api.post(`/me/talent/${kind === "skill" ? "skills" : "languages"}/${entryId}/appeal`, text === "" ? {} : { message: text });
      await onDone();
    } catch (e) {
      if (e instanceof ApiError && e.status === 429 && e.retryAt) {
        setFormError(`${moderationText.limit} You can request another review after ${formatDateTime(e.retryAt)}.`);
      } else if (e instanceof ApiError && e.status === 422) {
        setFieldError(e.field("message") ?? null);
        setFormError(e.field("entry") ?? (e.field("message") ? null : e.message));
      } else if (e instanceof ApiError && e.status === 404) {
        setFormError("This entry no longer exists. Refresh the page and try again.");
      } else {
        setFormError(describeError(e));
      }
    } finally {
      setBusy(false);
    }
  }

  return (
    <form onSubmit={onSubmit} noValidate aria-label={`Request a review of ${entryName}`} className="space-y-2 rounded-md border bg-background p-3 text-foreground">
      {formError && <FormMessage tone="error">{formError}</FormMessage>}
      <div className="space-y-1.5">
        <Label htmlFor={messageId}>Message for the reviewer (optional)</Label>
        <textarea
          id={messageId}
          name="message"
          rows={3}
          maxLength={MESSAGE_MAX}
          onChange={(e) => setLength(e.target.value.length)}
          aria-invalid={fieldError ? true : undefined}
          aria-describedby={[`${messageId}-count`, `${messageId}-limit`, fieldError ? `${messageId}-error` : null].filter(Boolean).join(" ")}
          className="w-full rounded-md border bg-background p-2 text-sm"
        />
        <p id={`${messageId}-count`} className="text-xs text-muted-foreground">
          {length} of {MESSAGE_MAX} characters
        </p>
        <p id={`${messageId}-limit`} className="text-xs text-muted-foreground">
          {moderationText.limit}
        </p>
        {fieldError && (
          <p id={`${messageId}-error`} className="text-sm text-destructive">
            {fieldError}
          </p>
        )}
      </div>
      <div className="flex flex-wrap gap-2">
        <Button type="submit" size="sm" className="min-h-11" disabled={busy}>
          {busy ? "Sending…" : "Send review request"}
        </Button>
        <Button type="button" size="sm" variant="outline" className="min-h-11" onClick={onCancel} disabled={busy}>
          Cancel
        </Button>
      </div>
    </form>
  );
}
