"use client";

import { useRouter } from "next/navigation";
import { useId, useState } from "react";

import { Field, FormMessage } from "@/components/forms/form-parts";
import { Button } from "@/components/ui/button";
import { Label } from "@/components/ui/label";
import { ApiError, api, describeError } from "@/lib/api-client";

/**
 * Asking YTP for a higher limit (M5a §1.1, D-139): why, and optionally how many. Any member may ask;
 * the owners are told. One request waits at a time.
 */
export function AskForMoreForm({
  organisationId,
  feature,
  name,
  unit,
  current,
  max,
}: {
  organisationId: string;
  feature: string;
  name: string;
  unit: string | null;
  current: number;
  max: number;
}) {
  const router = useRouter();
  const id = useId();
  const [reason, setReason] = useState("");
  const [value, setValue] = useState("");
  const [errors, setErrors] = useState<{ reason?: string; value?: string }>({});
  const [message, setMessage] = useState<{ tone: "error" | "success"; text: string } | null>(null);
  const [busy, setBusy] = useState(false);

  async function submit(event: React.FormEvent) {
    event.preventDefault();
    setMessage(null);
    const found: { reason?: string; value?: string } = {};
    if (reason.trim().length < 10) found.reason = "Say in a sentence or two why your organisation needs more (at least 10 characters).";
    const number = value.trim() === "" ? null : Number(value);
    if (number !== null && (!Number.isInteger(number) || number <= current || number > max)) found.value = `Enter a whole number above ${current} and at most ${max}, or leave it empty.`;
    setErrors(found);
    if (found.reason || found.value) return;
    setBusy(true);
    try {
      await api.post(`/employer/organisations/${organisationId}/allowances/requests`, { feature, reason: reason.trim(), value: number });
      setMessage({ tone: "success", text: "Request sent. YTP will tell you and your organisation's owners when it is decided." });
      setReason("");
      setValue("");
      router.refresh();
    } catch (e) {
      if (e instanceof ApiError && Object.keys(e.errors).length > 0) setErrors({ reason: e.field("reason"), value: e.field("value") });
      else setMessage({ tone: "error", text: describeError(e) });
    } finally {
      setBusy(false);
    }
  }

  return (
    <form onSubmit={submit} aria-label={`Ask YTP for more ${unit ?? name}`} className="space-y-3 rounded-xl border bg-card p-4" noValidate>
      <h3 className="font-medium">Ask YTP for a higher limit</h3>
      <div className="space-y-1.5">
        <Label htmlFor={`${id}-reason`}>Why does your organisation need more?</Label>
        <textarea
          id={`${id}-reason`}
          value={reason}
          onChange={(e) => setReason(e.target.value)}
          maxLength={500}
          rows={3}
          aria-invalid={errors.reason ? true : undefined}
          aria-describedby={`${id}-reason-hint${errors.reason ? ` ${id}-reason-error` : ""}`}
          className="w-full rounded-md border bg-background px-3 py-2 text-sm"
        />
        <p id={`${id}-reason-hint`} className="text-xs text-muted-foreground">
          For example a recruitment drive or a programme you take part in. Up to 500 characters.
        </p>
        {errors.reason && (
          <p id={`${id}-reason-error`} className="text-sm text-destructive">
            {errors.reason}
          </p>
        )}
      </div>
      <Field
        id={`${id}-value`}
        label={`How many ${unit ?? ""} would you need? (optional)`.replace("  ", " ")}
        inputMode="numeric"
        inputClassName="h-11 max-w-40"
        value={value}
        onChange={(e) => setValue(e.target.value)}
        error={errors.value}
      />
      <div role="status" aria-live="polite">
        {message && <FormMessage tone={message.tone}>{message.text}</FormMessage>}
      </div>
      <Button type="submit" className="min-h-11" disabled={busy}>
        {busy ? "Sending…" : "Send the request"}
      </Button>
    </form>
  );
}

/** The person who asked may withdraw a request while it waits. */
export function WithdrawRequestButton({ organisationId, requestId }: { organisationId: string; requestId: string }) {
  const router = useRouter();
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  async function withdraw() {
    setBusy(true);
    setError(null);
    try {
      await api.post(`/employer/organisations/${organisationId}/allowances/requests/${requestId}/withdraw`);
      router.refresh();
    } catch (e) {
      setError(describeError(e));
    } finally {
      setBusy(false);
    }
  }

  return (
    <div className="space-y-2">
      <Button type="button" variant="outline" className="min-h-11" disabled={busy} onClick={withdraw}>
        {busy ? "Withdrawing…" : "Withdraw my request"}
      </Button>
      {error && <FormMessage tone="error">{error}</FormMessage>}
    </div>
  );
}
