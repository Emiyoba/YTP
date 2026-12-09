"use client";

import { useRouter } from "next/navigation";
import { useId, useState } from "react";

import { Field, FormMessage } from "@/components/forms/form-parts";
import { Button } from "@/components/ui/button";
import { Label } from "@/components/ui/label";
import { ApiError, api, describeError } from "@/lib/api-client";
import { publicApiBaseUrl } from "@/lib/api";
import { lusakaDay, type CatalogueEntry, type OrganisationChoice } from "@/lib/entitlements";

type Errors = Record<string, string | undefined>;
type Message = { tone: "error" | "success"; text: string } | null;

function firstErrors(e: unknown, keys: string[]): Errors | null {
  if (!(e instanceof ApiError) || Object.keys(e.errors).length === 0) return null;
  return Object.fromEntries(keys.map((k) => [k, e.field(k)]));
}

function TextArea({ id, label, value, onChange, error, hint, max = 500 }: { id: string; label: string; value: string; onChange: (v: string) => void; error?: string; hint: string; max?: number }) {
  return (
    <div className="space-y-1.5">
      <Label htmlFor={id}>{label}</Label>
      <textarea
        id={id}
        value={value}
        onChange={(e) => onChange(e.target.value)}
        maxLength={max}
        rows={3}
        aria-invalid={error ? true : undefined}
        aria-describedby={`${id}-hint${error ? ` ${id}-error` : ""}`}
        className="w-full rounded-md border bg-background px-3 py-2 text-sm"
      />
      <p id={`${id}-hint`} className="text-xs text-muted-foreground">
        {hint}
      </p>
      {error && (
        <p id={`${id}-error`} className="text-sm text-destructive">
          {error}
        </p>
      )}
    </div>
  );
}

/** Finds organisations by name and lets staff pick one or several (M5a §1.4). */
export function OrganisationPicker({ multiple, picked, onChange }: { multiple: boolean; picked: OrganisationChoice[]; onChange: (p: OrganisationChoice[]) => void }) {
  const id = useId();
  const [q, setQ] = useState("");
  const [found, setFound] = useState<OrganisationChoice[] | null>(null);
  const [error, setError] = useState<string | null>(null);

  async function search() {
    setError(null);
    if (q.trim().length < 2) return setError("Type at least 2 letters of the name.");
    try {
      const res = await api.get<{ data: OrganisationChoice[] }>(`/admin/entitlements/organisations?q=${encodeURIComponent(q.trim())}`);
      setFound(res.data);
    } catch (e) {
      setError(describeError(e));
    }
  }

  const toggle = (o: OrganisationChoice) => {
    const has = picked.some((p) => p.id === o.id);
    onChange(has ? picked.filter((p) => p.id !== o.id) : multiple ? [...picked, o] : [o]);
  };

  return (
    <fieldset className="space-y-2">
      <legend className="text-sm font-medium">{multiple ? "Organisations" : "Organisation"}</legend>
      <div className="flex flex-wrap items-end gap-2">
        <Field
          id={`${id}-q`}
          label="Search by name"
          className="min-w-56 flex-1"
          inputClassName="h-11"
          value={q}
          onChange={(e) => setQ(e.target.value)}
          onKeyDown={(e) => {
            if (e.key === "Enter") {
              e.preventDefault();
              void search();
            }
          }}
        />
        <Button type="button" variant="outline" className="min-h-11" onClick={search}>
          Search
        </Button>
      </div>
      {error && <FormMessage tone="error">{error}</FormMessage>}
      {found && found.length === 0 && <p className="text-sm text-muted-foreground">No organisation found.</p>}
      {found && found.length > 0 && (
        <ul className="divide-y rounded-lg border text-sm">
          {found.map((o) => (
            <li key={o.id}>
              <label className="flex min-h-11 items-center gap-3 px-3 py-2">
                <input type={multiple ? "checkbox" : "radio"} name={`${id}-pick`} checked={picked.some((p) => p.id === o.id)} onChange={() => toggle(o)} className="size-4" />
                <span>
                  {o.name}
                  <span className="block text-xs text-muted-foreground">
                    {o.suspended ? "Suspended · " : ""}
                    {o.verification_status} · invitations now: {o.invitations}
                  </span>
                </span>
              </label>
            </li>
          ))}
        </ul>
      )}
      {picked.length > 0 && <p className="text-sm">Chosen: {picked.map((p) => p.name).join(", ")}</p>}
    </fieldset>
  );
}

