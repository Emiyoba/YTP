"use client";

import { useRouter } from "next/navigation";
import { useState, type FormEvent } from "react";

import { Field, FormMessage } from "@/components/forms/form-parts";
import { RecordActions, VerificationBadge, formatMonth, moved, selfDeclaredNote } from "@/components/talent/record-parts";
import { SupportingDocuments } from "@/components/talent/supporting-documents";
import { Button } from "@/components/ui/button";
import { Label } from "@/components/ui/label";
import { ApiError, api, describeError } from "@/lib/api-client";
import type { CountryOption, EducationRecord } from "@/lib/auth/types";

export const levels = [
  { value: "secondary", label: "Secondary school" },
  { value: "certificate", label: "Certificate" },
  { value: "diploma", label: "Diploma" },
  { value: "advanced_diploma", label: "Advanced diploma" },
  { value: "bachelors", label: "Bachelor's degree" },
  { value: "honours", label: "Honours degree" },
  { value: "postgraduate_diploma", label: "Postgraduate diploma" },
  { value: "masters", label: "Master's degree" },
  { value: "doctorate", label: "Doctorate" },
  { value: "other", label: "Other" },
] as const;

export const statuses = [
  { value: "in_progress", label: "Currently studying" },
  { value: "completed", label: "Completed" },
  { value: "awaiting_results", label: "Awaiting results" },
  { value: "discontinued", label: "Discontinued" },
] as const;

const DESCRIPTION_MAX = 1000;
const label = (list: readonly { value: string; label: string }[], value: string) => list.find((i) => i.value === value)?.label ?? value;

/** Education records: list, add, edit, reorder, delete (D-048). */
export function EducationManager({
  initial,
  countries,
  limit,
}: {
  initial: EducationRecord[];
  countries: CountryOption[];
  limit: number;
}) {
  const router = useRouter();
  const [records, setRecords] = useState(initial);
  const [editing, setEditing] = useState<EducationRecord | "new" | null>(null);
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState<{ tone: "success" | "error"; text: string } | null>(null);

  async function reload(text: string) {
    const res = await api.get<{ data: EducationRecord[] }>("/me/talent/education");
    setRecords(res.data);
    setMessage({ tone: "success", text });
    router.refresh();
  }

  async function move(index: number, direction: -1 | 1) {
    setBusy(true);
    try {
      const res = await api.put<{ data: EducationRecord[] }>("/me/talent/education/order", { ids: moved(records, index, direction) });
      setRecords(res.data);
      setMessage({ tone: "success", text: "Order saved." });
    } catch (e) {
      setMessage({ tone: "error", text: describeError(e) });
    } finally {
      setBusy(false);
    }
  }

  async function remove(id: string) {
    setBusy(true);
    try {
      await api.delete(`/me/talent/education/${id}`);
      await reload("Record deleted.");
    } catch (e) {
      setMessage({ tone: "error", text: describeError(e) });
    } finally {
      setBusy(false);
    }
  }

  return (
    <div className="space-y-6">
      <p className="text-sm text-muted-foreground">{selfDeclaredNote}</p>
      {message && <FormMessage tone={message.tone}>{message.text}</FormMessage>}

      {editing ? (
        <EducationForm
          record={editing === "new" ? null : editing}
          countries={countries}
          onCancel={() => setEditing(null)}
          onSaved={async (text) => {
            setEditing(null);
            await reload(text);
          }}
        />
      ) : (
        <Button type="button" onClick={() => setEditing("new")} disabled={records.length >= limit}>
          Add education
        </Button>
      )}
      {records.length >= limit && <p className="text-sm text-muted-foreground">You have reached the limit of {limit} education records.</p>}

      {records.length === 0 ? (
        <div className="rounded-xl border border-dashed p-6 text-center">
          <p className="font-medium">No education added yet</p>
          <p className="mt-1 text-sm text-muted-foreground">Add your school, college or university studies, including studies you are doing now.</p>
        </div>
      ) : (
        <ol className="space-y-3" aria-label="Your education">
          {records.map((r, index) => {
            const name = `${r.qualification}, ${r.institution_name}`;
            const dates = [formatMonth(r.start_date), r.end_date ? formatMonth(r.end_date) : "present"].join(" – ");
            return (
              <li key={r.id} className="rounded-xl border bg-card p-4">
                <div className="flex flex-wrap items-start justify-between gap-2">
                  <div>
                    <h3 className="font-semibold">{r.qualification}</h3>
                    <p className="text-sm">{r.institution_name}</p>
                    <p className="text-sm text-muted-foreground">
                      {label(levels, r.level)} · {label(statuses, r.status)} · {dates}
                      {r.status === "in_progress" && r.end_date ? " (expected)" : ""}
                      {[r.location, r.country?.name].filter(Boolean).length > 0 && ` · ${[r.location, r.country?.name].filter(Boolean).join(", ")}`}
                    </p>
                  </div>
                  <VerificationBadge verification={r.verification} />
                </div>
                <SupportingDocuments collection="education" recordId={r.id} recordLabel={name} initial={r.evidence} />
                <div className="mt-3">
                  <RecordActions
                    label={name}
                    index={index}
                    count={records.length}
                    busy={busy}
                    onEdit={() => setEditing(r)}
                    onMove={(d) => move(index, d)}
                    onDelete={() => remove(r.id)}
                  />
                </div>
              </li>
            );
          })}
        </ol>
      )}
    </div>
  );
}

