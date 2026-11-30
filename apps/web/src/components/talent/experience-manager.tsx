"use client";

import { useRouter } from "next/navigation";
import { useState, type FormEvent } from "react";

import { Field, FormMessage } from "@/components/forms/form-parts";
import { RecordActions, VerificationBadge, formatMonth, moved, selfDeclaredText } from "@/components/talent/record-parts";
import { Button } from "@/components/ui/button";
import { Label } from "@/components/ui/label";
import { ApiError, api, describeError } from "@/lib/api-client";
import type { ExperienceRecord } from "@/lib/auth/types";

/** The nine experience types (D-084), including informal work. */
export const experienceTypes = [
  { value: "employment", label: "Employment" },
  { value: "internship", label: "Internship" },
  { value: "attachment", label: "Attachment" },
  { value: "volunteering", label: "Volunteering" },
  { value: "freelancing", label: "Freelancing" },
  { value: "entrepreneurship", label: "Own business" },
  { value: "leadership", label: "Leadership role" },
  { value: "community", label: "Community work" },
  { value: "informal", label: "Informal work" },
] as const;

export const DESCRIPTION_MAX = 1000;
const typeLabel = (value: string) => experienceTypes.find((t) => t.value === value)?.label ?? value;

/** Experience records: list, add, edit, reorder, delete (D-084). Owner-only. */
export function ExperienceManager({ initial, limit }: { initial: ExperienceRecord[]; limit: number }) {
  const router = useRouter();
  const [records, setRecords] = useState(initial);
  const [editing, setEditing] = useState<ExperienceRecord | "new" | null>(null);
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState<{ tone: "success" | "error"; text: string } | null>(null);

  async function reload(text: string) {
    const res = await api.get<{ data: ExperienceRecord[] }>("/me/talent/experiences");
    setRecords(res.data);
    setMessage({ tone: "success", text });
    router.refresh();
  }

  async function move(index: number, direction: -1 | 1) {
    setBusy(true);
    try {
      const res = await api.put<{ data: ExperienceRecord[] }>("/me/talent/experiences/order", { ids: moved(records, index, direction) });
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
      await api.delete(`/me/talent/experiences/${id}`);
      await reload("Experience deleted.");
    } catch (e) {
      setMessage({ tone: "error", text: describeError(e) });
    } finally {
      setBusy(false);
    }
  }

  return (
    <div className="space-y-6">
      <p className="text-sm text-muted-foreground">{selfDeclaredText.note}</p>
      {message && <FormMessage tone={message.tone}>{message.text}</FormMessage>}

      {editing ? (
        <ExperienceForm
          record={editing === "new" ? null : editing}
          onCancel={() => setEditing(null)}
          onSaved={async (text) => {
            setEditing(null);
            await reload(text);
          }}
        />
      ) : (
        <Button type="button" onClick={() => setEditing("new")} disabled={records.length >= limit}>
          Add experience
        </Button>
      )}
      {records.length >= limit && <p className="text-sm text-muted-foreground">You have reached the limit of {limit} experience records.</p>}

      {records.length === 0 ? (
        <div className="rounded-xl border border-dashed p-6 text-center">
          <p className="font-medium">No experience added yet</p>
          <p className="mt-1 text-sm text-muted-foreground">
            Add jobs, internships, attachments, volunteering, your own business or informal work. All of it counts.
          </p>
        </div>
      ) : (
        <ol className="space-y-3" aria-label="Your experience">
          {records.map((r, index) => {
            const name = `${r.title}, ${r.organisation}`;
            const dates = [formatMonth(r.start_date), r.is_current ? "present" : formatMonth(r.end_date)].join(" – ");
            return (
              <li key={r.id} className="rounded-xl border bg-card p-4">
                <div className="flex flex-wrap items-start justify-between gap-2">
                  <div>
                    <h3 className="font-semibold">{r.title}</h3>
                    <p className="text-sm">{r.organisation}</p>
                    <p className="text-sm text-muted-foreground">
                      {typeLabel(r.type)} · {dates}
                      {r.location && ` · ${r.location}`}
                    </p>
                    {r.description && <p className="mt-2 whitespace-pre-line text-sm">{r.description}</p>}
                  </div>
                  <VerificationBadge verification={r.verification} title={selfDeclaredText.badgeTitle} />
                </div>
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

function ExperienceForm({
  record,
  onCancel,
  onSaved,
}: {
  record: ExperienceRecord | null;
  onCancel: () => void;
  onSaved: (message: string) => Promise<void>;
}) {
  const [current, setCurrent] = useState(record?.is_current ?? false);
  const [descriptionLength, setDescriptionLength] = useState(record?.description?.length ?? 0);
  const [errors, setErrors] = useState<ApiError | null>(null);
  const [message, setMessage] = useState<string | null>(null);
  const [pending, setPending] = useState(false);
  const err = (f: string) => errors?.field(f);

  async function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    const body = {
      type: form.get("type") || null,
      title: form.get("title"),
      organisation: form.get("organisation"),
      location: form.get("location") || null,
      start_date: form.get("start_date") || null,
      end_date: form.get("end_date") || null,
      is_current: current,
      description: form.get("description") || null,
    };
    setPending(true);
    setErrors(null);
    setMessage(null);
    try {
      if (record) await api.patch(`/me/talent/experiences/${record.id}`, body);
      else await api.post("/me/talent/experiences", body);
      await onSaved(record ? "Experience updated." : "Experience added.");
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
    <form aria-label={record ? "Edit experience" : "Add experience"} onSubmit={onSubmit} className="space-y-4 rounded-xl border bg-card p-5" noValidate>
      <h3 className="font-semibold text-brand-navy">{record ? "Edit experience" : "Add experience"}</h3>
      {message && <FormMessage tone="error">{message}</FormMessage>}

      <div className="space-y-1.5">
        <Label htmlFor="type">Type of experience</Label>
        <select id="type" name="type" defaultValue={record?.type ?? ""} aria-invalid={err("type") ? true : undefined} className="h-10 w-full rounded-md border bg-background px-2 text-sm">
          <option value="" disabled>
            Choose a type
          </option>
          {experienceTypes.map((t) => (
            <option key={t.value} value={t.value}>
              {t.label}
            </option>
          ))}
        </select>
        {err("type") && <p className="text-sm text-destructive">{err("type")}</p>}
      </div>
      <Field id="title" label="Role or activity" maxLength={150} defaultValue={record?.title ?? ""} hint="For example: Sales assistant, Tailor, Youth group treasurer" error={err("title")} />
      <Field
        id="organisation"
        label="Organisation or business"
        maxLength={150}
        defaultValue={record?.organisation ?? ""}
        hint={'For work on your own, write "Self-employed".'}
        error={err("organisation")}
      />
      <Field id="location" label="Town or city (optional)" maxLength={100} defaultValue={record?.location ?? ""} error={err("location")} />

      <label className="flex items-center gap-2 text-sm">
        <input type="checkbox" name="is_current" checked={current} onChange={(e) => setCurrent(e.target.checked)} className="size-4 accent-primary" />
        I currently do this
      </label>
      {err("is_current") && <p className="text-sm text-destructive">{err("is_current")}</p>}

      <div className="grid gap-4 sm:grid-cols-2">
        <Field id="start_date" label="Start month" type="month" min="1950-01" defaultValue={record?.start_date ?? ""} error={err("start_date")} />
        <Field
          id="end_date"
          label={current ? "Expected end (optional)" : "End month"}
          type="month"
          min="1950-01"
          defaultValue={record?.end_date ?? ""}
          hint={current ? "Leave empty if there is no planned end." : undefined}
          error={err("end_date")}
        />
      </div>

      <div className="space-y-1.5">
        <Label htmlFor="description">What you did (optional)</Label>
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

      <div className="flex gap-2">
        <Button type="submit" disabled={pending}>
          {pending ? "Saving…" : record ? "Save changes" : "Save experience"}
        </Button>
        <Button type="button" variant="outline" onClick={onCancel}>
          Cancel
        </Button>
      </div>
    </form>
  );
}
