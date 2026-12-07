"use client";

import { useRouter } from "next/navigation";
import { useState } from "react";

import { Field, FormMessage } from "@/components/forms/form-parts";
import { Button } from "@/components/ui/button";
import { ApiError, api, describeError } from "@/lib/api-client";
import type { Posting } from "@/lib/auth/types";

/** YYYY-MM-DD in Lusaka, `days` from today. */
export function lusakaDay(days: number, now: Date = new Date()): string {
  const d = new Date(now.getTime() + days * 86_400_000);
  return new Intl.DateTimeFormat("en-CA", { timeZone: "Africa/Lusaka", year: "numeric", month: "2-digit", day: "2-digit" }).format(d);
}

function errorText(e: unknown): string {
  if (e instanceof ApiError) {
    if (e.status === 403) return "Only an owner or the person who created this posting can do this.";
    return e.field("closing_date") ?? e.field("closes_at") ?? e.field("limit") ?? Object.values(e.errors)[0]?.[0] ?? e.message;
  }
  return describeError(e);
}

/**
 * Copy, extend and reopen (M3.9.2, D-128 J5). Copy makes a new draft with the same content (dates
 * cleared). Extend moves an open posting's closing date later. A posting closed early can be reopened
 * once, within 30 days, with a new closing date. Changes to the closing date are recorded and shown.
 */
export function RepostActions({ organisationId, posting }: { organisationId: string; posting: Posting }) {
  const router = useRouter();
  const [busy, setBusy] = useState(false);
  const [date, setDate] = useState("");
  const [message, setMessage] = useState<{ tone: "success" | "error"; text: string } | null>(null);
  const base = `/employer/organisations/${organisationId}/postings/${posting.id}`;
  // The API gives "closed" for a published posting past its closing date.
  const open = posting.status === "published";
  const canReopen = posting.status === "closed" && posting.reopen_refusal === null;
  const removed = posting.moderation_status === "removed";
  if (!posting.can_manage || posting.status === "draft") return null;

  async function copy() {
    setBusy(true);
    setMessage(null);
    try {
      const res = await api.post<{ data: Posting }>(`${base}/copy`);
      router.push(`/app/employer/organisations/${organisationId}/postings/${res.data.id}`);
    } catch (e) {
      setMessage({ tone: "error", text: errorText(e) });
      setBusy(false);
    }
  }

  async function changeDate(action: "extend" | "reopen") {
    setBusy(true);
    setMessage(null);
    try {
      await api.post(`${base}/${action}`, { closing_date: date });
      setMessage({ tone: "success", text: action === "extend" ? "Closing date extended." : "Posting reopened." });
      setDate("");
      router.refresh();
    } catch (e) {
      setMessage({ tone: "error", text: errorText(e) });
    } finally {
      setBusy(false);
    }
  }

  return (
    <section aria-labelledby="repost-heading" className="space-y-3 rounded-xl border bg-card p-5">
      <h2 id="repost-heading" className="font-semibold text-brand-navy">
        Advertise again
      </h2>
      <div role="status" aria-live="polite" aria-label="Advertise again messages">
        {message && <FormMessage tone={message.tone}>{message.text}</FormMessage>}
      </div>

      {(open || canReopen) && (
        <form
          aria-label={open ? "Extend the closing date" : "Reopen this posting"}
          className="flex flex-wrap items-end gap-3"
          onSubmit={(e) => {
            e.preventDefault();
            void changeDate(open ? "extend" : "reopen");
          }}
        >
          <div className="min-w-48">
            <Field
              id="new-closing-date"
              label="New closing date"
              type="date"
              required
              inputClassName="h-11"
              min={lusakaDay(1)}
              max={lusakaDay(180)}
              value={date}
              onChange={(e) => setDate(e.target.value)}
              hint={open ? "A later date than now, at most 180 days ahead." : "Reopening is possible once, within 30 days of closing early."}
            />
          </div>
          <Button type="submit" className="min-h-11" disabled={busy || date === ""}>
            {open ? "Extend" : "Reopen"}
          </Button>
        </form>
      )}
      {posting.status === "closed" && posting.reopen_refusal && <p className="text-sm">{posting.reopen_refusal}</p>}

      {!removed && (
        <div className="space-y-1">
          <Button type="button" variant="outline" className="min-h-11" disabled={busy} onClick={() => void copy()}>
            Copy into a new draft
          </Button>
          <p className="text-sm text-muted-foreground">The copy keeps the content, skills and questions. Set new dates before publishing.</p>
        </div>
      )}
    </section>
  );
}
