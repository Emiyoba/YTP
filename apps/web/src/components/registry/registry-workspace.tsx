"use client";

import { useState } from "react";

import { FormMessage } from "@/components/forms/form-parts";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { ApiError, api, describeError } from "@/lib/api-client";
import type { RegistryProfileView, RegistrySearchResult } from "@/lib/auth/types";
import { REASON_CATEGORIES } from "@/lib/registry";

const SECTION_LABELS: Record<string, string> = {
  experience: "Experience",
  education: "Education",
  certifications: "Certifications",
  skills: "Skills",
  languages: "Languages",
  projects: "Projects",
  links: "Links",
};

const PRIMARY_FIELDS = ["title", "qualification", "name", "label"] as const;

function itemText(item: Record<string, string | boolean | null>): { title: string; detail: string } {
  const title = PRIMARY_FIELDS.map((k) => item[k]).find((v) => typeof v === "string" && v !== "") as string | undefined;
  const detail = ["organisation", "institution", "issuer", "proficiency", "level", "type", "url"]
    .map((k) => item[k])
    .filter((v): v is string => typeof v === "string" && v !== "")
    .join(" · ");
  return { title: title ?? "—", detail };
}

/**
 * The registry for staff (M2 Stage 8.5, D-098). Every search, profile view and document view sends the
 * reason given here and is recorded; the young person sees the role, time and reason. Registry staff
 * see only what others may see (moderated wording hidden); never CVs, referees or consent records.
 */