/**
 * Requesting an individual grant (complimentary or a staff correction) for an organisation, at most
 * 12 months; another finance staff member approves it. Optionally answering an organisation's request.
 */
export function GrantRequestForm({
  catalogue,
  answering,
}: {
  catalogue: CatalogueEntry[];
  answering?: { requestId: string; organisation: OrganisationChoice; feature: string; value: number | null };
}) {
  const router = useRouter();
  const id = useId();
  const features = catalogue.filter((c) => c.subject === "organisation");
  const [picked, setPicked] = useState<OrganisationChoice[]>(answering ? [answering.organisation] : []);
  const [feature, setFeature] = useState(answering?.feature ?? features[0]?.code ?? "");
  const [source, setSource] = useState("complimentary");
  const [value, setValue] = useState(answering?.value ? String(answering.value) : "");
  const [starts, setStarts] = useState(lusakaDay(0));
  const [ends, setEnds] = useState(lusakaDay(90));
  const [reason, setReason] = useState("");
  const [errors, setErrors] = useState<Errors>({});
  const [message, setMessage] = useState<Message>(null);
  const [busy, setBusy] = useState(false);
  const def = features.find((f) => f.code === feature);

  async function submit(event: React.FormEvent) {
    event.preventDefault();
    setMessage(null);
    const found: Errors = {};
    if (picked.length !== 1) found.organisation = "Choose the organisation.";
    const n = Number(value);
    if (!Number.isInteger(n) || (def && (n <= def.free_value || n > def.max_value))) found.value = def ? `Enter a whole number above ${def.free_value} and at most ${def.max_value}.` : "Enter a whole number.";
    if (reason.trim().length < 10) found.reason = "Write a reason of at least 10 characters.";
    setErrors(found);
    if (Object.values(found).some(Boolean)) return;
    setBusy(true);
    try {
      await api.post("/admin/entitlements/grants", {
        holder: "organisation",
        organisation_id: picked[0].id,
        feature,
        source,
        value: n,
        starts_on: starts,
        ends_on: ends,
        reason: reason.trim(),
        request_id: answering?.requestId ?? null,
      });
      setMessage({ tone: "success", text: "Grant requested. Another finance staff member must approve it before it applies." });
      setReason("");
      router.refresh();
    } catch (e) {
      const fe = firstErrors(e, ["value", "starts_on", "ends_on", "reason"]);
      if (fe) setErrors(fe);
      else setMessage({ tone: "error", text: describeError(e) });
    } finally {
      setBusy(false);
    }
  }

  return (
    <form onSubmit={submit} aria-label={answering ? `Grant the request from ${answering.organisation.name}` : "Request a grant"} className="space-y-3 rounded-xl border bg-card p-4" noValidate>
      <h3 className="font-medium">{answering ? "Grant this request" : "Request a grant"}</h3>
      {answering ? (
        <p className="text-sm">For {answering.organisation.name}.</p>
      ) : (
        <>
          <OrganisationPicker multiple={false} picked={picked} onChange={setPicked} />
          {errors.organisation && <p className="text-sm text-destructive">{errors.organisation}</p>}
        </>
      )}
      <div className="grid gap-3 sm:grid-cols-2">
        <div className="space-y-1.5">
          <Label htmlFor={`${id}-feature`}>Feature</Label>
          <select id={`${id}-feature`} value={feature} onChange={(e) => setFeature(e.target.value)} disabled={Boolean(answering)} className="h-11 w-full rounded-md border bg-background px-2 text-sm">
            {features.map((f) => (
              <option key={f.code} value={f.code}>
                {f.name} (free: {f.free_value})
              </option>
            ))}
          </select>
        </div>
        <div className="space-y-1.5">
          <Label htmlFor={`${id}-source`}>Kind of grant</Label>
          <select id={`${id}-source`} value={source} onChange={(e) => setSource(e.target.value)} className="h-11 w-full rounded-md border bg-background px-2 text-sm">
            <option value="complimentary">Complimentary</option>
            <option value="staff_correction">Staff correction</option>
          </select>
        </div>
        <Field id={`${id}-value`} label={`New limit${def?.unit ? ` (${def.unit})` : ""}`} inputMode="numeric" inputClassName="h-11" value={value} onChange={(e) => setValue(e.target.value)} error={errors.value} />
        <span />
        <Field id={`${id}-starts`} label="First day" type="date" inputClassName="h-11" value={starts} onChange={(e) => setStarts(e.target.value)} error={errors.starts_on} />
        <Field id={`${id}-ends`} label="Last day" type="date" inputClassName="h-11" value={ends} onChange={(e) => setEnds(e.target.value)} error={errors.ends_on} hint="At most 12 months after the first day." />
      </div>
      <TextArea id={`${id}-reason`} label="Reason" value={reason} onChange={setReason} error={errors.reason} hint="At least 10 characters. Recorded with your name in the audit log." />
      <div role="status" aria-live="polite">
        {message && <FormMessage tone={message.tone}>{message.text}</FormMessage>}
      </div>
      <Button type="submit" className="min-h-11" disabled={busy}>
        {busy ? "Saving…" : "Request the grant"}
      </Button>
    </form>
  );
}

