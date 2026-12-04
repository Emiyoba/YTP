"use client";

import { useId, useState, type FormEvent } from "react";

import { FormMessage } from "@/components/forms/form-parts";
import { Button } from "@/components/ui/button";
import { Label } from "@/components/ui/label";
import { ApiError, api, describeError } from "@/lib/api-client";
import { REPORT_REASONS } from "@/lib/moderation";

/**
 * Report a posting or an organisation (M3.6, D-110). Signed-in people only; the organisation is
 * never told who reported. Folded away until asked for.
 */
export function ReportForm({
  postingId,
  organisationId,
  invitationId,
  what,
}: {
  postingId?: string;
  organisationId?: string;
  /** M3.7: report an invitation to apply the person received. */
  invitationId?: string;
  what: string;
}) {
  const uid = useId();
  const [open, setOpen] = useState(false);
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState<{ tone: "success" | "error"; text: string } | null>(null);

  async function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    setBusy(true);
    setMessage(null);
    try {
      const reason = { reason: form.get("reason"), details: form.get("details") || null };
      const res = invitationId
        ? await api.post<{ data: { message: string } }>(`/me/talent-invitations/${invitationId}/report`, reason)
        : await api.post<{ data: { message: string } }>("/opportunity-reports", {
            posting_id: postingId ?? null,
            organisation_id: postingId ? null : (organisationId ?? null),
            ...reason,
          });
      setMessage({ tone: "success", text: res.data.message });
      setOpen(false);
    } catch (e) {
      setMessage({ tone: "error", text: e instanceof ApiError ? (Object.values(e.errors)[0]?.[0] ?? e.message) : describeError(e) });
    } finally {
      setBusy(false);
    }
  }

  return (
    <div className="space-y-2 text-sm">
      <div role="status" aria-live="polite">
        {message && <FormMessage tone={message.tone}>{message.text}</FormMessage>}
      </div>
      {!open ? (
        <Button type="button" variant="ghost" className="min-h-11 px-2 text-muted-foreground" onClick={() => setOpen(true)}>
          Report {what}
        </Button>
      ) : (
        <form aria-label={`Report ${what}`} onSubmit={onSubmit} className="space-y-3 rounded-lg border p-3">
          <div className="space-y-1.5">
            <Label htmlFor={`${uid}-reason`}>What is wrong?</Label>
            <select id={`${uid}-reason`} name="reason" className="min-h-11 w-full rounded-md border bg-background px-2 text-sm">
              {REPORT_REASONS.map((r) => (
                <option key={r.value} value={r.value}>
                  {r.label}
                </option>
              ))}
            </select>
          </div>
          <div className="space-y-1.5">
            <Label htmlFor={`${uid}-details`}>Details (needed for “Something else”)</Label>
            <textarea id={`${uid}-details`} name="details" maxLength={1000} rows={3} className="w-full rounded-md border bg-background p-2 text-sm" />
          </div>
          <p className="text-xs text-muted-foreground">The YTP team reviews every report. The organisation is not told who reported it.</p>
          <div className="flex flex-wrap gap-2">
            <Button type="submit" className="min-h-11" disabled={busy}>
              {busy ? "Sending…" : "Send report"}
            </Button>
            <Button type="button" variant="outline" className="min-h-11" onClick={() => setOpen(false)}>
              Cancel
            </Button>
          </div>
        </form>
      )}
    </div>
  );
}