export function RegistryWorkspace({
  canOpenDocuments,
  open = (url) => window.location.assign(url),
}: {
  canOpenDocuments: boolean;
  open?: (url: string) => void;
}) {
  const [category, setCategory] = useState("");
  const [reason, setReason] = useState("");
  const [query, setQuery] = useState("");
  const [results, setResults] = useState<RegistrySearchResult[] | null>(null);
  const [profile, setProfile] = useState<RegistryProfileView | null>(null);
  const [errors, setErrors] = useState<Record<string, string | undefined>>({});
  const [message, setMessage] = useState<{ tone: "error" | "success" | "info"; text: string } | null>(null);
  const [busy, setBusy] = useState(false);

  const reasonBody = { reason_category: category, reason };

  async function run<T>(action: () => Promise<T>): Promise<T | null> {
    setBusy(true);
    setErrors({});
    setMessage(null);
    try {
      return await action();
    } catch (e) {
      if (e instanceof ApiError && e.status === 422) {
        setErrors({ reason_category: e.field("reason_category"), reason: e.field("reason"), query: e.field("query") });
      } else if (e instanceof ApiError && e.status === 403) {
        setMessage({ tone: "error", text: "Your role does not allow this. The attempt has been recorded." });
      } else {
        setMessage({ tone: "error", text: describeError(e) });
      }
      return null;
    } finally {
      setBusy(false);
    }
  }

  async function search() {
    const res = await run(() => api.post<{ data: RegistrySearchResult[] }>("/admin/registry/search", { query, ...reasonBody }));
    if (res) {
      setResults(res.data);
      setProfile(null);
    }
  }

  async function openProfile(id: string) {
    const res = await run(() => api.post<{ data: RegistryProfileView }>(`/admin/registry/${id}/profile-access`, reasonBody));
    if (res) setProfile(res.data);
  }

  async function openDocument(userId: string, documentId: string) {
    const res = await run(() => api.post<{ data: { url: string } }>(`/admin/registry/${userId}/documents/${documentId}/access`, reasonBody));
    if (res) {
      setMessage({ tone: "success", text: "The document is downloading. The link works for 5 minutes, for you only." });
      open(res.data.url);
    }
  }

  return (
    <div className="space-y-6">
      <section aria-labelledby="reason-heading" className="space-y-4 rounded-xl border bg-card p-5">
        <div>
          <h2 id="reason-heading" className="font-semibold text-brand-navy">
            Reason for access
          </h2>
          <p className="mt-1 text-sm text-muted-foreground">
            Required for every search, profile and document you open. It is recorded each time, and the young person can see it with your role.
          </p>
        </div>
        <div className="space-y-1.5">
          <Label htmlFor="reason-category">Category</Label>
          <select
            id="reason-category"
            value={category}
            onChange={(e) => setCategory(e.target.value)}
            aria-invalid={errors.reason_category ? true : undefined}
            aria-describedby={errors.reason_category ? "reason-category-error" : undefined}
            className="h-11 w-full rounded-md border bg-background px-2 text-sm sm:max-w-sm"
          >
            <option value="">Choose a category</option>
            {REASON_CATEGORIES.map((c) => (
              <option key={c.value} value={c.value}>
                {c.label}
              </option>
            ))}
          </select>
          {errors.reason_category && (
            <p id="reason-category-error" className="text-sm text-destructive">
              {errors.reason_category}
            </p>
          )}
        </div>
        <div className="space-y-1.5">
          <Label htmlFor="reason-text">Reason</Label>
          <textarea
            id="reason-text"
            value={reason}
            maxLength={500}
            rows={2}
            onChange={(e) => setReason(e.target.value)}
            aria-invalid={errors.reason ? true : undefined}
            aria-describedby={["reason-text-hint", errors.reason ? "reason-text-error" : ""].filter(Boolean).join(" ")}
            className="w-full rounded-md border bg-background px-3 py-2 text-sm"
          />
          <p id="reason-text-hint" className="text-xs text-muted-foreground">
            10 to 500 characters. Do not include personal details that are not needed.
          </p>
          {errors.reason && (
            <p id="reason-text-error" className="text-sm text-destructive">
              {errors.reason}
            </p>
          )}
        </div>
      </section>

      <form
        role="search"
        aria-label="Search the registry"
        className="grid gap-3 rounded-xl border bg-card p-5 sm:grid-cols-[1fr_auto] sm:items-end"
        onSubmit={(e) => {
          e.preventDefault();
          void search();
        }}
      >
        <div className="space-y-1.5">
          <Label htmlFor="registry-query">Name or exact email address</Label>
          <Input
            id="registry-query"
            value={query}
            maxLength={100}
            onChange={(e) => setQuery(e.target.value)}
            aria-invalid={errors.query ? true : undefined}
            aria-describedby={errors.query ? "registry-query-error" : undefined}
            className="h-11"
          />
          {errors.query && (
            <p id="registry-query-error" className="text-sm text-destructive">
              {errors.query}
            </p>
          )}
        </div>
        <Button type="submit" className="min-h-11" disabled={busy}>
          {busy ? "Working…" : "Search"}
        </Button>
      </form>

      <div role="status" aria-live="polite" aria-label="Registry status">
        {message && <FormMessage tone={message.tone}>{message.text}</FormMessage>}
      </div>

      {results && !profile && (
        <section aria-labelledby="results-heading">
          <h2 id="results-heading" className="mb-3 font-semibold text-brand-navy">
            Results ({results.length})
          </h2>
          {results.length === 0 ? (
            <p className="text-sm text-muted-foreground">No young people match this search.</p>
          ) : (
            <ul className="space-y-2" aria-label="Search results">
              {results.map((r) => (
                <li key={r.id} className="flex flex-wrap items-center justify-between gap-3 rounded-xl border bg-card p-4">
                  <div>
                    <p className="font-medium">{r.name}</p>
                    <p className="text-sm text-muted-foreground">
                      {[r.province, `Joined ${r.joined}`].filter(Boolean).join(" · ")}
                    </p>
                  </div>
                  <Button type="button" variant="outline" className="min-h-11" disabled={busy} onClick={() => openProfile(r.id)} aria-label={`Open profile of ${r.name}`}>
                    Open profile
                  </Button>
                </li>
              ))}
            </ul>
          )}
        </section>
      )}

      {profile && (
        <article aria-labelledby="registry-profile-heading" className="space-y-4 rounded-xl border bg-card p-5">
          <div className="flex flex-wrap items-start justify-between gap-3">
            <div>
              <h2 id="registry-profile-heading" className="text-lg font-semibold text-brand-navy">
                {profile.name}
              </h2>
              <p className="text-sm text-muted-foreground">
                {[profile.profile?.headline, profile.profile?.province, `Joined ${profile.joined}`, profile.account_status !== "active" ? `Account ${profile.account_status}` : null]
                  .filter(Boolean)
                  .join(" · ")}
              </p>
            </div>
            <Button type="button" variant="outline" className="min-h-11" onClick={() => setProfile(null)}>
              Back to results
            </Button>
          </div>
          {profile.profile?.bio && <p className="whitespace-pre-line text-sm">{profile.profile.bio}</p>}
          {Object.entries(profile.sections)
            .filter(([, items]) => items.length > 0)
            .map(([key, items]) => (
              <section key={key} aria-label={SECTION_LABELS[key] ?? key}>
                <h3 className="font-semibold">{SECTION_LABELS[key] ?? key}</h3>
                <ul className="mt-1 space-y-1 text-sm">
                  {items.map((item, i) => {
                    const t = itemText(item);
                    return (
                      <li key={`${key}-${String(item.id ?? i)}`} className="break-words">
                        <span className="font-medium">{t.title}</span>
                        {t.detail && <span className="text-muted-foreground"> — {t.detail}</span>}
                      </li>
                    );
                  })}
                </ul>
              </section>
            ))}
          {canOpenDocuments && (
            <section aria-label="Supporting documents">
              <h3 className="font-semibold">Supporting documents</h3>
              {(profile.documents ?? []).length === 0 ? (
                <p className="text-sm text-muted-foreground">No checked documents.</p>
              ) : (
                <ul className="mt-1 space-y-2">
                  {(profile.documents ?? []).map((d) => (
                    <li key={d.id} className="flex flex-wrap items-center justify-between gap-3 text-sm">
                      <span className="break-all">{d.name}</span>
                      <Button type="button" variant="outline" className="min-h-11" disabled={busy} onClick={() => openDocument(profile.user_id, d.id)} aria-label={`Open document ${d.name}`}>
                        Open document
                      </Button>
                    </li>
                  ))}
                </ul>
              )}
            </section>
          )}
        </article>
      )}
    </div>
  );
}
