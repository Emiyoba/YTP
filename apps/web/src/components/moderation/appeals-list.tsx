"use client";

import { useRouter } from "next/navigation";
import { useState, type FormEvent } from "react";

import { FormMessage } from "@/components/forms/form-parts";
import { Button } from "@/components/ui/button";
import { Label } from "@/components/ui/label";
import { ApiError, api, describeError } from "@/lib/api-client";
import type { ModerationAppeal } from "@/lib/auth/types";
import { formatDay } from "@/lib/organisations";

/** Requests for review (M3.6): decided by a moderator other than the one who acted. */
export function AppealsList({ appeals }: { appeals: ModerationAppeal[] }) {
  return (
    <ul className="space-y-4" aria-label="Requests for review">
      {appeals.map((a) => (
        <AppealItem key={a.id} appeal={a} />
      ))}
    </ul>
  );
}

function AppealItem({ appeal: a }: { appeal: ModerationAppeal }) {
  const router = useRouter();
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState<{ tone: "success" | "error"; text: string } | null>(null);

  async function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const submitter = (event.nativeEvent as SubmitEvent).submitter as HTMLButtonElement | null;
    const reason = String(new FormData(event.currentTarget).get("reason") ?? "");
    setBusy(true);
    setMessage(null);
    try {
      await api.post(`/admin/opportunity-moderation/appeals/${a.id}/decide`, { decision: submitter?.value ?? "upheld", reason });
      setMessage({ tone: "success", text: "Decision recorded." });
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
        {a.organisation.name}: {a.action.label}
        {a.action.posting && ` · ${a.action.posting.title}`}
      </p>
      <p className="text-muted-foreground">
        Action on {formatDay(a.action.at)} by {a.action.moderator ?? "a former moderator"}: {a.action.reason}
      </p>
      <blockquote className="border-l-4 pl-3 whitespace-pre-line">{a.message}</blockquote>
      <div role="status" aria-live="polite">
        {message && <FormMessage tone={message.tone}>{message.text}</FormMessage>}
      </div>
      {a.status !== "pending" ? (
        <p>
          Decided: {a.status} by {a.decided_by}
          {a.decision_reason && ` (${a.decision_reason})`}
        </p>
      ) : a.mine ? (
        <p className="text-muted-foreground">You took this action, so another moderator must decide.</p>
      ) : (
        <form aria-label={`Decide the review for ${a.organisation.name}`} onSubmit={onSubmit} className="space-y-2">
          <Label htmlFor={`decide-${a.id}`}>Reason for the decision (the organisation sees it)</Label>
          <textarea id={`decide-${a.id}`} name="reason" required minLength={3} maxLength={2000} rows={2} className="w-full rounded-md border bg-background p-2" />
          <div className="flex flex-wrap gap-2">
            <Button type="submit" name="decision" value="overturned" className="min-h-11" disabled={busy}>
              Overturn (undo the action)
            </Button>
            <Button type="submit" name="decision" value="upheld" variant="outline" className="min-h-11" disabled={busy}>
              Uphold
            </Button>
          </div>
        </form>
      )}
    </li>
  );
}
