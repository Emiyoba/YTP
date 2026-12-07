"use client";

import Link from "next/link";
import { useState } from "react";

import { FormMessage } from "@/components/forms/form-parts";
import { Button } from "@/components/ui/button";
import { ApiError, api, describeError } from "@/lib/api-client";
import type { SavedSearch, SavedSearchList } from "@/lib/auth/types";
import { describeFilters, searchHref } from "@/lib/job-alerts";
import { formatDay } from "@/lib/organisations";

type Names = { provinces: { id: string; name: string }[]; industries: { id: string; name: string }[] };

const errorText = (e: unknown) => (e instanceof ApiError ? (Object.values(e.errors)[0]?.[0] ?? e.message) : describeError(e));

/**
 * Saved searches and job alerts (M3.9.1, D-128 J1–J4): turn alerts on or off for each search (at most
 * five), rename, open or delete a search, and choose whether alerts also come by email.
 */
export function JobAlertsManager({ initial, names }: { initial: SavedSearchList; names: Names }) {
  const [list, setList] = useState<SavedSearch[]>(initial.data);
  const [email, setEmail] = useState(initial.email_enabled);
  const [busy, setBusy] = useState(false);
  const [renaming, setRenaming] = useState<string | null>(null);
  const [draft, setDraft] = useState("");
  const [message, setMessage] = useState<{ tone: "success" | "error"; text: string } | null>(null);
  const alertsOn = list.filter((s) => s.alerts_enabled).length;

  async function run(action: () => Promise<void>, success: string) {
    setBusy(true);
    setMessage(null);
    try {
      await action();
      setMessage({ tone: "success", text: success });
    } catch (e) {
      setMessage({ tone: "error", text: errorText(e) });
    } finally {
      setBusy(false);
    }
  }

  const replace = (s: SavedSearch) => setList((all) => all.map((x) => (x.id === s.id ? s : x)));

  return (
    <div className="space-y-6">
      <div role="status" aria-live="polite" aria-label="Job alert messages">
        {message && <FormMessage tone={message.tone}>{message.text}</FormMessage>}
      </div>

      <section aria-labelledby="email-heading" className="space-y-2 rounded-xl border bg-card p-5">
        <h2 id="email-heading" className="font-semibold text-brand-navy">
          Email
        </h2>
        <p className="text-sm">
          {email
            ? "Job alerts come once a day in your notifications and by email."
            : "Job alerts come once a day in your notifications only. Emails are off."}
        </p>
        <Button
          type="button"
          variant="outline"
          className="min-h-11"
          disabled={busy}
          onClick={() =>
            void run(async () => {
              const res = await api.put<{ email_enabled: boolean }>("/me/job-alerts/email", { enabled: !email });
              setEmail(res.email_enabled);
            }, email ? "Job alert emails are off." : "Job alert emails are on.")
          }
        >
          {email ? "Turn job alert emails off" : "Turn job alert emails on"}
        </Button>
      </section>

      <section aria-labelledby="searches-heading" className="space-y-3">
        <h2 id="searches-heading" className="text-lg font-semibold text-brand-navy">
          Saved searches
        </h2>
        <p className="text-sm text-muted-foreground">
          {list.length} of {initial.limits.saved} saved; alerts on for {alertsOn} of at most {initial.limits.alerts}. You are never alerted twice about the
          same opportunity, or about one you saved or applied for.
        </p>
        {list.length === 0 ? (
          <div className="rounded-xl border border-dashed p-6 text-center">
            <p className="font-medium">No saved searches yet</p>
            <p className="mt-1 text-sm text-muted-foreground">
              Search{" "}
              <Link href="/opportunities" className="text-primary underline underline-offset-2">
                opportunities
              </Link>
              , then choose Save this search.
            </p>
          </div>
        ) : (
          <ul className="space-y-3" aria-label="Saved searches">
            {list.map((s) => (
              <li key={s.id} className="space-y-3 rounded-xl border bg-card p-5">
                {renaming === s.id ? (
                  <form
                    aria-label={`Rename ${s.name}`}
                    className="flex flex-wrap items-end gap-2"
                    onSubmit={(e) => {
                      e.preventDefault();
                      void run(async () => {
                        const res = await api.patch<{ data: SavedSearch }>(`/me/saved-searches/${s.id}`, { name: draft });
                        replace(res.data);
                        setRenaming(null);
                      }, "Renamed.");
                    }}
                  >
                    <div className="min-w-0 flex-1 space-y-1.5">
                      <label htmlFor={`rename-${s.id}`} className="text-sm font-medium">
                        New name
                      </label>
                      <input
                        id={`rename-${s.id}`}
                        required
                        maxLength={80}
                        value={draft}
                        onChange={(e) => setDraft(e.target.value)}
                        className="min-h-11 w-full rounded-md border bg-background px-3 text-sm"
                      />
                    </div>
                    <Button type="submit" className="min-h-11" disabled={busy || draft.trim() === ""}>
                      Save name
                    </Button>
                    <Button type="button" variant="outline" className="min-h-11" onClick={() => setRenaming(null)}>
                      Cancel
                    </Button>
                  </form>
                ) : (
                  <div>
                    <h3 className="font-medium break-words text-brand-navy">{s.name}</h3>
                    <p className="text-sm text-muted-foreground">{describeFilters(s.filters, names)}</p>
                    <p className="text-sm">
                      {s.alerts_enabled
                        ? `Alerts on${s.alerts_since ? ` since ${formatDay(s.alerts_since)}` : ""}${s.last_alerted_at ? `; last checked ${formatDay(s.last_alerted_at)}` : ""}.`
                        : "Alerts off."}
                    </p>
                  </div>
                )}
                <div className="flex flex-wrap gap-2">
                  <Link href={searchHref(s.filters)} aria-label={`Open search ${s.name}`} className="inline-flex min-h-11 items-center rounded-md border px-4 text-sm font-medium hover:bg-secondary">
                    Open search
                  </Link>
                  <Button
                    type="button"
                    variant={s.alerts_enabled ? "outline" : "default"}
                    className="min-h-11"
                    disabled={busy}
                    aria-pressed={s.alerts_enabled}
                    aria-label={`${s.alerts_enabled ? "Turn alerts off" : "Turn alerts on"} for ${s.name}`}
                    onClick={() =>
                      void run(async () => {
                        const res = await api.patch<{ data: SavedSearch }>(`/me/saved-searches/${s.id}`, { alerts_enabled: !s.alerts_enabled });
                        replace(res.data);
                      }, s.alerts_enabled ? "Alerts turned off." : "Alerts turned on. New matches will come once a day.")
                    }
                  >
                    {s.alerts_enabled ? "Turn alerts off" : "Turn alerts on"}
                  </Button>
                  <Button
                    type="button"
                    variant="outline"
                    className="min-h-11"
                    aria-label={`Rename ${s.name}`}
                    disabled={busy}
                    onClick={() => {
                      setRenaming(s.id);
                      setDraft(s.name);
                    }}
                  >
                    Rename
                  </Button>
                  <Button
                    type="button"
                    variant="outline"
                    className="min-h-11 text-red-800"
                    disabled={busy}
                    aria-label={`Delete ${s.name}`}
                    onClick={() =>
                      void run(async () => {
                        await api.delete(`/me/saved-searches/${s.id}`);
                        setList((all) => all.filter((x) => x.id !== s.id));
                      }, "Saved search deleted.")
                    }
                  >
                    Delete
                  </Button>
                </div>
              </li>
            ))}
          </ul>
        )}
      </section>
    </div>
  );
}