/** Requesting a partner agreement: its dates, terms and the most organisations it may cover (M5a §1.2). */
export function AgreementForm({ catalogue }: { catalogue: CatalogueEntry[] }) {
  const router = useRouter();
  const id = useId();
  const features = catalogue.filter((c) => c.subject === "organisation");
  const [f, setF] = useState({ reference: "", partner: "", starts: lusakaDay(0), ends: lusakaDay(365), max: "10", contact: "", email: "", notes: "" });
  const [terms, setTerms] = useState<Record<string, string>>({});
  const [errors, setErrors] = useState<Errors>({});
  const [message, setMessage] = useState<Message>(null);
  const [busy, setBusy] = useState(false);
  const set = (k: keyof typeof f) => (e: React.ChangeEvent<HTMLInputElement>) => setF({ ...f, [k]: e.target.value });

  async function submit(event: React.FormEvent) {
    event.preventDefault();
    setMessage(null);
    const found: Errors = {};
    if (f.reference.trim().length < 2) found.reference = "Enter the agreement's reference.";
    if (f.partner.trim().length < 2) found.partner_name = "Enter the partner's name.";
    if (f.notes.trim().length < 10) found.notes = "Describe what was agreed in at least 10 characters.";
    const chosen = features.filter((x) => (terms[x.code] ?? "").trim() !== "").map((x) => ({ feature: x.code, value: Number(terms[x.code]) }));
    if (chosen.length === 0) found.terms = "Give a value for at least one feature.";
    for (const t of chosen) {
      const def = features.find((x) => x.code === t.feature);
      if (!Number.isInteger(t.value) || (def && (t.value <= def.free_value || t.value > def.max_value))) found.terms = `${def?.name}: enter a whole number above ${def?.free_value} and at most ${def?.max_value}.`;
    }
    setErrors(found);
    if (Object.values(found).some(Boolean)) return;
    setBusy(true);
    try {
      await api.post("/admin/entitlements/agreements", {
        reference: f.reference.trim(),
        partner_name: f.partner.trim(),
        starts_on: f.starts,
        ends_on: f.ends,
        max_organisations: Number(f.max),
        contact_name: f.contact.trim() || null,
        contact_email: f.email.trim() || null,
        notes: f.notes.trim(),
        terms: chosen,
      });
      setMessage({ tone: "success", text: "Agreement requested. Another finance staff member must approve it before organisations can be added." });
      router.refresh();
    } catch (e) {
      const fe = firstErrors(e, ["reference", "partner_name", "starts_on", "ends_on", "max_organisations", "contact_email", "notes", "terms"]);
      if (fe) setErrors(fe);
      else setMessage({ tone: "error", text: describeError(e) });
    } finally {
      setBusy(false);
    }
  }

  return (
    <form onSubmit={submit} aria-label="Request a partner agreement" className="space-y-3 rounded-xl border bg-card p-4" noValidate>
      <h3 className="font-medium">Record a new agreement</h3>
      <div className="grid gap-3 sm:grid-cols-2">
        <Field id={`${id}-ref`} label="Reference" inputClassName="h-11" maxLength={60} value={f.reference} onChange={set("reference")} error={errors.reference} />
        <Field id={`${id}-partner`} label="Partner" inputClassName="h-11" maxLength={120} value={f.partner} onChange={set("partner")} error={errors.partner_name} />
        <Field id={`${id}-starts`} label="First day" type="date" inputClassName="h-11" value={f.starts} onChange={set("starts")} error={errors.starts_on} />
        <Field id={`${id}-ends`} label="Last day" type="date" inputClassName="h-11" value={f.ends} onChange={set("ends")} error={errors.ends_on} hint="Grants under it last at most 12 months each." />
        <Field id={`${id}-max`} label="Most organisations covered" inputMode="numeric" inputClassName="h-11" value={f.max} onChange={set("max")} error={errors.max_organisations} />
        <span />
        <Field id={`${id}-contact`} label="Partner contact (optional, staff only)" inputClassName="h-11" maxLength={120} value={f.contact} onChange={set("contact")} />
        <Field id={`${id}-email`} label="Contact email (optional, staff only)" type="email" inputClassName="h-11" maxLength={190} value={f.email} onChange={set("email")} error={errors.contact_email} />
      </div>
      <fieldset className="space-y-2">
        <legend className="text-sm font-medium">What each organisation gets</legend>
        {features.map((x) => (
          <Field
            key={x.code}
            id={`${id}-term-${x.code}`}
            label={`${x.name} (free: ${x.free_value}; leave empty if not covered)`}
            inputMode="numeric"
            inputClassName="h-11 max-w-40"
            value={terms[x.code] ?? ""}
            onChange={(e) => setTerms({ ...terms, [x.code]: e.target.value })}
          />
        ))}
        {errors.terms && <p className="text-sm text-destructive">{errors.terms}</p>}
      </fieldset>
      <TextArea id={`${id}-notes`} label="What was agreed" value={f.notes} onChange={(v) => setF({ ...f, notes: v })} error={errors.notes} max={1000} hint="At least 10 characters, for example the programme and who signed." />
      <div role="status" aria-live="polite">
        {message && <FormMessage tone={message.tone}>{message.text}</FormMessage>}
      </div>
      <Button type="submit" className="min-h-11" disabled={busy}>
        {busy ? "Saving…" : "Request approval"}
      </Button>
    </form>
  );
}

