"use client";

import Link from "next/link";
import { useId, useState } from "react";

import { FormMessage } from "@/components/forms/form-parts";
import { Button } from "@/components/ui/button";
import { api, describeError } from "@/lib/api-client";
import type { DocumentItem, DocumentsResponse, EvidenceItem } from "@/lib/auth/types";
import { downloadDocument, statusText } from "@/lib/documents";

export type EvidenceCollection = "education" | "certifications" | "experiences" | "projects";

/** At most five supporting documents per record (also enforced by the API and database). */
export const MAX_EVIDENCE = 5;

/**
 * "Supporting documents" on a profile record (M2 Stage 6.3/6.4, D-088): the
 * owner attaches their own documents that passed the security check, downloads
 * or removes them. Only clean documents are offered; the API checks again.
 */
export function SupportingDocuments({
  collection,
  recordId,
  recordLabel,
  initial = [],
}: {
  collection: EvidenceCollection;
  recordId: string;
  recordLabel: string;
  initial?: EvidenceItem[];
}) {
  const [items, setItems] = useState<EvidenceItem[]>(initial);
  const [choosing, setChoosing] = useState(false);
  const [options, setOptions] = useState<DocumentItem[] | null>(null);
  const [selected, setSelected] = useState("");
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const selectId = useId();
  const base = `/me/talent/${collection}/${recordId}/evidence`;

  async function openChooser() {
    setError(null);
    setChoosing(true);
    try {
      const res = await api.get<DocumentsResponse>("/me/documents");
      const attached = new Set(items.map((i) => i.document_id));
      const usable = res.data.filter((d) => d.status === "clean" && !attached.has(d.id));
      setOptions(usable);
      setSelected(usable[0]?.id ?? "");
    } catch (e) {
      setError(describeError(e));
      setChoosing(false);
    }
  }

  async function attach() {
    if (!selected) return;
    setBusy(true);
    setError(null);
    try {
      const res = await api.put<{ data: EvidenceItem[] }>(`${base}/${selected}`);
      setItems(res.data);
      setChoosing(false);
      setOptions(null);
    } catch (e) {
      setError(describeError(e));
    } finally {
      setBusy(false);
    }
  }

  async function detach(item: EvidenceItem) {
    setBusy(true);
    setError(null);
    try {
      await api.delete(`${base}/${item.document_id}`);
      setItems((current) => current.filter((i) => i.document_id !== item.document_id));
    } catch (e) {
      setError(describeError(e));
    } finally {
      setBusy(false);
    }
  }

  async function download(item: EvidenceItem) {
    setError(null);
    try {
      await downloadDocument(item.document_id);
    } catch (e) {
      setError(describeError(e));
    }
  }

  return (
    <section aria-label={`Supporting documents for ${recordLabel}`} className="mt-3 border-t pt-3">
      <h4 className="text-sm font-medium">Supporting documents</h4>
      {items.length > 0 ? (
        <ul className="mt-2 space-y-2">
          {items.map((item) => (
            <li key={item.document_id} className="flex flex-wrap items-center justify-between gap-2 text-sm">
              <span className="min-w-0 break-all">
                {item.name} <span className="text-muted-foreground">({statusText[item.status].label})</span>
              </span>
              <span className="flex gap-2">
                {item.status === "clean" && (
                  <Button type="button" size="sm" variant="outline" className="min-h-11" onClick={() => download(item)} aria-label={`Download ${item.name}`}>
                    Download
                  </Button>
                )}
                <Button type="button" size="sm" variant="ghost" className="min-h-11" disabled={busy} onClick={() => detach(item)} aria-label={`Remove ${item.name} from ${recordLabel}`}>
                  Remove
                </Button>
              </span>
            </li>
          ))}
        </ul>
      ) : (
        <p className="mt-1 text-sm text-muted-foreground">None attached.</p>
      )}

      {choosing && options !== null && (
        <div className="mt-2">
          {options.length === 0 ? (
            <p className="text-sm">
              No documents ready to attach.{" "}
              <Link href="/app/talent/profile/documents" className="text-primary underline underline-offset-2">
                Upload one in Documents
              </Link>{" "}
              and attach it once it has passed the security check.
            </p>
          ) : (
            <div className="flex flex-wrap items-end gap-2">
              <div className="flex flex-col gap-1">
                <label htmlFor={selectId} className="text-sm">
                  Document to attach
                </label>
                <select
                  id={selectId}
                  value={selected}
                  onChange={(e) => setSelected(e.target.value)}
                  className="min-h-11 rounded-md border bg-background px-2 text-sm"
                >
                  {options.map((d) => (
                    <option key={d.id} value={d.id}>
                      {d.name}
                    </option>
                  ))}
                </select>
              </div>
              <Button type="button" size="sm" className="min-h-11" disabled={busy || !selected} onClick={attach}>
                Attach
              </Button>
              <Button type="button" size="sm" variant="outline" className="min-h-11" onClick={() => setChoosing(false)}>
                Cancel
              </Button>
            </div>
          )}
        </div>
      )}

      {!choosing && items.length < MAX_EVIDENCE && (
        <Button type="button" size="sm" variant="outline" className="mt-2 min-h-11" onClick={openChooser} aria-label={`Attach a document to ${recordLabel}`}>
          Attach a document
        </Button>
      )}
      {error && (
        <div className="mt-2">
          <FormMessage tone="error">{error}</FormMessage>
        </div>
      )}
    </section>
  );
}
