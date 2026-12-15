"use client";

import { useState, type FormEvent } from "react";

import { FormMessage } from "@/components/forms/form-parts";
import { ProviderStatusBadge } from "@/components/learning/status-badge";
import { Button } from "@/components/ui/button";
import { Label } from "@/components/ui/label";
import { ApiError, api, describeError } from "@/lib/api-client";
import type { StaffProvider } from "@/lib/learning";

type Action = "approve" | "refuse" | "suspend" | "reinstate";

const ACTION_LABEL: Record<Action, string> = { approve: "Approve", refuse: "Refuse", suspend: "Suspend", reinstate: "Reinstate" };
const DONE: Record<Action, string> = { approve: "Approved.", refuse: "Refused.", suspend: "Suspended.", reinstate: "Reinstated." };

/**
 * Staff decisions on learning providers (M8.2 §11.2): `learning.providers.manage`. Refusing and suspending
 * need a reason, which the provider sees. The list comes from the server page; it changes only after an action.
 */
export function AdminProviders({ initial }: { initial: StaffProvider[] }) {
  const [providers, setProviders] = useState(initial);

  if (providers.length === 0) {
    return <p className="rounded-xl border border-dashed p-6 text-center text-sm text-muted-foreground">No learning providers here.</p>;
  }

  return (
    <ul aria-label="Learning providers" className="space-y-4">
      {providers.map((p) => (
        <li key={p.id}>
          <ProviderCard provider={p} onChange={(next) => setProviders((all) => all.map((x) => (x.id === next.id ? next : x)))} />
        </li>
      ))}
    </ul>
  );
}

function ProviderCard({ provider: p, onChange }: { provider: StaffProvider; onChange: (p: StaffProvider) => void }) {
  const [message, setMessage] = useState<{ tone: "success" | "error"; text: string } | null>(null);
  const [reasonError, setReasonError] = useState<string | undefined>();
  const [pending, setPending] = useState(false);
  const actions: Action[] = p.status === "requested" ? ["approve", "refuse"] : p.status === "approved" ? ["suspend"] : p.status === "suspended" ? ["reinstate"] : [];
  const needsReason = actions.some((a) => a === "refuse" || a === "suspend");
  const reasonId = `reason-${p.id}`;

  async function act(action: Action, reason: string) {
    setPending(true);
    setMessage(null);
    setReasonError(undefined);
    try {
      onChange((await api.post<{ data: StaffProvider }>(`/admin/learning/providers/${p.id}/${action}`, action === "refuse" || action === "suspend" ? { reason } : {})).data);
      setMessage({ tone: "success", text: DONE[action] });
    } catch (e) {
      if (e instanceof ApiError && e.status === 422 && e.field("reason")) setReasonError(e.field("reason"));
      setMessage({ tone: "error", text: e instanceof ApiError && e.field("reason") ? (e.field("reason") as string) : describeError(e) });
    } finally {
      setPending(false);
    }
  }

  function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const submitter = (event.nativeEvent as SubmitEvent).submitter as HTMLButtonElement | null;
    const action = (submitter?.value ?? actions[0]) as Action;
    void act(action, String(new FormData(event.currentTarget).get("reason") ?? "").trim());
  }

  const who = p.organisation ? p.organisation.name : p.trainer ? `${p.trainer.name} (trainer)` : "Unknown";

  return (
    <article aria-label={`Provider: ${p.public_name}`} className="space-y-3 rounded-xl border bg-card p-5">
      <div className="flex flex-wrap items-start justify-between gap-2">
        <div className="min-w-0">
          <h3 className="font-semibold break-words text-brand-navy">{p.public_name}</h3>
          <p className="text-sm break-words text-muted-foreground">
            {p.kind === "organisation" ? "Organisation" : "Individual trainer"}: {who}
            {p.organisation && !p.organisation.verified && " · not verified"}
            {p.organisation?.suspended && " · organisation suspended"}
          </p>
        </div>
        <ProviderStatusBadge status={p.status} />
      </div>
      {p.about && <p className="text-sm break-words whitespace-pre-line">{p.about}</p>}
      {p.reason && <p className="text-sm text-muted-foreground">Last reason given: {p.reason}</p>}
      {message && <FormMessage tone={message.tone}>{message.text}</FormMessage>}
      {actions.length > 0 && (
        <form aria-label={`Decide on ${p.public_name}`} onSubmit={onSubmit} className="space-y-3 border-t pt-3" noValidate>
          {needsReason && (
            <div className="space-y-1.5">
              <Label htmlFor={reasonId}>{p.status === "requested" ? "Reason, if you refuse (the organisation sees it)" : "Reason for suspending (the provider sees it)"}</Label>
              <textarea
                id={reasonId}
                name="reason"
                rows={2}
                maxLength={500}
                aria-invalid={reasonError ? true : undefined}
                className="w-full rounded-md border bg-background px-3 py-2 text-sm"
              />
            </div>
          )}
          <div className="flex flex-wrap gap-2">
            {actions.map((a) => (
              <Button key={a} type="submit" name="action" value={a} variant={a === "approve" || a === "reinstate" ? "default" : "outline"} className="min-h-11" disabled={pending}>
                {ACTION_LABEL[a]} {p.public_name}
              </Button>
            ))}
          </div>
        </form>
      )}
    </article>
  );
}