/** Adding organisations to an approved agreement (one finance officer, within its limits, E8). */
export function AddOrganisationsForm({ agreementId, answering }: { agreementId: string; answering?: { requestId: string; organisation: OrganisationChoice } }) {
  const router = useRouter();
  const id = useId();
  const [picked, setPicked] = useState<OrganisationChoice[]>(answering ? [answering.organisation] : []);
  const [reason, setReason] = useState("");
  const [errors, setErrors] = useState<Errors>({});
  const [message, setMessage] = useState<Message>(null);
  const [busy, setBusy] = useState(false);

  async function submit(event: React.FormEvent) {
    event.preventDefault();
    setMessage(null);
    const found: Errors = {};
    if (picked.length === 0) found.organisations = "Choose at least one organisation.";
    if (reason.trim().length < 10) found.reason = "Write a reason of at least 10 characters.";
    setErrors(found);
    if (Object.values(found).some(Boolean)) return;
    setBusy(true);
    try {
      const res = await api.post<{ data: { added: number } }>(`/admin/entitlements/agreements/${agreementId}/organisations`, {
        organisation_ids: picked.map((p) => p.id),
        reason: reason.trim(),
        request_id: answering?.requestId ?? null,
      });
      setMessage({ tone: "success", text: `Added. ${res.data.added} grant${res.data.added === 1 ? "" : "s"} made; each organisation's owners are told.` });
      setPicked([]);
      setReason("");
      router.refresh();
    } catch (e) {
      const fe = firstErrors(e, ["reason"]);
      if (fe) setErrors(fe);
      else setMessage({ tone: "error", text: describeError(e) });
    } finally {
      setBusy(false);
    }
  }

  return (
    <form onSubmit={submit} aria-label="Add organisations to this agreement" className="space-y-3 rounded-xl border bg-card p-4" noValidate>
      <h3 className="font-medium">{answering ? `Add ${answering.organisation.name}, answering its request` : "Add organisations"}</h3>
      {!answering && <OrganisationPicker multiple picked={picked} onChange={setPicked} />}
      {errors.organisations && <p className="text-sm text-destructive">{errors.organisations}</p>}
      <TextArea id={`${id}-reason`} label="Reason" value={reason} onChange={setReason} error={errors.reason} hint="For example their place in the programme. Recorded in the audit log." />
      <div role="status" aria-live="polite">
        {message && <FormMessage tone={message.tone}>{message.text}</FormMessage>}
      </div>
      <Button type="submit" className="min-h-11" disabled={busy}>
        {busy ? "Adding…" : "Add"}
      </Button>
    </form>
  );
}

