"use client";

import { useRouter } from "next/navigation";
import { useState, type FormEvent } from "react";

import { FormMessage } from "@/components/forms/form-parts";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Label } from "@/components/ui/label";
import { ApiError, api, describeError } from "@/lib/api-client";
import type { ModerationTarget } from "@/lib/auth/types";
import { ACTION_HELP, ACTION_LABEL } from "@/lib/moderation";
import { formatDay } from "@/lib/organisations";

function errorText(e: unknown): string {
  if (e instanceof ApiError) return Object.values(e.errors)[0]?.[0] ?? e.message;
  return describeError(e);
}

/**
 * One reported posting or organisation for moderators (M3.6, D-110): what it says, its reports
 * (never who made them), the actions so far, and an action with a reason, or dismissing the reports.
 */
export function ModerationTargetPanel({ target: t }: { target: ModerationTarget }) {
  const router = useRouter();
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState<{ tone: "success" | "error"; text: string } | null>(null);
  const open = t.reports.filter((r) => r.status === "open");

  async function run(action: () => Promise<unknown>, success: string) {
    setBusy(true);
    setMessage(null);
    try {
      await action();
      setMessage({ tone: "success", text: success });
      router.refresh();
    } catch (e) {
      setMessage({ tone: "error", text: errorText(e) });
    } finally {
      setBusy(false);
    }
  }

  function onAct(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    void run(
      () =>
        api.post("/admin/opportunity-moderation/actions", {
          organisation_id: t.organisation.id,
          posting_id: t.posting?.id ?? null,
          action: form.get("action"),
          reason: form.get("reason"),
        }),
      "Action recorded. The organisation sees it with your reason.",
    );
  }

  return (
    <div className="space-y-6 text-sm">
      <div role="status" aria-live="polite" aria-label="Moderation messages">
        {message && <FormMessage tone={message.tone}>{message.text}</FormMessage>}
      </div>
      <section aria-labelledby="what-heading" className="space-y-2 rounded-xl border bg-card p-5">
        <div className="flex flex-wrap items-center justify-between gap-2">
          <h2 id="what-heading" className="font-semibold text-brand-navy">
            {t.posting ? "The posting" : "The organisation"}
          </h2>
          <div className="flex flex-wrap gap-1">
            {t.posting && <Badge variant="outline">{t.posting.moderation_status}</Badge>}
            {t.organisation.suspended && <Badge variant="destructive">Organisation suspended</Badge>}
          </div>
        </div>
        <p>
          <span className="font-medium">{t.organisation.name}</span>
          {t.organisation.verified ? " · verified" : " · not verified"}
        </p>
        {t.posting && (
          <div className="space-y-2">
            <p className="font-medium">{t.posting.title}</p>
            {[t.posting.description, t.posting.responsibilities, t.posting.requirements]
              .filter(Boolean)
              .map((text, i) => (
                <p key={i} className="whitespace-pre-line text-muted-foreground">
                  {text}
                </p>
              ))}
          </div>
        )}
      </section>

      <section aria-labelledby="reports-heading" className="space-y-2 rounded-xl border bg-card p-5">
        <h2 id="reports-heading" className="font-semibold text-brand-navy">
          Reports
        </h2>
        {t.reports.length === 0 ? (
          <p className="text-muted-foreground">No reports.</p>
        ) : (
          <ul className="space-y-2">
            {t.reports.map((r) => (
              <li key={r.id}>
                <span className="font-medium">{r.reason_label}</span>
                {r.automatic && <Badge variant="outline" className="ml-2">Automatic flag</Badge>}
                <span className="text-muted-foreground">
                  {" "}
                  · {formatDay(r.at)} · {r.status}
                </span>
                {r.details && <p className="whitespace-pre-line text-muted-foreground">{r.details}</p>}
                {r.invitation && (
                  <div className="mt-1 rounded-md bg-secondary p-2 text-xs">
                    <p className="font-medium">Reported invitation to apply: {r.invitation.posting_title ?? "a removed posting"}</p>
                    {r.invitation.message ? <p className="whitespace-pre-line">{r.invitation.message}</p> : <p>No message was sent.</p>}
                  </div>
                )}
              </li>
            ))}
          </ul>
        )}
        {open.length > 0 && (
          <Button
            type="button"
            variant="outline"
            className="min-h-11"
            disabled={busy}
            onClick={() =>
              void run(
                () => api.post("/admin/opportunity-moderation/dismiss", { organisation_id: t.organisation.id, posting_id: t.posting?.id ?? null }),
                "Reports dismissed.",
              )
            }
          >
            Dismiss the open reports
          </Button>
        )}
      </section>

      <form aria-label="Take an action" onSubmit={onAct} className="space-y-3 rounded-xl border bg-card p-5">
        <fieldset className="space-y-2">
          <legend className="font-semibold text-brand-navy">Action</legend>
          {t.available.map((a, i) => (
            <div key={a} className="flex items-start gap-3">
              <input id={`act-${a}`} type="radio" name="action" value={a} defaultChecked={i === 0} className="mt-1 size-5" />
              <Label htmlFor={`act-${a}`} className="font-normal leading-snug">
                <span className="font-medium">{ACTION_LABEL[a]}</span>
                <span className="block text-muted-foreground">{ACTION_HELP[a]}</span>
              </Label>
            </div>
          ))}
        </fieldset>
        <div className="space-y-1.5">
          <Label htmlFor="mod-reason">Reason (the organisation sees it)</Label>
          <textarea id="mod-reason" name="reason" required minLength={3} maxLength={2000} rows={3} className="w-full rounded-md border bg-background p-2" />
        </div>
        <Button type="submit" className="min-h-11" disabled={busy}>
          {busy ? "Saving…" : "Record the action"}
        </Button>
      </form>

      {t.actions.length > 0 && (
        <section aria-labelledby="actions-heading" className="space-y-2 rounded-xl border bg-card p-5">
          <h2 id="actions-heading" className="font-semibold text-brand-navy">
            Actions so far
          </h2>
          <ul className="space-y-2">
            {t.actions.map((a) => (
              <li key={a.id}>
                <span className="font-medium">{a.label}</span>
                {a.posting && !t.posting && <span> · {a.posting.title}</span>}
                <span className="text-muted-foreground">
                  {" "}
                  · {formatDay(a.at)}
                  {a.moderator && ` · ${a.moderator}`}
                  {a.reversed && " · reversed"}
                </span>
                <p className="whitespace-pre-line text-muted-foreground">{a.reason}</p>
                {a.appeal && (
                  <p className="text-xs">
                    Review requested: {a.appeal.status}
                    {a.appeal.decision_reason && ` (${a.appeal.decision_reason})`}
                  </p>
                )}
              </li>
            ))}
          </ul>
        </section>
      )}
    </div>
  );
}
