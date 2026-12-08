"use client";

import Link from "next/link";
import { useState } from "react";

import { FormMessage } from "@/components/forms/form-parts";
import { Button } from "@/components/ui/button";
import { ApiError, api, describeError } from "@/lib/api-client";
import type { JobAlertSettings, SavedSearch, SavedSearchList } from "@/lib/auth/types";
import { describeFilters, searchHref } from "@/lib/job-alerts";
import { formatDay } from "@/lib/organisations";

type Names = { provinces: { id: string; name: string }[]; industries: { id: string; name: string }[] };

const errorText = (e: unknown) => (e instanceof ApiError ? (Object.values(e.errors)[0]?.[0] ?? e.message) : describeError(e));

/**
 * Saved searches and job alerts (M3.9.1, D-128 J1–J4): turn alerts on or off for each search (at most
 * five), rename, open or delete a search. M3.10 (D-134): straight away or once a day, job alert emails,
 * and recommendations from the Talent Profile in YTP and by email.
 */
export function JobAlertsManager({ initial, names }: { initial: SavedSearchList; names: Names }) {
  const [list, setList] = useState<SavedSearch[]>(initial.data);
  const [settings, setSettings] = useState<JobAlertSettings>(initial.preferences);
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

      <AlertSettings
        settings={settings}
        emailsPerDay={initial.limits.emails_per_day}
        busy={busy}
        onChange={(changes, success) =>
          void run(async () => {
            const res = await api.put<{ preferences: JobAlertSettings }>("/me/job-alerts/preferences", changes);
            setSettings(res.preferences);
          }, success)
        }
      />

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
                      }, s.alerts_enabled ? "Alerts turned off." : settings.frequency === "instant" ? "Alerts turned on. You will hear about new matches straight away." : "Alerts turned on. New matches will come once a day.")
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

type SettingsChange = Partial<JobAlertSettings>;

/**
 * How the young person hears about opportunities (M3.10, D-134 T3, T4, T6): straight away or once a
 * day; job alert emails; recommendations from the Talent Profile, and their emails. Each choice is a
 * button that says what it will do (44 px), with the current state in text.
 */
export function AlertSettings({
  settings,
  emailsPerDay,
  busy,
  onChange,
}: {
  settings: JobAlertSettings;
  emailsPerDay: number;
  busy: boolean;
  onChange: (changes: SettingsChange, success: string) => void;
}) {
  const instant = settings.frequency === "instant";
  return (
    <section aria-labelledby="settings-heading" className="space-y-5 rounded-xl border bg-card p-5">
      <h2 id="settings-heading" className="font-semibold text-brand-navy">
        How you hear about opportunities
      </h2>

      <div className="space-y-2">
        <h3 className="text-sm font-medium">When</h3>
        <p className="text-sm">
          {instant
            ? "Straight away: as soon as a matching opportunity is published, so you can be among the first to apply."
            : "Once a day: one summary each morning at 07:30."}
        </p>
        <div className="flex flex-wrap gap-2" role="group" aria-label="When to hear about opportunities">
          <Button
            type="button"
            variant={instant ? "default" : "outline"}
            className="min-h-11"
            aria-pressed={instant}
            disabled={busy || instant}
            onClick={() => onChange({ frequency: "instant" }, "You will hear about new opportunities straight away.")}
          >
            Straight away
          </Button>
          <Button
            type="button"
            variant={instant ? "outline" : "default"}
            className="min-h-11"
            aria-pressed={!instant}
            disabled={busy || !instant}
            onClick={() => onChange({ frequency: "daily" }, "You will get one summary each morning.")}
          >
            Once a day
          </Button>
        </div>
        {instant && <p className="text-xs text-muted-foreground">At most {emailsPerDay} emails a day; any more are shown in YTP at once and emailed together the next morning.</p>}
      </div>

      <div className="space-y-2">
        <h3 className="text-sm font-medium">Job alert emails</h3>
        <p className="text-sm">
          {settings.email_enabled ? "On: alerts for your saved searches come in your notifications and by email." : "Off: alerts come in your notifications on YTP only."}
        </p>
        <Button
          type="button"
          variant="outline"
          className="min-h-11"
          disabled={busy}
          onClick={() =>
            onChange({ email_enabled: !settings.email_enabled }, settings.email_enabled ? "Job alert emails are off." : "Job alert emails are on.")
          }
        >
          {settings.email_enabled ? "Turn job alert emails off" : "Turn job alert emails on"}
        </Button>
      </div>

      <div className="space-y-2">
        <h3 className="text-sm font-medium">Recommended for you</h3>
        <p className="text-sm">
          {settings.recommendations_enabled
            ? "On: YTP suggests opportunities that match your Talent Profile (the work you are open to, your province, your skills and career interests). Only you see them."
            : "Off: YTP does not suggest opportunities from your Talent Profile."}
        </p>
        <div className="flex flex-wrap gap-2">
          <Button
            type="button"
            variant="outline"
            className="min-h-11"
            disabled={busy}
            onClick={() =>
              onChange(
                { recommendations_enabled: !settings.recommendations_enabled },
                settings.recommendations_enabled ? "Recommendations are off." : "Recommendations are on.",
              )
            }
          >
            {settings.recommendations_enabled ? "Turn recommendations off" : "Turn recommendations on"}
          </Button>
          {settings.recommendations_enabled && (
            <Button
              type="button"
              variant={settings.recommendations_email ? "outline" : "default"}
              className="min-h-11"
              disabled={busy}
              onClick={() =>
                onChange(
                  { recommendations_email: !settings.recommendations_email },
                  settings.recommendations_email ? "Recommendation emails are off." : "Recommendation emails are on.",
                )
              }
            >
              {settings.recommendations_email ? "Stop emailing recommendations" : "Email me recommendations"}
            </Button>
          )}
        </div>
        {settings.recommendations_enabled && (
          <p className="text-xs text-muted-foreground">
            {settings.recommendations_email ? "Recommendations also come by email." : "Recommendations come in your notifications on YTP only, until you ask for emails."}
          </p>
        )}
      </div>
    </section>
  );
}