/** An action with no text to give (withdraw, cancel a request, confirm or turn down a cancellation). */
export function PostButton({ path, label, done, variant = "outline" }: { path: string; label: string; done: string; variant?: "default" | "outline" | "destructive" }) {
  const router = useRouter();
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState<Message>(null);

  async function run() {
    setBusy(true);
    setMessage(null);
    try {
      await api.post(path);
      setMessage({ tone: "success", text: done });
      router.refresh();
    } catch (e) {
      setMessage({ tone: "error", text: describeError(e) });
    } finally {
      setBusy(false);
    }
  }

  return (
    <div className="space-y-2">
      <Button type="button" variant={variant} className={variant === "destructive" ? "min-h-11 text-red-800" : "min-h-11"} disabled={busy} onClick={run}>
        {busy ? "Saving…" : label}
      </Button>
      <div role="status" aria-live="polite">
        {message && <FormMessage tone={message.tone}>{message.text}</FormMessage>}
      </div>
    </div>
  );
}

/** Downloads the usage report as CSV for the chosen period (organisations and counts only). */
export function ReportDownload({ from, to }: { from?: string; to?: string }) {
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  async function download() {
    setBusy(true);
    setError(null);
    try {
      const params = new URLSearchParams({ format: "csv", ...(from ? { from } : {}), ...(to ? { to } : {}) });
      const res = await fetch(`${publicApiBaseUrl()}/admin/entitlements/report?${params}`, { credentials: "include", headers: { Accept: "text/csv" } });
      if (!res.ok) throw new Error("The report could not be downloaded.");
      const url = URL.createObjectURL(await res.blob());
      const a = document.createElement("a");
      a.href = url;
      a.download = `ytp-allowances-${from ?? lusakaDay(-30)}.csv`;
      a.click();
      URL.revokeObjectURL(url);
    } catch (e) {
      setError(describeError(e));
    } finally {
      setBusy(false);
    }
  }

  return (
    <div className="space-y-2">
      <Button type="button" variant="outline" className="min-h-11" disabled={busy} onClick={download}>
        {busy ? "Preparing…" : "Download as CSV"}
      </Button>
      {error && <FormMessage tone="error">{error}</FormMessage>}
    </div>
  );
}
