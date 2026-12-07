"use client";

import { useRouter } from "next/navigation";
import { useState } from "react";

import { Field, FormMessage } from "@/components/forms/form-parts";
import { Button } from "@/components/ui/button";
import { Label } from "@/components/ui/label";
import { ApiError, api, describeError } from "@/lib/api-client";

/** A one-click finance action with no input, for example running reconciliation (M4.6, D-122). */
export function PostButton({ path, label, doneMessage, variant = "outline" }: { path: string; label: string; doneMessage: string; variant?: "default" | "outline" }) {
  const router = useRouter();
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState<{ tone: "error" | "success"; text: string } | null>(null);

  async function run() {
    setBusy(true);
    setMessage(null);
    try {
      await api.post(path);
      setMessage({ tone: "success", text: doneMessage });
      router.refresh();
    } catch (e) {
      setMessage({ tone: "error", text: describeError(e) });
    } finally {
      setBusy(false);
    }
  }

  return (
    <div className="space-y-2">
      <Button type="button" variant={variant} onClick={() => void run()} disabled={busy} className="min-h-11">
        {busy ? "Working…" : label}
      </Button>
      {message && <FormMessage tone={message.tone}>{message.text}</FormMessage>}
    </div>
  );
}

/**
 * Requesting a credit award or a manual adjustment for one person (M4.6, D-122; F7, F14). Nothing changes
 * until someone else approves it. Only the kinds the staff member may request are offered.
 */
export function CreditRequestForm({ personId, kinds }: { personId: string; kinds: ("award" | "adjustment")[] }) {
  const router = useRouter();
  const [kind, setKind] = useState(kinds[0]);
  const [credits, setCredits] = useState("");
  const [note, setNote] = useState("");
  const [reference, setReference] = useState("");
  const [busy, setBusy] = useState(false);
  const [errors, setErrors] = useState<Record<string, string | undefined>>({});
  const [message, setMessage] = useState<{ tone: "error" | "success"; text: string } | null>(null);

  async function submit(event: React.FormEvent) {
    event.preventDefault();
    setErrors({});
    setMessage(null);
    const amount = Number(credits);
    const found: Record<string, string> = {};
    if (!Number.isInteger(amount) || amount === 0) found.credits = "Enter a whole number of credits other than zero.";
    else if (kind === "award" && amount < 0) found.credits = "An award must be more than zero.";
    if (note.trim().length < 10) found.note = "Write a note of at least 10 characters.";
    if (Object.keys(found).length > 0) return setErrors(found);
    setBusy(true);
    try {
      await api.post("/admin/finance/credit-requests", { kind, user_id: personId, credits: amount, note: note.trim(), related_reference: reference.trim() || null });
      setMessage({ tone: "success", text: "Request saved. Another finance staff member must approve it." });
      setCredits("");
      setNote("");
      setReference("");
      router.refresh();
    } catch (e) {
      if (e instanceof ApiError && Object.keys(e.errors).length > 0) setErrors({ credits: e.field("credits"), note: e.field("note") });
      else setMessage({ tone: "error", text: describeError(e) });
    } finally {
      setBusy(false);
    }
  }

  return (
    <form onSubmit={submit} aria-label="Request credits" className="space-y-3 rounded-xl border bg-card p-4" noValidate>
      <h3 className="font-medium">Request an award or adjustment</h3>
      {kinds.length > 1 && (
        <div className="space-y-1.5">
          <Label htmlFor="request-kind">Kind</Label>
          <select id="request-kind" value={kind} onChange={(e) => setKind(e.target.value as "award" | "adjustment")} className="h-11 w-full rounded-md border bg-background px-2 text-sm">
            <option value="award">Award (free credits for an approved programme)</option>
            <option value="adjustment">Adjustment (correction; may be negative)</option>
          </select>
        </div>
      )}
      <Field id="request-credits" label="Credits" inputMode="numeric" value={credits} onChange={(e) => setCredits(e.target.value)} error={errors.credits} hint={kind === "adjustment" ? "Use a minus sign to take credits away. A balance never goes below zero." : undefined} />
      <div className="space-y-1.5">
        <Label htmlFor="request-note">Reason</Label>
        <textarea
          id="request-note"
          value={note}
          onChange={(e) => setNote(e.target.value)}
          maxLength={500}
          rows={3}
          aria-invalid={errors.note ? true : undefined}
          aria-describedby={errors.note ? "request-note-error" : undefined}
          className="w-full rounded-md border bg-background px-3 py-2 text-sm"
        />
        {errors.note && (
          <p id="request-note-error" className="text-sm text-destructive">
            {errors.note}
          </p>
        )}
      </div>
      <Field id="request-reference" label="Related reference (optional)" value={reference} onChange={(e) => setReference(e.target.value)} maxLength={60} hint="For example a payment reference or programme code." />
      {message && <FormMessage tone={message.tone}>{message.text}</FormMessage>}
      <Button type="submit" disabled={busy} className="min-h-11">
        {busy ? "Saving…" : "Request for approval"}
      </Button>
    </form>
  );
}
