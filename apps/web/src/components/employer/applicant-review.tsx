"use client";

import { useRouter } from "next/navigation";
import { useState, type FormEvent } from "react";

import { ProfileSnapshotView } from "@/components/applications/profile-snapshot";
import { FormMessage } from "@/components/forms/form-parts";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Label } from "@/components/ui/label";
import { ApiError, api, describeError } from "@/lib/api-client";
import { APPLICATION_STATUS, MOVE_LABEL } from "@/lib/applications";
import type { ApplicantReview } from "@/lib/auth/types";
import { formatDay } from "@/lib/organisations";

function errorText(e: unknown): string {
  if (e instanceof ApiError) return Object.values(e.errors)[0]?.[0] ?? e.message;
  return describeError(e);
}

/**
 * One application for the organisation (M3.5): the fixed copy sent, files opened through recorded
 * links (the applicant sees each opening), status moves and internal notes.
 */
export function ApplicantReviewPanel({ base, application: a, open = (url) => window.location.assign(url) }: { base: string; application: ApplicantReview; open?: (url: string) => void }) {
  const router = useRouter();
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState<{ tone: "error" | "success"; text: string } | null>(null);
  const [note, setNote] = useState("");

  async function run(action: () => Promise<unknown>, success?: string) {
    setBusy(true);
    setMessage(null);
    try {
      await action();
      if (success) setMessage({ tone: "success", text: success });
      router.refresh();
    } catch (e) {
      setMessage({ tone: "error", text: errorText(e) });
    } finally {
      setBusy(false);
    }
  }

  const file = (resource: "cv" | "document", documentId?: string) =>
    run(async () => {
      const res = await api.post<{ data: { url: string } }>(`${base}/files`, { resource, document_id: documentId ?? null });
      open(res.data.url);
    });

  function onNote(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    void run(async () => {
      await api.post(`${base}/notes`, { body: note });
      setNote("");
    }, "Note added.");
  }

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-center gap-2">
        <Badge variant="outline">{APPLICATION_STATUS[a.status]}</Badge>
        <span className="text-sm text-muted-foreground">Sent {formatDay(a.submitted_at)}</span>
      </div>
      <div role="status" aria-live="polite" aria-label="Application messages">
        {message && <FormMessage tone={message.tone}>{message.text}</FormMessage>}
      </div>

      {a.anonymised ? (
        <FormMessage tone="info">This application was anonymised under the retention rule. Only its status and dates remain.</FormMessage>
      ) : (
        <>
          {a.moves.length > 0 && (
            <section aria-labelledby="moves-heading" className="space-y-2 rounded-xl border bg-card p-5">
              <h2 id="moves-heading" className="font-semibold text-brand-navy">
                Next step
              </h2>
              <div className="flex flex-wrap gap-2">
                {a.moves.map((to) => (
                  <Button
                    key={to}
                    type="button"
                    variant={to === "unsuccessful" ? "outline" : "default"}
                    className="min-h-11"
                    disabled={busy}
                    onClick={() => void run(() => api.post(`${base}/status`, { status: to }), `Status: ${APPLICATION_STATUS[to]}.`)}
                  >
                    {MOVE_LABEL[to] ?? APPLICATION_STATUS[to]}
                  </Button>
                ))}
              </div>
              <p className="text-xs text-muted-foreground">The applicant sees the status, never your notes.</p>
            </section>
          )}

          <section aria-labelledby="files-heading" className="space-y-2 rounded-xl border bg-card p-5 text-sm">
            <h2 id="files-heading" className="font-semibold text-brand-navy">
              CV and documents
            </h2>
            <div className="flex flex-wrap gap-2">
              {a.cv && (
                <Button type="button" variant="outline" className="min-h-11" disabled={busy} onClick={() => void file("cv")}>
                  Open CV<span className="sr-only"> ({a.cv.title})</span>
                </Button>
              )}
              {a.documents.map((d) => (
                <Button key={d.id} type="button" variant="outline" className="min-h-11" disabled={busy} onClick={() => void file("document", d.id)}>
                  Open {d.name}
                </Button>
              ))}
            </div>
            <p className="text-xs text-muted-foreground">Each opening is recorded and the applicant can see that your organisation opened it.</p>
          </section>

          {(a.cover_note || a.answers.length > 0) && (
            <section aria-labelledby="letter-heading" className="space-y-3 rounded-xl border bg-card p-5 text-sm">
              <h2 id="letter-heading" className="font-semibold text-brand-navy">
                Cover note and answers
              </h2>
              {a.cover_note && <p className="whitespace-pre-line">{a.cover_note}</p>}
              {a.answers.map((x, i) => (
                <div key={i}>
                  <p className="font-medium">{x.question}</p>
                  <p className="whitespace-pre-line text-muted-foreground">{x.answer ?? "No answer"}</p>
                </div>
              ))}
            </section>
          )}

          {a.profile && (
            <section aria-labelledby="profile-heading" className="space-y-2 rounded-xl border bg-card p-5">
              <h2 id="profile-heading" className="font-semibold text-brand-navy">
                Profile, as sent
              </h2>
              <ProfileSnapshotView snapshot={a.profile} />
            </section>
          )}

          <section aria-labelledby="notes-heading" className="space-y-3 rounded-xl border bg-card p-5 text-sm">
            <h2 id="notes-heading" className="font-semibold text-brand-navy">
              Internal notes
            </h2>
            {a.notes.length > 0 && (
              <ul className="space-y-2">
                {a.notes.map((n) => (
                  <li key={n.id}>
                    <p className="whitespace-pre-line">{n.body}</p>
                    <p className="text-xs text-muted-foreground">
                      {n.author ?? "Former member"} · {formatDay(n.at)}
                    </p>
                  </li>
                ))}
              </ul>
            )}
            <form aria-label="New internal note" onSubmit={onNote} className="space-y-2">
              <Label htmlFor="note">Add a note (only your organisation sees it)</Label>
              <textarea id="note" value={note} onChange={(e) => setNote(e.target.value)} maxLength={2000} rows={3} className="w-full rounded-md border bg-background p-2" />
              <Button type="submit" variant="outline" className="min-h-11" disabled={busy || note.trim() === ""}>
                Add note
              </Button>
            </form>
          </section>
        </>
      )}

      <section aria-labelledby="history-heading" className="space-y-2 rounded-xl border bg-card p-5 text-sm">
        <h2 id="history-heading" className="font-semibold text-brand-navy">
          History
        </h2>
        <ol className="space-y-1">
          {a.history.map((h, i) => (
            <li key={i}>
              {APPLICATION_STATUS[h.status]} · {formatDay(h.at)}
              {h.by === "applicant" ? " · by the applicant" : h.actor ? ` · ${h.actor}` : ""}
            </li>
          ))}
        </ol>
      </section>
    </div>
  );
}
