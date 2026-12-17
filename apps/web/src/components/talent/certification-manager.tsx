"use client";

import { useRouter } from "next/navigation";
import { useState, type FormEvent } from "react";

import { Field, FormMessage } from "@/components/forms/form-parts";
import { RecordActions, VerificationBadge, formatMonth, moved, selfDeclaredNote } from "@/components/talent/record-parts";
import { SupportingDocuments } from "@/components/talent/supporting-documents";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { ApiError, api, describeError } from "@/lib/api-client";
import type { CertificationRecord } from "@/lib/auth/types";

/** Certifications: optional, not counted in profile completion (D-048, D-050). */
export function CertificationManager({ initial, limit }: { initial: CertificationRecord[]; limit: number }) {
  const router = useRouter();
  const [records, setRecords] = useState(initial);
  const [editing, setEditing] = useState<CertificationRecord | "new" | null>(null);
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState<{ tone: "success" | "error"; text: string } | null>(null);

  async function reload(text: string) {
    const res = await api.get<{ data: CertificationRecord[] }>("/me/talent/certifications");
    setRecords(res.data);
    setMessage({ tone: "success", text });
    router.refresh();
  }

  async function move(index: number, direction: -1 | 1) {
    setBusy(true);
    try {
      const res = await api.put<{ data: CertificationRecord[] }>("/me/talent/certifications/order", { ids: moved(records, index, direction) });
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
      await api.delete(`/me/talent/certifications/${id}`);
      await reload("Certification deleted.");
    } catch (e) {
      setMessage({ tone: "error", text: describeError(e) });
    } finally {
      setBusy(false);
    }
  }

  return (
    <div className="space-y-6">
      <p className="text-sm text-muted-foreground">
        Certifications are optional and do not affect your profile completion. {selfDeclaredNote}
      </p>
      {message && <FormMessage tone={message.tone}>{message.text}</FormMessage>}

      {editing ? (
        <CertificationForm
          record={editing === "new" ? null : editing}
          onCancel={() => setEditing(null)}
          onSaved={async (text) => {
            setEditing(null);
            await reload(text);
          }}
        />
      ) : (
        <Button type="button" onClick={() => setEditing("new")} disabled={records.length >= limit}>
          Add certification
        </Button>
      )}

      {records.length === 0 ? (
        <div className="rounded-xl border border-dashed p-6 text-center">
          <p className="font-medium">No certifications added yet</p>
          <p className="mt-1 text-sm text-muted-foreground">Add professional certificates or short-course awards if you have any.</p>
        </div>
      ) : (
        <ol className="space-y-3" aria-label="Your certifications">
          {records.map((r, index) => (
            <li key={r.id} className="rounded-xl border bg-card p-4">
              <div className="flex flex-wrap items-start justify-between gap-2">
                <div>
                  <h3 className="font-semibold">{r.name}</h3>
                  <p className="text-sm">{r.issuer}</p>
                  <p className="text-sm text-muted-foreground">
                    {r.issued_on ? `Issued ${formatMonth(r.issued_on)}` : "Issue date not given"}
                    {" · "}
                    {r.expires_on ? `Expires ${formatMonth(r.expires_on)}` : "Does not expire"}
                    {r.credential_id && ` · Credential ID ${r.credential_id}`}
                  </p>
                  {r.source === "ytp_learning" && r.verify_url && (
                    <a href={r.verify_url} target="_blank" rel="noopener" className="inline-flex min-h-11 items-center text-sm text-primary underline underline-offset-2">
                      Check it on the verification page <span className="sr-only">(opens in a new tab)</span>
                    </a>
                  )}
                  {r.credential_url && (
                    <a href={r.credential_url} target="_blank" rel="noopener noreferrer nofollow" className="text-sm text-primary underline underline-offset-2">
                      Credential link <span className="sr-only">(opens in a new tab)</span>
                    </a>
                  )}
                </div>
                <div className="flex gap-2">
                  {/* A date fact only: says nothing about authenticity (D-048). */}
                  {r.is_expired && <Badge variant="outline">Expired</Badge>}
                  <VerificationBadge verification={r.verification} title={r.source === "ytp_learning" ? "Issued through YTP. Anyone can check it with its reference." : undefined} />
                </div>
              </div>
              <SupportingDocuments collection="certifications" recordId={r.id} recordLabel={`${r.name}, ${r.issuer}`} initial={r.evidence} />
              <div className="mt-3">
                <RecordActions
                  label={`${r.name}, ${r.issuer}`}
                  index={index}
                  count={records.length}
                  busy={busy}
                  onEdit={r.source === "ytp_learning" ? undefined : () => setEditing(r)}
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

function CertificationForm({
  record,
  onCancel,
  onSaved,
}: {
  record: CertificationRecord | null;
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
    const body = {
      name: form.get("name"),
      issuer: form.get("issuer"),
      issued_on: form.get("issued_on") || null,
      expires_on: form.get("expires_on") || null,
      credential_id: form.get("credential_id"),
      credential_url: form.get("credential_url") || null,
    };
    setPending(true);
    setErrors(null);
    setMessage(null);
    try {
      if (record) await api.patch(`/me/talent/certifications/${record.id}`, body);
      else await api.post("/me/talent/certifications", body);
      await onSaved(record ? "Certification updated." : "Certification added.");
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
    <form aria-label={record ? "Edit certification" : "Add certification"} onSubmit={onSubmit} className="space-y-4 rounded-xl border bg-card p-5" noValidate>
      <h3 className="font-semibold text-brand-navy">{record ? "Edit certification" : "Add certification"}</h3>
      {message && <FormMessage tone="error">{message}</FormMessage>}
      <Field id="name" label="Certification name" maxLength={150} defaultValue={record?.name ?? ""} error={err("name")} />
      <Field id="issuer" label="Issuing organisation" maxLength={150} defaultValue={record?.issuer ?? ""} error={err("issuer")} />
      <div className="grid gap-4 sm:grid-cols-2">
        <Field id="issued_on" label="Issue month (optional)" type="month" min="1950-01" defaultValue={record?.issued_on ?? ""} error={err("issued_on")} />
        <Field id="expires_on" label="Expiry month (optional)" type="month" min="1950-01" defaultValue={record?.expires_on ?? ""} hint="Leave empty if it does not expire." error={err("expires_on")} />
      </div>
      <Field id="credential_id" label="Credential ID (optional)" maxLength={100} defaultValue={record?.credential_id ?? ""} error={err("credential_id")} />
      <Field
        id="credential_url"
        label="Credential link (optional)"
        type="url"
        maxLength={2048}
        defaultValue={record?.credential_url ?? ""}
        hint="Must start with https://"
        error={err("credential_url")}
      />
      <p className="text-xs text-muted-foreground">Supporting documents can be added in a later update.</p>
      <div className="flex gap-2">
        <Button type="submit" disabled={pending}>{pending ? "Saving…" : record ? "Save changes" : "Save certification"}</Button>
        <Button type="button" variant="outline" onClick={onCancel}>Cancel</Button>
      </div>
    </form>
  );
}
