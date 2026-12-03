"use client";

import { useRouter } from "next/navigation";
import { useState } from "react";

import { FormMessage } from "@/components/forms/form-parts";
import { Button } from "@/components/ui/button";
import { api, describeError } from "@/lib/api-client";
import type { MyApplication } from "@/lib/auth/types";

/** The applicant's actions on their application (M3.5): their own copies, withdraw, delete when withdrawn. */
export function MyApplicationActions({ application, open = (url) => window.location.assign(url) }: { application: MyApplication; open?: (url: string) => void }) {
  const router = useRouter();
  const [busy, setBusy] = useState(false);
  const [confirming, setConfirming] = useState(false);
  const [message, setMessage] = useState<{ tone: "error" | "success"; text: string } | null>(null);
  const base = `/me/applications/${application.id}`;

  async function run(action: () => Promise<void>) {
    setBusy(true);
    setMessage(null);
    try {
      await action();
    } catch (e) {
      setMessage({ tone: "error", text: describeError(e) });
    } finally {
      setBusy(false);
    }
  }

  const download = (resource: "cv" | "document", documentId?: string) =>
    run(async () => {
      const res = await api.post<{ data: { url: string } }>(`${base}/files`, { resource, document_id: documentId ?? null });
      open(res.data.url);
    });

  return (
    <section aria-labelledby="actions-heading" className="space-y-3 rounded-xl border bg-card p-5 text-sm">
      <h2 id="actions-heading" className="font-semibold text-brand-navy">
        What you sent
      </h2>
      <div role="status" aria-live="polite">
        {message && <FormMessage tone={message.tone}>{message.text}</FormMessage>}
      </div>
      <div className="flex flex-wrap gap-2">
        {application.cv.source && (
          <Button type="button" variant="outline" className="min-h-11" disabled={busy} onClick={() => void download("cv")}>
            Download your CV<span className="sr-only"> as sent</span>
          </Button>
        )}
        {application.documents.map((d) => (
          <Button key={d.id} type="button" variant="outline" className="min-h-11" disabled={busy} onClick={() => void download("document", d.id)}>
            Download {d.name}
          </Button>
        ))}
      </div>
      {application.can_withdraw &&
        (confirming ? (
          <div className="space-y-2 rounded-lg border border-destructive p-3">
            <p>Withdraw this application? The organisation will see that you withdrew. This cannot be undone.</p>
            <div className="flex flex-wrap gap-2">
              <Button
                type="button"
                variant="destructive"
                className="min-h-11"
                disabled={busy}
                onClick={() =>
                  void run(async () => {
                    await api.post(`${base}/withdraw`);
                    setConfirming(false);
                    router.refresh();
                  })
                }
              >
                Withdraw application
              </Button>
              <Button type="button" variant="outline" className="min-h-11" onClick={() => setConfirming(false)}>
                Keep it
              </Button>
            </div>
          </div>
        ) : (
          <Button type="button" variant="outline" className="min-h-11" onClick={() => setConfirming(true)}>
            Withdraw…
          </Button>
        ))}
      {application.can_delete && (
        <Button
          type="button"
          variant="outline"
          className="min-h-11"
          disabled={busy}
          onClick={() =>
            void run(async () => {
              await api.delete(base);
              router.push("/app/talent/jobs");
            })
          }
        >
          Delete this withdrawn application
        </Button>
      )}
    </section>
  );
}
