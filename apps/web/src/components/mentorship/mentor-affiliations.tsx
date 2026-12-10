"use client";

import { useState } from "react";

import { FormMessage } from "@/components/forms/form-parts";
import { Button } from "@/components/ui/button";
import { api, describeError } from "@/lib/api-client";
import { AFFILIATION_STATUS_LABEL, type MyAffiliation } from "@/lib/mentorship";

/** The mentor's organisation invitations and affiliations (M7.3, J1, J5). */
export function MentorAffiliations({ initial, limit }: { initial: MyAffiliation[]; limit: number }) {
  const [rows, setRows] = useState(initial);
  const [result, setResult] = useState<{ tone: "success" | "error"; text: string } | null>(null);
  const [pending, setPending] = useState(false);

  async function act(path: string, done: string, method: "post" | "put" = "post", body?: unknown) {
    setPending(true);
    setResult(null);
    try {
      const res = method === "post" ? await api.post<{ data: MyAffiliation[] }>(path) : await api.put<{ data: MyAffiliation[] }>(path, body);
      setRows(res.data);
      setResult({ tone: "success", text: done });
    } catch (e) {
      setResult({ tone: "error", text: describeError(e) });
    } finally {
      setPending(false);
    }
  }

  const current = rows.filter((r) => r.status === "invited" || r.status === "active");
  const past = rows.filter((r) => r.status !== "invited" && r.status !== "active");

  return (
    <section aria-labelledby="orgs-heading" className="rounded-xl border bg-card p-5 sm:p-6">
      <h2 id="orgs-heading" className="text-lg font-semibold text-brand-navy">
        Organisations
      </h2>
      <p className="mt-1 text-sm text-muted-foreground">
        Organisations can invite you to be one of their affiliated mentors. You do not join the organisation or see its work, and you can leave at any time. At most {limit}.
      </p>
      {result && (
        <div className="mt-4">
          <FormMessage tone={result.tone}>{result.text}</FormMessage>
        </div>
      )}
      {current.length === 0 ? (
        <p className="mt-4 text-sm">No invitations or affiliations.</p>
      ) : (
        <ul className="mt-4 space-y-3">
          {current.map((a) => (
            <li key={a.id}>
              <article aria-label={`Affiliation with ${a.organisation.name}`} className="space-y-3 rounded-lg border p-4 text-sm">
                <p>
                  <span className="font-medium">{a.organisation.name}</span> · {AFFILIATION_STATUS_LABEL[a.status]}
                </p>
                {a.status === "invited" && (
                  <div className="flex flex-wrap gap-3">
                    <Button type="button" className="min-h-11" disabled={pending} onClick={() => void act(`/mentorship/affiliations/${a.id}/accept`, `You are now affiliated with ${a.organisation.name}.`)}>
                      Accept invitation
                    </Button>
                    <Button type="button" variant="outline" className="min-h-11" disabled={pending} onClick={() => void act(`/mentorship/affiliations/${a.id}/decline`, "Invitation declined.")}>
                      Decline
                    </Button>
                  </div>
                )}
                {a.status === "active" && (
                  <>
                    <label className="flex items-start gap-3">
                      <input
                        type="checkbox"
                        className="mt-0.5 size-4"
                        checked={a.show_on_profile}
                        disabled={pending}
                        onChange={(e) => void act(`/mentorship/affiliations/${a.id}/show`, "Saved.", "put", { show_on_profile: e.target.checked })}
                      />
                      <span>Show {a.organisation.name} on my mentor profile</span>
                    </label>
                    <Button type="button" variant="outline" className="min-h-11" disabled={pending} onClick={() => void act(`/mentorship/affiliations/${a.id}/leave`, `You have left ${a.organisation.name}.`)}>
                      Leave {a.organisation.name}
                    </Button>
                  </>
                )}
              </article>
            </li>
          ))}
        </ul>
      )}
      {past.length > 0 && (
        <details className="mt-4 text-sm">
          <summary className="inline-flex min-h-11 cursor-pointer items-center">Earlier invitations and affiliations</summary>
          <ul className="mt-2 divide-y rounded-lg border">
            {past.map((a) => (
              <li key={a.id} className="px-4 py-2">
                {a.organisation.name} · {AFFILIATION_STATUS_LABEL[a.status]}
              </li>
            ))}
          </ul>
        </details>
      )}
    </section>
  );
}
