"use client";

import { useRouter } from "next/navigation";
import { useState } from "react";

import { Field, FormMessage } from "@/components/forms/form-parts";
import { Button } from "@/components/ui/button";
import { Label } from "@/components/ui/label";
import { ApiError, api, describeError } from "@/lib/api-client";
import { bigChangeWarning, formatMinor, outsideLimits, toMinor, type PriceLimits, type StaffPackage } from "@/lib/finance";

type Errors = Record<string, string | undefined>;

function Reason({ id, value, onChange, error }: { id: string; value: string; onChange: (v: string) => void; error?: string }) {
  return (
    <div className="space-y-1.5">
      <Label htmlFor={id}>Reason for the request</Label>
      <textarea
        id={id}
        value={value}
        onChange={(e) => onChange(e.target.value)}
        maxLength={500}
        rows={3}
        aria-invalid={error ? true : undefined}
        aria-describedby={`${id}-hint${error ? ` ${id}-error` : ""}`}
        className="w-full rounded-md border bg-background px-3 py-2 text-sm"
      />
      <p id={`${id}-hint`} className="text-xs text-muted-foreground">
        At least 10 characters. Recorded with your name in the audit log.
      </p>
      {error && (
        <p id={`${id}-error`} className="text-sm text-destructive">
          {error}
        </p>
      )}
    </div>
  );
}

/** Checks a typed price against the limits; returns minor units, or an error message. */
function readPrice(text: string, currency: "ZMW" | "USD", limits: PriceLimits): { amount?: number; error?: string } {
  const amount = toMinor(text);
  if (amount === null) return { error: "Enter an amount such as 60 or 60.50." };
  if (outsideLimits(amount, currency, limits)) return { error: `Enter an amount from ${limits[currency].display}.` };
  return { amount };
}

/**
 * Proposing a change to one package (M4.8, D-124): a new name, a new kwacha price, a new dollar price,
 * or (when off sale) putting it back on sale. Nothing changes until someone else approves it. Before
 * sending, the form shows old → new for each amount and warns when a price moves by more than half.
 */
export function PriceChangeForm({ pkg, limits }: { pkg: StaffPackage; limits: PriceLimits }) {
  const router = useRouter();
  const [name, setName] = useState("");
  const [zmw, setZmw] = useState("");
  const [usd, setUsd] = useState("");
  const [backOnSale, setBackOnSale] = useState(false);
  const [note, setNote] = useState("");
  const [errors, setErrors] = useState<Errors>({});
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState<{ tone: "error" | "success"; text: string } | null>(null);

  const preview = (text: string, currency: "ZMW" | "USD", old: number | null) => {
    const amount = text.trim() === "" ? null : toMinor(text);
    if (amount === null) return null;
    return { line: `${old === null ? "none" : formatMinor(old, currency)} → ${formatMinor(amount, currency)}`, warning: bigChangeWarning(old, amount) };
  };
  const zmwPreview = preview(zmw, "ZMW", pkg.prices.ZMW?.amount ?? null);
  const usdPreview = preview(usd, "USD", pkg.prices.USD?.amount ?? null);

  async function submit(event: React.FormEvent) {
    event.preventDefault();
    setErrors({});
    setMessage(null);
    const found: Errors = {};
    const body: Record<string, unknown> = { kind: "change", package_id: pkg.id };
    if (name.trim() !== "") {
      if (name.trim().length < 2) found.name = "Use at least 2 characters.";
      else body.name = name.trim();
    }
    for (const [text, currency, key] of [[zmw, "ZMW", "zmw_amount"], [usd, "USD", "usd_amount"]] as const) {
      if (text.trim() === "") continue;
      const read = readPrice(text, currency, limits);
      if (read.error) found[key] = read.error;
      else body[key] = read.amount;
    }
    if (backOnSale) body.put_on_sale = true;
    if (note.trim().length < 10) found.note = "Write a reason of at least 10 characters.";
    if (!found.name && !found.zmw_amount && !found.usd_amount && !body.name && !body.zmw_amount && !body.usd_amount && !backOnSale) {
      found.form = "Give a new name, a new price, or put the package back on sale.";
    }
    if (Object.keys(found).length > 0) return setErrors(found);
    setBusy(true);
    try {
      await api.post("/admin/finance/price-requests", { ...body, note: note.trim() });
      setMessage({ tone: "success", text: "Request saved. Another finance staff member must approve it before anything changes." });
      setName("");
      setZmw("");
      setUsd("");
      setBackOnSale(false);
      setNote("");
      router.refresh();
    } catch (e) {
      if (e instanceof ApiError && Object.keys(e.errors).length > 0) setErrors({ name: e.field("name"), zmw_amount: e.field("zmw_amount"), usd_amount: e.field("usd_amount"), note: e.field("note") });
      else setMessage({ tone: "error", text: describeError(e) });
    } finally {
      setBusy(false);
    }
  }

  return (
    <form onSubmit={submit} aria-label={`Propose a change to ${pkg.name}`} className="space-y-3 rounded-xl border bg-card p-4" noValidate>
      <h3 className="font-medium">Propose a change</h3>
      <p className="text-sm text-muted-foreground">Leave a box empty to keep it as it is. The number of credits never changes: for a different number, create a new package.</p>
      <Field inputClassName="h-11" id="change-name" label="New name (optional)" value={name} onChange={(e) => setName(e.target.value)} maxLength={80} error={errors.name} />
      <Field
        inputClassName="h-11"
        id="change-zmw"
        label="New kwacha price, K (optional)"
        inputMode="decimal"
        value={zmw}
        onChange={(e) => setZmw(e.target.value)}
        error={errors.zmw_amount}
        hint={zmwPreview ? <span>{zmwPreview.line}{zmwPreview.warning && <strong className="block text-red-800">{zmwPreview.warning}</strong>}</span> : `From ${limits.ZMW.display}.`}
      />
      <Field
        inputClassName="h-11"
        id="change-usd"
        label="New dollar price, US$ (optional)"
        inputMode="decimal"
        value={usd}
        onChange={(e) => setUsd(e.target.value)}
        error={errors.usd_amount}
        hint={usdPreview ? <span>{usdPreview.line}{usdPreview.warning && <strong className="block text-red-800">{usdPreview.warning}</strong>}</span> : `From ${limits.USD.display}.`}
      />
      {!pkg.on_sale && (
        <label className="flex min-h-11 items-center gap-2 text-sm">
          <input type="checkbox" checked={backOnSale} onChange={(e) => setBackOnSale(e.target.checked)} className="size-4" />
          Put back on sale when approved
        </label>
      )}
      <Reason id="change-note" value={note} onChange={setNote} error={errors.note} />
      {errors.form && <FormMessage tone="error">{errors.form}</FormMessage>}
      {message && <FormMessage tone={message.tone}>{message.text}</FormMessage>}
      <Button type="submit" disabled={busy} className="min-h-11">
        {busy ? "Saving…" : "Send for approval"}
      </Button>
    </form>
  );
}

