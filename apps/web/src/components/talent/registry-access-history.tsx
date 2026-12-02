"use client";

import { useState } from "react";

import { FormMessage } from "@/components/forms/form-parts";
import { Button } from "@/components/ui/button";
import { api, describeError } from "@/lib/api-client";
import type { MyRegistryAccess } from "@/lib/auth/types";

const when = new Intl.DateTimeFormat("en-GB", { dateStyle: "medium", timeStyle: "short", timeZone: "Africa/Lusaka" });

/**
 * Who has accessed your profile (M2 Stage 8, D-091, D-098): each registry access to the young person's
 * profile or documents, by role, with the time and reason. Never the staff member's name or account.
 */
export function RegistryAccessHistory({ entries, total }: { entries: MyRegistryAccess[]; total: number }) {
  return (
    <section aria-labelledby="access-heading" className="space-y-3 rounded-xl border bg-card p-5">
      <h3 id="access-heading" className="font-semibold text-brand-navy">
        Who has accessed your profile
      </h3>
      <p className="text-sm text-muted-foreground">
        Authorised registry staff can open your profile or checked documents only with a recorded reason. Each time, it is listed here with
        their role, the date and time, and the reason.
      </p>
      {entries.length === 0 ? (
        <p className="text-sm">No one from the registry has accessed your profile or documents.</p>
      ) : (
        <>
          <ul className="space-y-2" aria-label="Registry access to your data">
            {entries.map((e) => (
              <li key={e.id} className="rounded-lg border p-3 text-sm">
                <p className="font-medium">
                  {e.role} opened {e.resource_type === "profile" ? "your profile" : <span className="break-all">{e.resource}</span>}
                </p>
                <p className="text-muted-foreground">
                  <time dateTime={e.accessed_at}>{when.format(new Date(e.accessed_at))}</time>
                  {e.reason_category && <> · {e.reason_category}</>}
                </p>
                {e.reason && <p className="mt-1 break-words">Reason: {e.reason}</p>}
              </li>
            ))}
          </ul>
          {total > entries.length && <p className="text-sm text-muted-foreground">Showing the latest {entries.length} of {total}. Your data download includes all of them.</p>}
        </>
      )}
    </section>
  );
}

/** Download my data (M2 Stage 8.4, D-098): the young person's own data as a JSON file. */
export function DataDownload({ save = saveFile }: { save?: (name: string, text: string) => void }) {
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState<{ tone: "error" | "success"; text: string } | null>(null);

  async function download() {
    setBusy(true);
    setMessage(null);
    try {
      const data = await api.get<Record<string, unknown>>("/me/data-export");
      save(`my-ytp-data-${new Date().toISOString().slice(0, 10)}.json`, JSON.stringify(data, null, 2));
      setMessage({ tone: "success", text: "Your data file has been downloaded." });
    } catch (e) {
      setMessage({ tone: "error", text: describeError(e) });
    } finally {
      setBusy(false);
    }
  }

  return (
    <section aria-labelledby="download-heading" className="space-y-3 rounded-xl border bg-card p-5">
      <h3 id="download-heading" className="font-semibold text-brand-navy">
        Download my data
      </h3>
      <p className="text-sm text-muted-foreground">
        A file (JSON) with your account, profile, referees, privacy choices, document details, CVs and registry access history. Your files
        themselves are downloaded one by one from Documents and My CVs.
      </p>
      <Button type="button" variant="outline" className="min-h-11" disabled={busy} onClick={download}>
        {busy ? "Preparing…" : "Download my data"}
      </Button>
      <div role="status" aria-live="polite" aria-label="Data download status">
        {message && <FormMessage tone={message.tone}>{message.text}</FormMessage>}
      </div>
    </section>
  );
}

function saveFile(name: string, text: string) {
  const url = URL.createObjectURL(new Blob([text], { type: "application/json" }));
  const link = document.createElement("a");
  link.href = url;
  link.download = name;
  link.click();
  URL.revokeObjectURL(url);
}
