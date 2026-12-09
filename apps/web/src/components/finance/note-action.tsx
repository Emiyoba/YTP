"use client";

import { useRouter } from "next/navigation";
import { useId, useState } from "react";

import { FormMessage } from "@/components/forms/form-parts";
import { Button } from "@/components/ui/button";
import { Label } from "@/components/ui/label";
import { ApiError, api, describeError } from "@/lib/api-client";

type Option = { value: string; label: string };

/**
 * A finance action that needs a written note (M4.6, D-122): requesting a refund, recording a reversal,
 * approving or rejecting a request, resolving a finding. Optionally a choice (for example the refund
 * reason). The API checks the permission and the two-person rule; this form only collects input.
 */
export function NoteAction({
  path,
  title,
  submitLabel,
  noteLabel = "Note",
  noteHint = "At least 10 characters. Recorded with your name in the audit log.",
  choice,
  extra,
  variant = "default",
  doneMessage,
  confirmText,
  field = "note",
}: {
  path: string;
  title: string;
  submitLabel: string;
  noteLabel?: string;
  noteHint?: string;
  choice?: { name: string; label: string; options: Option[] };
  extra?: Record<string, unknown>;
  variant?: "default" | "outline" | "destructive";
  doneMessage: string;
  /** A box the person must tick first, for actions that take effect at once (M4.8: taking a package off sale). */
  confirmText?: string;
  /** The name the API expects for the text (M5a: "reason" or "message"). */
  field?: string;
}) {
  const router = useRouter();
  const id = useId();
  const [note, setNote] = useState("");
  const [picked, setPicked] = useState("");
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [done, setDone] = useState(false);
  const [confirmed, setConfirmed] = useState(false);

  async function submit(event: React.FormEvent) {
    event.preventDefault();
    setError(null);
    if (choice && !picked) return setError(`Choose ${choice.label.toLowerCase()}.`);
    if (note.trim().length < 10) return setError("Write a note of at least 10 characters.");
    if (confirmText && !confirmed) return setError("Tick the box to confirm.");
    setBusy(true);
    try {
      await api.post(path, { ...extra, ...(choice ? { [choice.name]: picked } : {}), [field]: note.trim() });
      setDone(true);
      setNote("");
      setConfirmed(false);
      router.refresh();
    } catch (e) {
      setError(e instanceof ApiError ? (Object.values(e.errors)[0]?.[0] ?? e.message) : describeError(e));
    } finally {
      setBusy(false);
    }
  }

  return (
    <form onSubmit={submit} aria-label={title} className="space-y-3 rounded-xl border bg-card p-4" noValidate>
      <h3 className="font-medium">{title}</h3>
      {choice && (
        <div className="space-y-1.5">
          <Label htmlFor={`${id}-choice`}>{choice.label}</Label>
          <select id={`${id}-choice`} value={picked} onChange={(e) => setPicked(e.target.value)} className="h-11 w-full rounded-md border bg-background px-2 text-sm">
            <option value="">Choose…</option>
            {choice.options.map((o) => (
              <option key={o.value} value={o.value}>
                {o.label}
              </option>
            ))}
          </select>
        </div>
      )}
      <div className="space-y-1.5">
        <Label htmlFor={`${id}-note`}>{noteLabel}</Label>
        <textarea
          id={`${id}-note`}
          value={note}
          onChange={(e) => setNote(e.target.value)}
          maxLength={500}
          rows={3}
          aria-describedby={`${id}-hint`}
          className="w-full rounded-md border bg-background px-3 py-2 text-sm"
        />
        <p id={`${id}-hint`} className="text-xs text-muted-foreground">
          {noteHint}
        </p>
      </div>
      {confirmText && (
        <label className="flex min-h-11 items-center gap-2 text-sm">
          <input type="checkbox" checked={confirmed} onChange={(e) => setConfirmed(e.target.checked)} className="size-4" />
          {confirmText}
        </label>
      )}
      {error && <FormMessage tone="error">{error}</FormMessage>}
      {done && !error && <FormMessage tone="success">{doneMessage}</FormMessage>}
      <Button type="submit" variant={variant} disabled={busy} className={variant === "destructive" ? "min-h-11 text-red-800" : "min-h-11"}>
        {busy ? "Saving…" : submitLabel}
      </Button>
    </form>
  );
}