/** Proposing a new package (M4.8, D-124; P3, P5): both prices required; starts off sale unless asked. */
export function NewPackageForm({ limits }: { limits: PriceLimits }) {
  const router = useRouter();
  const [code, setCode] = useState("");
  const [name, setName] = useState("");
  const [credits, setCredits] = useState("");
  const [zmw, setZmw] = useState("");
  const [usd, setUsd] = useState("");
  const [onSale, setOnSale] = useState(false);
  const [note, setNote] = useState("");
  const [errors, setErrors] = useState<Errors>({});
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState<{ tone: "error" | "success"; text: string } | null>(null);

  async function submit(event: React.FormEvent) {
    event.preventDefault();
    setErrors({});
    setMessage(null);
    const found: Errors = {};
    if (!/^[a-z0-9][a-z0-9-]{1,39}$/.test(code.trim())) found.code = "Use 2 to 40 lower-case letters, digits and dashes.";
    if (name.trim().length < 2) found.name = "Use at least 2 characters.";
    const count = Number(credits);
    if (!/^\d+$/.test(credits.trim()) || count < 1 || count > 1000000) found.credits = "Enter a whole number of credits from 1 to 1,000,000.";
    const k = readPrice(zmw, "ZMW", limits);
    const d = readPrice(usd, "USD", limits);
    if (k.error) found.zmw_amount = k.error;
    if (d.error) found.usd_amount = d.error;
    if (note.trim().length < 10) found.note = "Write a reason of at least 10 characters.";
    if (Object.keys(found).length > 0) return setErrors(found);
    setBusy(true);
    try {
      await api.post("/admin/finance/price-requests", {
        kind: "new_package", code: code.trim(), name: name.trim(), credits: count, zmw_amount: k.amount, usd_amount: d.amount, put_on_sale: onSale, note: note.trim(),
      });
      setMessage({ tone: "success", text: "Request saved. Another finance staff member must approve it before the package exists." });
      setCode("");
      setName("");
      setCredits("");
      setZmw("");
      setUsd("");
      setOnSale(false);
      setNote("");
      router.refresh();
    } catch (e) {
      if (e instanceof ApiError && Object.keys(e.errors).length > 0) {
        setErrors({ code: e.field("code"), name: e.field("name"), credits: e.field("credits"), zmw_amount: e.field("zmw_amount"), usd_amount: e.field("usd_amount"), note: e.field("note") });
      } else setMessage({ tone: "error", text: describeError(e) });
    } finally {
      setBusy(false);
    }
  }

  return (
    <form onSubmit={submit} aria-label="Create a package for approval" className="space-y-3 rounded-xl border bg-card p-4" noValidate>
      <h3 className="font-medium">New package</h3>
      <div className="grid gap-3 sm:grid-cols-2">
        <Field inputClassName="h-11" id="new-code" label="Code" value={code} onChange={(e) => setCode(e.target.value)} maxLength={40} error={errors.code} hint="For example starter-30. It never changes." />
        <Field inputClassName="h-11" id="new-name" label="Name shown to buyers" value={name} onChange={(e) => setName(e.target.value)} maxLength={80} error={errors.name} />
        <Field inputClassName="h-11" id="new-credits" label="Number of credits" inputMode="numeric" value={credits} onChange={(e) => setCredits(e.target.value)} error={errors.credits} hint="Fixed once the package exists." />
        <Field inputClassName="h-11" id="new-zmw" label="Kwacha price, K" inputMode="decimal" value={zmw} onChange={(e) => setZmw(e.target.value)} error={errors.zmw_amount} hint={`From ${limits.ZMW.display}.`} />
        <Field inputClassName="h-11" id="new-usd" label="Dollar price, US$" inputMode="decimal" value={usd} onChange={(e) => setUsd(e.target.value)} error={errors.usd_amount} hint={`From ${limits.USD.display}.`} />
      </div>
      <label className="flex min-h-11 items-center gap-2 text-sm">
        <input type="checkbox" checked={onSale} onChange={(e) => setOnSale(e.target.checked)} className="size-4" />
        Put on sale when approved (otherwise it starts off sale)
      </label>
      <Reason id="new-note" value={note} onChange={setNote} error={errors.note} />
      {message && <FormMessage tone={message.tone}>{message.text}</FormMessage>}
      <Button type="submit" disabled={busy} className="min-h-11">
        {busy ? "Saving…" : "Send for approval"}
      </Button>
    </form>
  );
}
