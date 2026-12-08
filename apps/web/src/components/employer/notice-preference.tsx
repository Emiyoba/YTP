"use client";

import { useState } from "react";

import { FormMessage } from "@/components/forms/form-parts";
import { Button } from "@/components/ui/button";
import { api, describeError } from "@/lib/api-client";
import type { NoticeMode, NoticePreference } from "@/lib/auth/types";

/**
 * How the signed-in member hears about new applications to this organisation (M3.10.1, D-134 T1, T2):
 * straight away (in YTP and by email; on a busy posting, one email an hour) or one summary a day.
 */
export function NoticePreferenceForm({ organisationId, initial }: { organisationId: string; initial: NoticePreference }) {
  const [mode, setMode] = useState<NoticeMode>(initial.mode);
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState<{ tone: "success" | "error"; text: string } | null>(null);
  const covers = initial.covers === "all_postings" ? "every posting of this organisation" : "the postings you created";

  async function choose(next: NoticeMode) {
    setBusy(true);
    setMessage(null);
    try {
      const res = await api.put<{ data: NoticePreference }>(`/employer/organisations/${organisationId}/notice-preference`, { mode: next });
      setMode(res.data.mode);
      setMessage({
        tone: "success",
        text: res.data.mode === "instant" ? "You will be told about each application straight away." : "You will get one summary each morning at 07:00.",
      });
    } catch (e) {
      setMessage({ tone: "error", text: describeError(e) });
    } finally {
      setBusy(false);
    }
  }

  return (
    <section aria-labelledby="notice-preference-heading" className="space-y-3 rounded-xl border bg-card p-5">
      <h2 id="notice-preference-heading" className="font-semibold text-brand-navy">
        New applications
      </h2>
      <p className="text-sm">
        {mode === "instant"
          ? `You are told straight away, in your notifications and by email, when someone applies to ${covers}. On a busy posting, further applications in the same hour come together in one email.`
          : `You get one summary each morning at 07:00 of the applications to ${covers} in the last 24 hours.`}
      </p>
      <div className="flex flex-wrap gap-2" role="group" aria-label="How to hear about new applications">
        <Button type="button" className="min-h-11" variant={mode === "instant" ? "default" : "outline"} aria-pressed={mode === "instant"} disabled={busy || mode === "instant"} onClick={() => void choose("instant")}>
          Each application
        </Button>
        <Button type="button" className="min-h-11" variant={mode === "daily" ? "default" : "outline"} aria-pressed={mode === "daily"} disabled={busy || mode === "daily"} onClick={() => void choose("daily")}>
          One summary a day
        </Button>
      </div>
      <div role="status" aria-live="polite">
        {message && <FormMessage tone={message.tone}>{message.text}</FormMessage>}
      </div>
    </section>
  );
}
