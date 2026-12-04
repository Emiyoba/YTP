"use client";

import { useRouter } from "next/navigation";
import { useState } from "react";

import { FormMessage } from "@/components/forms/form-parts";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { ApiError, api, describeError } from "@/lib/api-client";
import type { ConsentEntry, PrivacyState } from "@/lib/auth/types";

function formatDate(iso: string): string {
  return new Intl.DateTimeFormat("en-GB", { dateStyle: "medium", timeStyle: "short", timeZone: "Africa/Lusaka" }).format(new Date(iso));
}

/**
 * Privacy (D-040): the only place visibility changes. Makes the difference
 * explicit between the recorded choice and what employers can actually see.
 */
export function PrivacySettings({ state, history }: { state: PrivacyState; history: ConsentEntry[] }) {
  const router = useRouter();
  const [agreed, setAgreed] = useState(false);
  const [pending, setPending] = useState(false);
  const [message, setMessage] = useState<{ tone: "success" | "error"; text: string } | null>(null);
  const discoverable = state.visibility === "discoverable";
  // M3.7: an agreement to an older statement version no longer counts; ask again.
  const outdated = discoverable && !state.consent.current_policy_accepted;

  async function change(visibility: "private" | "discoverable") {
    setPending(true);
    setMessage(null);
    try {
      await api.put("/me/privacy", {
        visibility,
        consent: visibility === "discoverable" ? { policy_version: state.policy.version, agreed } : undefined,
      });
      setMessage({
        tone: "success",
        text: visibility === "discoverable" ? "Your agreement has been recorded." : "Your profile is private. Your withdrawal has been recorded.",
      });
      setAgreed(false);
      router.refresh();
    } catch (e) {
      const first = e instanceof ApiError ? Object.values(e.errors)[0]?.[0] : undefined;
      setMessage({ tone: "error", text: first ?? describeError(e) });
    } finally {
      setPending(false);
    }
  }

  return (
    <div className="space-y-6">
      {message && <FormMessage tone={message.tone}>{message.text}</FormMessage>}

      <section aria-labelledby="status-heading" className="rounded-xl border bg-card p-5">
        <h2 id="status-heading" className="font-semibold text-brand-navy">
          Current status
        </h2>
        <dl className="mt-3 grid gap-3 text-sm sm:grid-cols-[14rem_1fr]">
          <dt className="text-muted-foreground">Your choice</dt>
          <dd>
            {discoverable ? (
              <Badge variant="outline">Agreed to employer discovery</Badge>
            ) : (
              <Badge variant="outline">Private</Badge>
            )}
          </dd>
          <dt className="text-muted-foreground">What employers can see today</dt>
          <dd>
            {state.findable ? (
              <>
                <strong>Your profile.</strong> People working for verified organisations on YTP can find and open it, and invite you to apply. You see each organisation that opens it below.
              </>
            ) : outdated ? (
              <>
                <strong>Nothing.</strong> The statement has changed since you agreed. Employers cannot find you until you agree to the current version below.
              </>
            ) : (
              <>
                <strong>Nothing.</strong> Your profile is private.
              </>
            )}
          </dd>
          <dt className="text-muted-foreground">Your CVs, documents and referees</dt>
          <dd>Never shared by this choice. They are shared with an organisation only if you apply to one of its opportunities.</dd>
        </dl>
        {!state.has_profile && (
          <p className="mt-4 text-sm">
            Save your{" "}
            <a href="/app/talent/profile/personal" className="text-primary underline underline-offset-2">
              personal profile
            </a>{" "}
            first. Completing your profile never requires making it discoverable.
          </p>
        )}
      </section>

      <section aria-labelledby="policy-heading" className="rounded-xl border bg-card p-5">
        <h2 id="policy-heading" className="font-semibold text-brand-navy">
          {state.policy.title}
        </h2>
        <p className="text-xs text-muted-foreground">Statement version {state.policy.version}</p>
        <div className="mt-3 space-y-3 text-sm">
          {state.policy.text.split("\n\n").map((p) => (
            <p key={p}>{p}</p>
          ))}
        </div>

        {discoverable && !outdated ? (
          <div className="mt-5 space-y-2">
            <p className="text-sm">You agreed on {state.consent.granted_at ? formatDate(state.consent.granted_at) : "an earlier date"}.</p>
            <Button type="button" variant="outline" disabled={pending} onClick={() => change("private")}>
              Withdraw and make my profile private
            </Button>
          </div>
        ) : (
          <div className="mt-5 space-y-3">
            {outdated && (
              <FormMessage tone="error">
                You agreed to statement version {state.consent.policy_version ?? "an earlier version"}. That agreement no longer applies: read the current version and agree again if you want employers to find you.
              </FormMessage>
            )}
            <label className="flex items-start gap-3 text-sm">
              <input
                type="checkbox"
                checked={agreed}
                onChange={(e) => setAgreed(e.target.checked)}
                disabled={!state.has_profile}
                className="mt-0.5 size-4 accent-primary"
              />
              I have read this statement and I agree that people working for verified organisations on YTP may find and open my profile and invite me to apply.
            </label>
            <div className="flex flex-wrap gap-2">
              <Button type="button" disabled={!agreed || pending || !state.has_profile} onClick={() => change("discoverable")}>
                Record my agreement
              </Button>
              {outdated && (
                <Button type="button" variant="outline" disabled={pending} onClick={() => change("private")}>
                  Make my profile private instead
                </Button>
              )}
            </div>
          </div>
        )}
      </section>

      <section aria-labelledby="history-heading" className="rounded-xl border bg-card p-5">
        <h2 id="history-heading" className="font-semibold text-brand-navy">
          Your consent history
        </h2>
        <p className="mt-1 text-sm text-muted-foreground">Only you can see this list.</p>
        {history.length === 0 ? (
          <p className="mt-3 text-sm">No choices recorded yet.</p>
        ) : (
          <ul className="mt-3 divide-y rounded-lg border text-sm">
            {history.map((h) => (
              <li key={h.id} className="flex flex-wrap justify-between gap-2 px-4 py-2">
                <span>{h.action === "granted" ? "Agreed to employer discovery" : "Withdrew agreement"}</span>
                <span className="text-muted-foreground">
                  {formatDate(h.created_at)} · statement version {h.policy_version}
                </span>
              </li>
            ))}
          </ul>
        )}
      </section>
    </div>
  );
}
