"use client";

import Link from "next/link";
import { useState } from "react";

import { Field, FormMessage } from "@/components/forms/form-parts";
import { Button } from "@/components/ui/button";
import { ApiError, api, describeError } from "@/lib/api-client";
import type { SavedSearchFilters } from "@/lib/auth/types";

/**
 * "Save this search" on the public opportunities page (M3.9.1, D-128 J2): a name, and whether to get a
 * daily alert of new matches. Alerts are off unless the person ticks the box.
 */
export function SaveSearchForm({ filters, defaultName }: { filters: SavedSearchFilters; defaultName: string }) {
  const [open, setOpen] = useState(false);
  const [name, setName] = useState(defaultName);
  const [alerts, setAlerts] = useState(false);
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState<{ tone: "success" | "error"; text: string } | null>(null);

  async function save() {
    setBusy(true);
    setMessage(null);
    try {
      await api.post("/me/saved-searches", { name, filters, alerts_enabled: alerts });
      setMessage({ tone: "success", text: alerts ? "Search saved. You will hear about new matches straight away, or once a day if you chose that in Job alerts." : "Search saved." });
      setOpen(false);
    } catch (e) {
      setMessage({ tone: "error", text: e instanceof ApiError ? (Object.values(e.errors)[0]?.[0] ?? e.message) : describeError(e) });
    } finally {
      setBusy(false);
    }
  }

  return (
    <div className="space-y-2 rounded-xl border bg-card p-4">
      {!open ? (
        <Button type="button" variant="outline" className="min-h-11 w-full" onClick={() => setOpen(true)}>
          Save this search
        </Button>
      ) : (
        <form
          aria-label="Save the current search"
          className="space-y-3"
          onSubmit={(e) => {
            e.preventDefault();
            void save();
          }}
        >
          <Field id="saved-search-name" label="Name" required maxLength={80} inputClassName="h-11" value={name} onChange={(e) => setName(e.target.value)} />
          <div className="flex items-start gap-3">
            <input id="saved-search-alerts" type="checkbox" checked={alerts} onChange={(e) => setAlerts(e.target.checked)} className="mt-1 size-5" />
            <label htmlFor="saved-search-alerts" className="text-sm leading-snug">
              Send me new matches (in my notifications, and by email unless I turn it off)
            </label>
          </div>
          <div className="flex flex-wrap gap-2">
            <Button type="submit" className="min-h-11" disabled={busy || name.trim() === ""}>
              Save
            </Button>
            <Button type="button" variant="outline" className="min-h-11" onClick={() => setOpen(false)}>
              Cancel
            </Button>
          </div>
        </form>
      )}
      <div role="status" aria-live="polite">
        {message && (
          <FormMessage tone={message.tone}>
            {message.text}{" "}
            {message.tone === "success" && (
              <Link href="/app/talent/jobs/alerts" className="underline underline-offset-2">
                Manage job alerts
              </Link>
            )}
          </FormMessage>
        )}
      </div>
    </div>
  );
}
