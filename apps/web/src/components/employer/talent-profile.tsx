"use client";

import Link from "next/link";
import { useEffect, useRef, useState, type FormEvent } from "react";

import { ProfileSnapshotView } from "@/components/applications/profile-snapshot";
import { FormMessage } from "@/components/forms/form-parts";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Label } from "@/components/ui/label";
import { ApiError, api, describeError } from "@/lib/api-client";
import type { TalentProfileOpened } from "@/lib/auth/types";
import { lastDay } from "@/lib/entitlements";
import { formatDay } from "@/lib/organisations";
import { AVAILABILITY_LABEL, CATEGORY_LABEL, INVITATION_STATUS, SELF_DECLARED } from "@/lib/talent-discovery";

function errorText(e: unknown): string {
  return e instanceof ApiError ? (Object.values(e.errors)[0]?.[0] ?? e.message) : describeError(e);
}

/**
 * A consented profile as members of a verified organisation see it (M3.7): third-party content only,
 * self-declared, no contact details. Opening it is recorded once per visit and shown to the young
 * person (organisation and date). Contact goes through an invitation to apply.
 */
export function TalentProfilePanel({ organisationId, profileId }: { organisationId: string; profileId: string }) {
  const base = `/employer/organisations/${organisationId}/talent/${profileId}`;
  const [data, setData] = useState<TalentProfileOpened | null>(null);
  const [failure, setFailure] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState<{ tone: "success" | "error"; text: string } | null>(null);
  // One recorded opening per visit (development mode runs effects twice).
  const opened = useRef(false);

  useEffect(() => {
    if (opened.current) return;
    opened.current = true;
    api
      .post<{ data: TalentProfileOpened }>(`${base}/open`)
      .then((res) => setData(res.data))
      .catch((e) =>
        setFailure(e instanceof ApiError && e.status === 404 ? "This profile is not available. The person may have made it private." : errorText(e)),
      );
  }, [base]);

  async function invite(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = event.currentTarget;
    const values = new FormData(form);
    setBusy(true);
    setMessage(null);
    try {
      const res = await api.post<{ data: { message: string; invitations_left_today: number; invitation_allowance?: TalentProfileOpened["invitation_allowance"] } }>(`${base}/invitations`, {
        posting_id: values.get("posting_id"),
        message: values.get("message") || null,
      });
      const posting = data?.postings.find((p) => p.id === values.get("posting_id"));
      setData((d) =>
        d && posting
          ? {
              ...d,
              invitations_left_today: res.data.invitations_left_today,
              invitation_allowance: res.data.invitation_allowance ?? d.invitation_allowance,
              invitations: [{ id: crypto.randomUUID(), posting_id: posting.id, posting_title: posting.title, status: "sent", created_at: new Date().toISOString() }, ...d.invitations],
            }
          : d,
      );
      setMessage({ tone: "success", text: res.data.message });
      form.reset();
    } catch (e) {
      setMessage({ tone: "error", text: errorText(e) });
    } finally {
      setBusy(false);
    }
  }

  if (failure) return <FormMessage tone="error">{failure}</FormMessage>;
  if (!data) return <p className="text-sm text-muted-foreground">Opening the profile…</p>;

  const p = data.profile;
  const invited = new Set(data.invitations.map((i) => i.posting_id));
  const available = data.postings.filter((posting) => !invited.has(posting.id));

  return (
    <div className="space-y-6">
      <section aria-labelledby="profile-heading" className="space-y-3 rounded-xl border bg-card p-5">
        <h2 id="profile-heading" className="sr-only">
          Profile
        </h2>
        <ProfileSnapshotView
          snapshot={{ name: p.name, profile: { category: p.category, headline: p.headline, bio: p.bio, province: p.province, town: p.town, availability: p.availability }, sections: data.sections }}
          showContact={false}
          notice={SELF_DECLARED}
        />
        <dl className="grid gap-2 text-sm sm:grid-cols-[12rem_1fr]">
          {p.category && (
            <>
              <dt className="text-muted-foreground">Stage</dt>
              <dd>{CATEGORY_LABEL[p.category] ?? p.category}</dd>
            </>
          )}
          {p.availability && (
            <>
              <dt className="text-muted-foreground">Availability</dt>
              <dd>
                {AVAILABILITY_LABEL[p.availability] ?? p.availability}
                {p.availability_note && <span className="text-muted-foreground"> · {p.availability_note}</span>}
              </dd>
            </>
          )}
          {p.career_interests.length > 0 && (
            <>
              <dt className="text-muted-foreground">Career interests</dt>
              <dd>{p.career_interests.join(", ")}</dd>
            </>
          )}
          {p.industries.length > 0 && (
            <>
              <dt className="text-muted-foreground">Preferred industries</dt>
              <dd>{p.industries.join(", ")}</dd>
            </>
          )}
        </dl>
      </section>

      <section aria-labelledby="invite-heading" className="space-y-3 rounded-xl border bg-card p-5">
        <h2 id="invite-heading" className="font-semibold text-brand-navy">
          Invite to apply
        </h2>
        <p className="text-sm text-muted-foreground">
          The person sees your organisation, the opportunity and your message, and decides whether to apply. Nothing more is shared unless they apply. Your organisation can send {data.invitations_left_today} more{" "}
          {data.invitations_left_today === 1 ? "invitation" : "invitations"} in the next 24 hours.
        </p>
        <div role="status" aria-live="polite">
          {message && <FormMessage tone={message.tone}>{message.text}</FormMessage>}
        </div>
        {data.invitations.length > 0 && (
          <ul className="divide-y rounded-lg border text-sm" aria-label="Invitations sent to this person">
            {data.invitations.map((i) => (
              <li key={i.id} className="flex flex-wrap items-center justify-between gap-2 px-4 py-2">
                <span className="break-words">
                  {i.posting_title} <span className="text-muted-foreground">· sent {formatDay(i.created_at)}</span>
                </span>
                <Badge variant="outline">{INVITATION_STATUS[i.status]}</Badge>
              </li>
            ))}
          </ul>
        )}
        {available.length === 0 ? (
          <p className="text-sm">
            {data.postings.length === 0
              ? "You have no open, published opportunity to invite people to. Recruiters can invite to opportunities they created."
              : "You have invited this person to all your open opportunities."}
          </p>
        ) : data.invitations_left_today === 0 ? (
          <div className="space-y-2 text-sm">
            <p>
              {data.invitation_allowance?.ended_recently
                ? `Your higher limit ended on ${lastDay(data.invitation_allowance.ended_recently.ended_at)}. Your organisation is back to ${data.invitation_allowance.value} invitations in any 24 hours and has sent them all. Try again later.`
                : `Your organisation has sent ${data.invitation_allowance?.value ?? 20} invitations in the last 24 hours. Try again later.`}
            </p>
            {data.invitation_allowance && (
              <Link href={data.invitation_allowance.allowances_path} className="inline-flex min-h-11 items-center text-primary underline underline-offset-2">
                Ask YTP for a higher limit
              </Link>
            )}
          </div>
        ) : (
          <form aria-label={`Invitation for ${p.name}`} onSubmit={invite} className="space-y-3">
            <div className="space-y-1.5">
              <Label htmlFor="invite-posting">Opportunity</Label>
              <select id="invite-posting" name="posting_id" required className="min-h-11 w-full rounded-md border bg-background px-2 text-sm">
                {available.map((posting) => (
                  <option key={posting.id} value={posting.id}>
                    {posting.title}
                  </option>
                ))}
              </select>
            </div>
            <div className="space-y-1.5">
              <Label htmlFor="invite-message">Message (optional)</Label>
              <textarea id="invite-message" name="message" maxLength={1000} rows={3} className="w-full rounded-md border bg-background p-2 text-sm" />
              <p className="text-xs text-muted-foreground">Plain text. Never ask for money or personal documents.</p>
            </div>
            <Button type="submit" className="min-h-11" disabled={busy}>
              {busy ? "Sending…" : "Send invitation"}
            </Button>
          </form>
        )}
      </section>
    </div>
  );
}
