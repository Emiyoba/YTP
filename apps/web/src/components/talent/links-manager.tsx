"use client";

import { useRouter } from "next/navigation";
import { useState, type FormEvent } from "react";

import { Field, FormMessage } from "@/components/forms/form-parts";
import { ExternalLink, RecordActions, displayHost, moved } from "@/components/talent/record-parts";
import { Button } from "@/components/ui/button";
import { Label } from "@/components/ui/label";
import { ApiError, api, describeError } from "@/lib/api-client";
import type { LinkRecord } from "@/lib/auth/types";

/** The five link kinds (D-084). */
export const linkKinds = [
  { value: "portfolio", label: "Portfolio" },
  { value: "linkedin", label: "LinkedIn" },
  { value: "github", label: "GitHub" },
  { value: "website", label: "Website" },
  { value: "other", label: "Other" },
] as const;

const kindLabel = (value: string) => linkKinds.find((k) => k.value === value)?.label ?? value;

/** Profile links: a separate section on the Projects page (D-084), not mixed into projects. Owner-only. */
export function LinksManager({ initial, limit }: { initial: LinkRecord[]; limit: number }) {
  const router = useRouter();
  const [records, setRecords] = useState(initial);
  const [editing, setEditing] = useState<LinkRecord | "new" | null>(null);
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState<{ tone: "success" | "error"; text: string } | null>(null);

  async function reload(text: string) {
    const res = await api.get<{ data: LinkRecord[] }>("/me/talent/links");
    setRecords(res.data);
    setMessage({ tone: "success", text });
    router.refresh();
  }

  async function move(index: number, direction: -1 | 1) {
    setBusy(true);
    try {
      const res = await api.put<{ data: LinkRecord[] }>("/me/talent/links/order", { ids: moved(records, index, direction) });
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
      await api.delete(`/me/talent/links/${id}`);
      await reload("Link deleted.");
    } catch (e) {
      setMessage({ tone: "error", text: describeError(e) });
    } finally {
      setBusy(false);
    }
  }

  return (
    <div className="space-y-6">
      <p className="text-sm text-muted-foreground">Add links to your portfolio, professional profiles or website. Only https:// addresses can be added.</p>
      {message && <FormMessage tone={message.tone}>{message.text}</FormMessage>}

      {editing ? (
        <LinkForm
          record={editing === "new" ? null : editing}
          onCancel={() => setEditing(null)}
          onSaved={async (text) => {
            setEditing(null);
            await reload(text);
          }}
        />
      ) : (
        <Button type="button" onClick={() => setEditing("new")} disabled={records.length >= limit}>
          Add link
        </Button>
      )}
      {records.length >= limit && <p className="text-sm text-muted-foreground">You have reached the limit of {limit} links.</p>}

      {records.length === 0 ? (
        <div className="rounded-xl border border-dashed p-6 text-center">
          <p className="font-medium">No links added yet</p>
        </div>
      ) : (
        <ol className="space-y-3" aria-label="Your links">
          {records.map((r, index) => (
            <li key={r.id} className="rounded-xl border bg-card p-4">
              <p className="font-semibold">{r.label}</p>
              <p className="text-sm text-muted-foreground">
                {kindLabel(r.kind)} ·{" "}
                <ExternalLink href={r.url} label={`${r.label} on ${displayHost(r.url)}`}>
                  {displayHost(r.url)}
                </ExternalLink>
              </p>
              <div className="mt-3">
                <RecordActions
                  label={r.label}
                  index={index}
                  count={records.length}
                  busy={busy}
                  onEdit={() => setEditing(r)}
                  onMove={(d) => move(index, d)}
                  onDelete={() => remove(r.id)}
                />
              </div>
            </li>
          ))}
        </ol>
      )}
    </div>
  );
}

function LinkForm({
  record,
  onCancel,
  onSaved,
}: {
  record: LinkRecord | null;
  onCancel: () => void;
  onSaved: (message: string) => Promise<void>;
}) {
  const [errors, setErrors] = useState<ApiError | null>(null);
  const [message, setMessage] = useState<string | null>(null);
  const [pending, setPending] = useState(false);
  const err = (f: string) => errors?.field(f);

  async function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    const body = { kind: form.get("link_kind") || null, label: form.get("link_label"), url: form.get("link_url") || null };
    setPending(true);
    setErrors(null);
    setMessage(null);
    try {
      if (record) await api.patch(`/me/talent/links/${record.id}`, body);
      else await api.post("/me/talent/links", body);
      await onSaved(record ? "Link updated." : "Link added.");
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
    <form aria-label={record ? "Edit link" : "Add link"} onSubmit={onSubmit} className="space-y-4 rounded-xl border bg-card p-5" noValidate>
      <h3 className="font-semibold text-brand-navy">{record ? "Edit link" : "Add link"}</h3>
      {message && <FormMessage tone="error">{message}</FormMessage>}
      <div className="space-y-1.5">
        <Label htmlFor="link_kind">Kind of link</Label>
        <select id="link_kind" name="link_kind" defaultValue={record?.kind ?? ""} aria-invalid={err("kind") ? true : undefined} className="h-10 w-full rounded-md border bg-background px-2 text-sm">
          <option value="" disabled>
            Choose a kind
          </option>
          {linkKinds.map((k) => (
            <option key={k.value} value={k.value}>
              {k.label}
            </option>
          ))}
        </select>
        {err("kind") && <p className="text-sm text-destructive">{err("kind")}</p>}
      </div>
      <Field id="link_label" label="Label" maxLength={80} defaultValue={record?.label ?? ""} hint="For example: My design portfolio" error={err("label")} />
      <Field id="link_url" label="Web address" type="url" maxLength={2048} defaultValue={record?.url ?? ""} hint="Must start with https://" error={err("url")} />
      <div className="flex gap-2">
        <Button type="submit" disabled={pending}>
          {pending ? "Saving…" : record ? "Save changes" : "Save link"}
        </Button>
        <Button type="button" variant="outline" onClick={onCancel}>
          Cancel
        </Button>
      </div>
    </form>
  );
}