function EducationForm({
  record,
  countries,
  onCancel,
  onSaved,
}: {
  record: EducationRecord | null;
  countries: CountryOption[];
  onCancel: () => void;
  onSaved: (message: string) => Promise<void>;
}) {
  const [status, setStatus] = useState<string>(record?.status ?? "completed");
  const [descriptionLength, setDescriptionLength] = useState(record?.description?.length ?? 0);
  const [errors, setErrors] = useState<ApiError | null>(null);
  const [message, setMessage] = useState<string | null>(null);
  const [pending, setPending] = useState(false);
  const zambia = countries.find((c) => c.iso_alpha2 === "ZM")?.id ?? "";
  const countryOptions =
    record?.country && !countries.some((c) => c.id === record.country!.id)
      ? [...countries, { id: record.country.id, slug: "", iso_alpha2: record.country.iso_alpha2, name: `${record.country.name} (no longer listed)` }]
      : countries;
  const err = (f: string) => errors?.field(f);
  const studying = status === "in_progress";

  async function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    const body = {
      level: form.get("level"),
      institution_name: form.get("institution_name"),
      qualification: form.get("qualification"),
      field_of_study: form.get("field_of_study"),
      country_id: form.get("country_id") || null,
      location: form.get("location"),
      start_date: form.get("start_date") || null,
      end_date: form.get("end_date") || null,
      status: form.get("status"),
      grade: form.get("grade"),
      description: form.get("description"),
    };
    setPending(true);
    setErrors(null);
    setMessage(null);
    try {
      if (record) await api.patch(`/me/talent/education/${record.id}`, body);
      else await api.post("/me/talent/education", body);
      await onSaved(record ? "Education updated." : "Education added.");
    } catch (e) {
      if (e instanceof ApiError && e.status === 422) {
        setErrors(e);
        setMessage(e.field("limit") ?? "Please correct the highlighted fields.");
      } else {
        setMessage(describeError(e));
      }
      setPending(false);
    }
  }

  return (
    <form aria-label={record ? "Edit education" : "Add education"} onSubmit={onSubmit} className="space-y-4 rounded-xl border bg-card p-5" noValidate>
      <h3 className="font-semibold text-brand-navy">{record ? "Edit education" : "Add education"}</h3>
      {message && <FormMessage tone="error">{message}</FormMessage>}

      <div className="grid gap-4 sm:grid-cols-2">
        <div className="space-y-1.5">
          <Label htmlFor="level">Level</Label>
          <select id="level" name="level" defaultValue={record?.level ?? ""} aria-invalid={err("level") ? true : undefined} className="h-10 w-full rounded-md border bg-background px-2 text-sm">
            <option value="" disabled>Choose a level</option>
            {levels.map((l) => (
              <option key={l.value} value={l.value}>{l.label}</option>
            ))}
          </select>
          {err("level") && <p className="text-sm text-destructive">{err("level")}</p>}
        </div>
        <Field id="field_of_study" label="Field of study (optional)" maxLength={120} defaultValue={record?.field_of_study ?? ""} error={err("field_of_study")} />
      </div>
      <Field id="qualification" label="Qualification or award" maxLength={150} defaultValue={record?.qualification ?? ""} hint="For example: Bachelor of Science in Statistics" error={err("qualification")} />
      <Field id="institution_name" label="Institution" maxLength={150} defaultValue={record?.institution_name ?? ""} error={err("institution_name")} />

      <div className="grid gap-4 sm:grid-cols-2">
        <div className="space-y-1.5">
          <Label htmlFor="country_id">Country (optional)</Label>
          <select id="country_id" name="country_id" defaultValue={record ? (record.country?.id ?? "") : zambia} className="h-10 w-full rounded-md border bg-background px-2 text-sm" aria-invalid={err("country_id") ? true : undefined}>
            <option value="">Not specified</option>
            {countryOptions.map((c) => (
              <option key={c.id} value={c.id}>{c.name}</option>
            ))}
          </select>
          {err("country_id") && <p className="text-sm text-destructive">{err("country_id")}</p>}
        </div>
        <Field id="location" label="Town or city (optional)" maxLength={100} defaultValue={record?.location ?? ""} error={err("location")} />
      </div>

      <fieldset className="space-y-2">
        <legend className="text-sm font-medium">Status</legend>
        <div className="grid gap-2 sm:grid-cols-4">
          {statuses.map((s) => (
            <label key={s.value} className="flex items-center gap-2 rounded-lg border p-2 text-sm has-checked:border-primary">
              <input type="radio" name="status" value={s.value} checked={status === s.value} onChange={() => setStatus(s.value)} className="size-4 accent-primary" />
              {s.label}
            </label>
          ))}
        </div>
        {err("status") && <p className="text-sm text-destructive">{err("status")}</p>}
      </fieldset>

      <div className="grid gap-4 sm:grid-cols-2">
        <Field id="start_date" label="Start month" type="month" min="1950-01" defaultValue={record?.start_date ?? ""} error={err("start_date")} />
        <Field
          id="end_date"
          label={studying ? "Expected completion (optional)" : "End month"}
          type="month"
          min="1950-01"
          defaultValue={record?.end_date ?? ""}
          hint={studying ? "Leave empty if you do not know yet." : undefined}
          error={err("end_date")}
        />
      </div>

      <Field id="grade" label="Grade or classification (optional)" maxLength={50} defaultValue={record?.grade ?? ""} error={err("grade")} />
      <div className="space-y-1.5">
        <Label htmlFor="description">Details (optional)</Label>
        <textarea
          id="description"
          name="description"
          rows={4}
          maxLength={DESCRIPTION_MAX}
          defaultValue={record?.description ?? ""}
          onChange={(e) => setDescriptionLength(e.target.value.length)}
          aria-describedby="description-count"
          className="w-full rounded-md border bg-background p-2 text-sm"
        />
        <p id="description-count" className="text-xs text-muted-foreground">
          {descriptionLength} of {DESCRIPTION_MAX} characters
        </p>
        {err("description") && <p className="text-sm text-destructive">{err("description")}</p>}
      </div>
      <p className="text-xs text-muted-foreground">Supporting documents can be added in a later update.</p>

      <div className="flex gap-2">
        <Button type="submit" disabled={pending}>{pending ? "Saving…" : record ? "Save changes" : "Save education"}</Button>
        <Button type="button" variant="outline" onClick={onCancel}>Cancel</Button>
      </div>
    </form>
  );
}
