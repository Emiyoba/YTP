"use client";

import { useState } from "react";

import { FormMessage } from "@/components/forms/form-parts";
import { Button } from "@/components/ui/button";
import { api, describeError } from "@/lib/api-client";
import type { NoticeGroup, NoticePreferences } from "@/lib/mentorship";

/**
 * "Emails about mentorship" (M7.8a, M7_8_PLAN Q3, D-189): email on or off per group. The first data comes
 * from the server page; the mentorship list keeps every notice whatever is chosen.
 */
export function MentorshipNoticePreferences({ initial }: { initial: NoticePreferences }) {
  const [saved, setSaved] = useState(initial);
  const [email, setEmail] = useState<Record<NoticeGroup, boolean>>(
    () => Object.fromEntries(initial.groups.map((g) => [g.group, g.email])) as Record<NoticeGroup, boolean>,
  );
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState<{ tone: "success" | "error"; text: string } | null>(null);
  const changed = saved.groups.some((g) => g.email !== email[g.group]);

  async function save() {
    setBusy(true);
    setMessage(null);
    try {
      const res = await api.put<{ data: NoticePreferences }>("/mentorship/notice-preferences", { email });
      setSaved(res.data);
      setEmail(Object.fromEntries(res.data.groups.map((g) => [g.group, g.email])) as Record<NoticeGroup, boolean>);
      setMessage({ tone: "success", text: "Your email choices are saved." });
    } catch (e) {
      setMessage({ tone: "error", text: describeError(e) });
    } finally {
      setBusy(false);
    }
  }

  return (
    <section aria-labelledby="mentorship-emails-heading" className="mt-8 space-y-3 rounded-xl border bg-card p-5">
      <h2 id="mentorship-emails-heading" className="font-semibold text-brand-navy">
        Emails about mentorship
      </h2>
      <p className="text-sm">Choose which mentorship notices are also emailed to you. Every notice stays in the list above.</p>
      <fieldset className="space-y-2">
        <legend className="sr-only">Email me about</legend>
        {saved.groups.map((g) => (
          <label key={g.group} className="flex min-h-11 items-center gap-3 text-sm">
            <input
              type="checkbox"
              className="size-4"
              checked={email[g.group]}
              disabled={busy}
              onChange={(e) => setEmail((prev) => ({ ...prev, [g.group]: e.target.checked }))}
            />
            {g.label}
          </label>
        ))}
      </fieldset>
      <p className="text-sm text-muted-foreground">{saved.always_emailed}</p>
      <Button type="button" className="min-h-11" disabled={busy || !changed} onClick={() => void save()}>
        Save email choices
      </Button>
      <div role="status" aria-live="polite">
        {message && <FormMessage tone={message.tone}>{message.text}</FormMessage>}
      </div>
    </section>
  );
}
