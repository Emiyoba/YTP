"use client";

import { useState } from "react";

import { Field, FormMessage } from "@/components/forms/form-parts";
import { RecordActions, moved } from "@/components/talent/record-parts";
import { Button } from "@/components/ui/button";
import { ApiError, api, describeError } from "@/lib/api-client";
import type { RefereeRecord } from "@/lib/auth/types";

type Form = { full_name: string; job_title: string; organisation: string; relationship: string; phone: string; email: string; permission: boolean };

const blank: Form = { full_name: "", job_title: "", organisation: "", relationship: "", phone: "", email: "", permission: false };

const toForm = (r: RefereeRecord): Form => ({
  full_name: r.full_name,
  job_title: r.job_title ?? "",
  organisation: r.organisation ?? "",
  relationship: r.relationship ?? "",
  phone: r.phone ?? "",
  email: r.email ?? "",
  permission: false, // confirmed again on every save
});

/**
 * Referees (M2 Stage 7.6, D-096): optional, up to five. Each needs a phone number or an email address,
 * and the youth confirms the person agreed before every save. Referees appear only on CVs that include them.
 */
export function RefereesManager({ initial, limit }: { initial: RefereeRecord[]; limit: number }) {
  const [records, setRecords] = useState<RefereeRecord[]>(initial);
  const [editing, setEditing] = useState<RefereeRecord | "new" | null>(null);
  const [form, setForm] = useState<Form>(blank);
  const [errors, setErrors] = useState<Record<string, string | undefined>>({});
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState<{ tone: "error" | "success" | "info"; text: string } | null>(null);

  function open(target: RefereeRecord | "new") {
    setEditing(target);
    setForm(target === "new" ? blank : toForm(target));
    setErrors({});
    setMessage(null);
  }

  async function save() {
    setBusy(true);
    setErrors({});
    const body = {
      full_name: form.full_name,
      job_title: form.job_title || null,
      organisation: form.organisation || null,
      relationship: form.relationship || null,
      phone: form.phone || null,
      email: form.email || null,
      permission: form.permission,
    };
    try {
      if (editing === "new") {
        const res = await api.post<{ data: RefereeRecord }>("/me/talent/referees", body);
        setRecords((r) => [...r, res.data]);
      } else if (editing) {
        const res = await api.patch<{ data: RefereeRecord }>(`/me/talent/referees/${editing.id}`, body);
        setRecords((r) => r.map((x) => (x.id === res.data.id ? res.data : x)));
      }
      setEditing(null);
      setMessage({ tone: "success", text: "Referee saved." });
    } catch (e) {
      if (e instanceof ApiError && e.status === 422) {
        setErrors({
          full_name: e.field("full_name"),
          phone: e.field("phone"),
          email: e.field("email"),
          permission: e.field("permission"),
          limit: e.field("limit"),
        });
      } else {
        setMessage({ tone: "error", text: describeError(e) });
      }
    } finally {
      setBusy(false);
    }
  }

  async function move(index: number, direction: -1 | 1) {
    setBusy(true);
    try {
      const res = await api.put<{ data: RefereeRecord[] }>("/me/talent/referees/order", { ids: moved(records, index, direction) });
      setRecords(res.data);
    } catch (e) {
      setMessage({ tone: "error", text: describeError(e) });
    } finally {
      setBusy(false);
    }
  }

  async function remove(id: string) {
    setBusy(true);
    try {
      await api.delete(`/me/talent/referees/${id}`);
      setRecords((r) => r.filter((x) => x.id !== id));
      setMessage({ tone: "success", text: "Referee deleted." });
    } catch (e) {
      setMessage({ tone: "error", text: describeError(e) });
    } finally {
      setBusy(false);
    }
  }

  const set = (key: keyof Form) => (e: React.ChangeEvent<HTMLInputElement>) => setForm((f) => ({ ...f, [key]: key === "permission" ? e.target.checked : e.target.value }));

  return (
    <div className="space-y-4">
      <p className="text-sm text-muted-foreground">
        Referees are optional. Most employers ask for three. They appear only on CVs where you include them, and you can show
        &ldquo;References available on request&rdquo; instead.
      </p>
      {message && <FormMessage tone={message.tone}>{message.text}</FormMessage>}

      {editing ? (
        <form
          aria-label={editing === "new" ? "Add referee" : "Edit referee"}
          className="space-y-4 rounded-xl border bg-card p-5"
          noValidate
          onSubmit={(e) => {
            e.preventDefault();
            void save();
          }}
        >
          <h3 className="font-semibold text-brand-navy">{editing === "new" ? "Add referee" : "Edit referee"}</h3>
          <Field id="referee-name" label="Full name" value={form.full_name} maxLength={120} error={errors.full_name} onChange={set("full_name")} />
          <div className="grid gap-4 sm:grid-cols-2">
            <Field id="referee-title" label="Job title (optional)" value={form.job_title} maxLength={120} onChange={set("job_title")} />
            <Field id="referee-org" label="Organisation (optional)" value={form.organisation} maxLength={150} onChange={set("organisation")} />
          </div>
          <Field id="referee-relationship" label="How they know you (optional)" value={form.relationship} maxLength={80} hint="For example: internship supervisor, lecturer" onChange={set("relationship")} />
          <div className="grid gap-4 sm:grid-cols-2">
            <Field id="referee-phone" label="Phone number" value={form.phone} inputMode="tel" maxLength={20} error={errors.phone} onChange={set("phone")} />
            <Field id="referee-email" label="Email address" type="email" value={form.email} maxLength={254} error={errors.email} onChange={set("email")} />
          </div>
          <p className="text-xs text-muted-foreground">Add a phone number, an email address, or both.</p>
          <div className="space-y-1">
            <label className="flex items-start gap-2 text-sm">
              <input type="checkbox" className="mt-0.5 size-4" checked={form.permission} onChange={set("permission")} aria-invalid={errors.permission ? true : undefined} />
              <span>This person agreed to be my referee and to their details being shared on my CVs.</span>
            </label>
            {errors.permission && <p className="text-sm text-destructive">{errors.permission}</p>}
          </div>
          {errors.limit && <FormMessage tone="error">{errors.limit}</FormMessage>}
          <div className="flex gap-2">
            <Button type="submit" className="min-h-11" disabled={busy}>
              {busy ? "Saving…" : "Save referee"}
            </Button>
            <Button type="button" variant="outline" className="min-h-11" onClick={() => setEditing(null)}>
              Cancel
            </Button>
          </div>
        </form>
      ) : (
        <Button type="button" className="min-h-11" disabled={records.length >= limit} onClick={() => open("new")}>
          Add referee
        </Button>
      )}
      {records.length >= limit && !editing && <p className="text-sm">You have added the most referees you can keep ({limit}).</p>}

      {records.length === 0 ? (
        <div className="rounded-xl border border-dashed p-6 text-center">
          <p className="font-medium">No referees added</p>
          <p className="mt-1 text-sm text-muted-foreground">Add people who can speak about your work or studies, with their permission.</p>
        </div>
      ) : (
        <ol className="space-y-3" aria-label="Your referees">
          {records.map((r, index) => (
            <li key={r.id} className="rounded-xl border bg-card p-4">
              <h3 className="font-semibold break-words">{r.full_name}</h3>
              <p className="text-sm text-muted-foreground">{[r.job_title, r.organisation, r.relationship].filter(Boolean).join(" · ")}</p>
              <p className="text-sm break-words">{[r.phone, r.email].filter(Boolean).join(" · ")}</p>
              <div className="mt-3">
                <RecordActions label={r.full_name} index={index} count={records.length} busy={busy} onEdit={() => open(r)} onMove={(d) => move(index, d)} onDelete={() => remove(r.id)} />
              </div>
            </li>
          ))}
        </ol>
      )}
    </div>
  );
}
