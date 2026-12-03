"use client";

import { useRouter } from "next/navigation";
import { useState, type FormEvent } from "react";

import { FormMessage } from "@/components/forms/form-parts";
import { Button } from "@/components/ui/button";
import { Label } from "@/components/ui/label";
import { ApiError, api, describeError } from "@/lib/api-client";
import type { ModerationAction } from "@/lib/auth/types";
import { formatDay } from "@/lib/organisations";

/**
 * The organisation's moderation notices (M3.6, D-110): every action YTP took, with the reason, and
 * a way for owners to ask for a review once per action. Reporters are never shown.
 */
export function ModerationNotices({ organisationId, notices }: { organisationId: string; notices: ModerationAction[] }) {
  if (notices.length === 0) return <p className="text-sm text-muted-foreground">YTP has taken no moderation action on this organisation.</p>;
  return (
    <ul className="space-y-4" aria-label="Moderation notices">
      {notices.map((n) => (
        <Notice key={n.id} organisationId={organisationId} notice={n} />
      ))}
    </ul>
  );
}

function Notice({ organisationId, notice: n }: { organisationId: string; notice: ModerationAction }) {
  const router = useRouter();
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState<{ tone: "success" | "error"; text: string } | null>(null);

  async function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setBusy(true);
    setMessage(null);
    try {
      await api.post(`/employer/organisations/${organisationId}/moderation/${n.id}/appeal`, { message: new FormData(event.currentTarget).get("message") });
      setMessage({ tone: "success", text: "Review requested. Another member of the YTP team will decide." });
      router.refresh();
    } catch (e) {
      setMessage({ tone: "error", text: e instanceof ApiError ? (Object.values(e.errors)[0]?.[0] ?? e.message) : describeError(e) });
    } finally {
      setBusy(false);
    }
  }

  return (
    <li className="space-y-2 rounded-xl border bg-card p-5 text-sm">
      <p className="font-semibold text-brand-navy">
        {n.label}
        {n.posting && `: ${n.posting.title}`}
      </p>
      <p className="text-muted-foreground">
        {formatDay(n.at)} · YTP{n.reversed && " · since reversed"}
      </p>
      <p className="whitespace-pre-line">{n.reason}</p>
      {n.appeal && (
        <p>
          Review: {n.appeal.status === "pending" ? "waiting for a decision" : n.appeal.status === "overturned" ? "the action was overturned" : "the action was upheld"}
          {n.appeal.decision_reason && ` (${n.appeal.decision_reason})`}
        </p>
      )}
      <div role="status" aria-live="polite">
        {message && <FormMessage tone={message.tone}>{message.text}</FormMessage>}
      </div>
      {n.can_appeal && (
        <form aria-label={`Ask for a review of: ${n.label}`} onSubmit={onSubmit} className="space-y-2">
          <Label htmlFor={`appeal-${n.id}`}>Ask for a review (explain what is wrong or what you have changed)</Label>
          <textarea id={`appeal-${n.id}`} name="message" required minLength={3} maxLength={2000} rows={3} className="w-full rounded-md border bg-background p-2" />
          <Button type="submit" variant="outline" className="min-h-11" disabled={busy}>
            Ask for a review
          </Button>
        </form>
      )}
    </li>
  );
}
