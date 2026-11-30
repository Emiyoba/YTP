"use client";

import { useRouter } from "next/navigation";
import { useState, type FormEvent } from "react";

import { Field, FormMessage } from "@/components/forms/form-parts";
import { ExternalLink, RecordActions, displayHost, formatMonth, moved } from "@/components/talent/record-parts";
import { Button } from "@/components/ui/button";
import { Label } from "@/components/ui/label";
import { ApiError, api, describeError } from "@/lib/api-client";
import type { ProjectRecord } from "@/lib/auth/types";

/** The five project types (D-084). */
export const projectTypes = [
  { value: "academic", label: "Academic project" },
  { value: "practical", label: "Practical project" },
  { value: "research", label: "Research" },
  { value: "achievement", label: "Achievement or award" },
  { value: "other", label: "Other" },
] as const;

const DESCRIPTION_MAX = 1000;
const typeLabel = (value: string) => projectTypes.find((t) => t.value === value)?.label ?? value;

/** Projects, portfolio items and achievements: list, add, edit, reorder, delete (D-084). Owner-only. */
export function ProjectsManager({ initial, limit }: { initial: ProjectRecord[]; limit: number }) {
  const router = useRouter();
  const [records, setRecords] = useState(initial);
  const [editing, setEditing] = useState<ProjectRecord | "new" | null>(null);
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState<{ tone: "success" | "error"; text: string } | null>(null);

  async function reload(text: string) {
    const res = await api.get<{ data: ProjectRecord[] }>("/me/talent/projects");
    setRecords(res.data);
    setMessage({ tone: "success", text });
    router.refresh();
  }

  async function move(index: number, direction: -1 | 1) {
    setBusy(true);
    try {
      const res = await api.put<{ data: ProjectRecord[] }>("/me/talent/projects/order", { ids: moved(records, index, direction) });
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
      await api.delete(`/me/talent/projects/${id}`);
      await reload("Project deleted.");
    } catch (e) {
      setMessage({ tone: "error", text: describeError(e) });
    } finally {
      setBusy(false);
    }
  }

  return (
    <div className="space-y-6">
      {message && <FormMessage tone={message.tone}>{message.text}</FormMessage>}

      {editing ? (
        <ProjectForm
          record={editing === "new" ? null : editing}
          onCancel={() => setEditing(null)}
          onSaved={async (text) => {
            setEditing(null);
            await reload(text);
          }}
        />
      ) : (
        <Button type="button" onClick={() => setEditing("new")} disabled={records.length >= limit}>
          Add project
        </Button>
      )}
      {records.length >= limit && <p className="text-sm text-muted-foreground">You have reached the limit of {limit} projects.</p>}

      {records.length === 0 ? (
        <div className="rounded-xl border border-dashed p-6 text-center">
          <p className="font-medium">No projects added yet</p>
          <p className="mt-1 text-sm text-muted-foreground">Add school or college projects, things you have built or made, research, and awards.</p>
        </div>
      ) : (
        <ol className="space-y-3" aria-label="Your projects">
          {records.map((r, index) => {
            const dates = r.start_date ? [formatMonth(r.start_date), r.end_date ? formatMonth(r.end_date) : "ongoing"].join(" – ") : null;
            return (
              <li key={r.id} className="rounded-xl border bg-card p-4">
                <h3 className="font-semibold">{r.title}</h3>
                <p className="text-sm text-muted-foreground">
                  {[typeLabel(r.type), r.role, dates].filter(Boolean).join(" · ")}
                </p>
                {r.description && <p className="mt-2 whitespace-pre-line text-sm">{r.description}</p>}
                {r.url && (
                  <p className="mt-2">
                    <ExternalLink href={r.url} label={`Open ${r.title} on ${displayHost(r.url)}`}>
                      {displayHost(r.url)}
                    </ExternalLink>
                  </p>
                )}
                <div className="mt-3">
                  <RecordActions
                    label={r.title}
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

function ProjectForm({
  record,
  onCancel,
  onSaved,
}: {
  record: ProjectRecord | null;
  onCancel: () => void;
  onSaved: (message: string) => Promise<void>;
}) {
  const [descriptionLength, setDescriptionLength] = useState(record?.description?.length ?? 0);
  const [errors, setErrors] = useState<ApiError | null>(null);
  const [message, setMessage] = useState<string | null>(null);
  const [pending, setPending] = useState(false);
  const err = (f: string) => errors?.field(f);

  async function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    const body = {
      type: form.get("project_type") || null,
      title: form.get("project_title"),
      role: form.get("role") || null,
      description: form.get("project_description") || null,
      start_date: form.get("project_start") || null,
      end_date: form.get("project_end") || null,
      url: form.get("project_url") || null,
    };
    setPending(true);
    setErrors(null);
    setMessage(null);
    try {
      if (record) await api.patch(`/me/talent/projects/${record.id}`, body);
      else await api.post("/me/talent/projects", body);
      await onSaved(record ? "Project updated." : "Project added.");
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

  // Field names are prefixed: the Links form shares this page.
  return (
    <form aria-label={record ? "Edit project" : "Add project"} onSubmit={onSubmit} className="space-y-4 rounded-xl border bg-card p-5" noValidate>
      <h3 className="font-semibold text-brand-navy">{record ? "Edit project" : "Add project"}</h3>
      {message && <FormMessage tone="error">{message}</FormMessage>}

      <div className="space-y-1.5">
        <Label htmlFor="project_type">Type</Label>
        <select id="project_type" name="project_type" defaultValue={record?.type ?? ""} aria-invalid={err("type") ? true : undefined} className="h-10 w-full rounded-md border bg-background px-2 text-sm">
          <option value="" disabled>
            Choose a type
          </option>
          {projectTypes.map((t) => (
            <option key={t.value} value={t.value}>
              {t.label}
            </option>
          ))}
        </select>
        {err("type") && <p className="text-sm text-destructive">{err("type")}</p>}
      </div>
      <Field id="project_title" label="Title" maxLength={150} defaultValue={record?.title ?? ""} error={err("title")} />
      <Field id="role" label="Your role (optional)" maxLength={100} defaultValue={record?.role ?? ""} error={err("role")} />

      <div className="grid gap-4 sm:grid-cols-2">
        <Field id="project_start" label="Start month (optional)" type="month" min="1950-01" defaultValue={record?.start_date ?? ""} error={err("start_date")} />
        <Field id="project_end" label="End month (optional)" type="month" min="1950-01" defaultValue={record?.end_date ?? ""} hint="Leave empty for ongoing work." error={err("end_date")} />
      </div>

      <Field
        id="project_url"
        label="Web address (optional)"
        type="url"
        maxLength={2048}
        defaultValue={record?.url ?? ""}
        hint="Must start with https://"
        error={err("url")}
      />

      <div className="space-y-1.5">
        <Label htmlFor="project_description">Description (optional)</Label>
        <textarea
          id="project_description"
          name="project_description"
          rows={4}
          maxLength={DESCRIPTION_MAX}
          defaultValue={record?.description ?? ""}
          onChange={(e) => setDescriptionLength(e.target.value.length)}
          aria-describedby="project-description-count"
          className="w-full rounded-md border bg-background p-2 text-sm"
        />
        <p id="project-description-count" className="text-xs text-muted-foreground">
          {descriptionLength} of {DESCRIPTION_MAX} characters
        </p>
        {err("description") && <p className="text-sm text-destructive">{err("description")}</p>}
      </div>

      <div className="flex gap-2">
        <Button type="submit" disabled={pending}>
          {pending ? "Saving…" : record ? "Save changes" : "Save project"}
        </Button>
        <Button type="button" variant="outline" onClick={onCancel}>
          Cancel
        </Button>
      </div>
    </form>
  );
}
