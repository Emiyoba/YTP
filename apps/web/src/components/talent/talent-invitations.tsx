"use client";

import Link from "next/link";
import { useState } from "react";

import { FormMessage } from "@/components/forms/form-parts";
import { ReportForm } from "@/components/moderation/report-form";
import { Badge } from "@/components/ui/badge";
import { Button, buttonVariants } from "@/components/ui/button";
import { ApiError, api, describeError } from "@/lib/api-client";
import type { MyTalentInvitation } from "@/lib/auth/types";
import { formatDay } from "@/lib/organisations";
import { INVITATION_STATUS } from "@/lib/talent-discovery";

/**
 * Invitations to apply from verified organisations that found the young person's profile (M3.7).
 * The person decides: apply through the normal application, decline, or report it. Nothing more is
 * shared unless they apply.
 */
export function TalentInvitations({ initial }: { initial: MyTalentInvitation[] }) {
  const [list, setList] = useState(initial);
  const [busy, setBusy] = useState<string | null>(null);
  const [message, setMessage] = useState<{ tone: "success" | "error"; text: string } | null>(null);

  async function decline(id: string) {
    setBusy(id);
    setMessage(null);
    try {
      await api.post(`/me/talent-invitations/${id}/decline`);
      setList((l) => l.map((i) => (i.id === id ? { ...i, status: "declined", responded_at: new Date().toISOString() } : i)));
      setMessage({ tone: "success", text: "Invitation declined. The organisation sees that you declined." });
    } catch (e) {
      setMessage({ tone: "error", text: e instanceof ApiError ? (Object.values(e.errors)[0]?.[0] ?? e.message) : describeError(e) });
    } finally {
      setBusy(null);
    }
  }

  return (
    <section aria-labelledby="invitations-heading" className="space-y-3">
      <h2 id="invitations-heading" className="text-lg font-semibold text-brand-navy">
        Invitations to apply
      </h2>
      <div role="status" aria-live="polite">
        {message && <FormMessage tone={message.tone}>{message.text}</FormMessage>}
      </div>
      {list.length === 0 ? (
        <p className="text-sm text-muted-foreground">
          No invitations. If you let verified employers find your profile (My Talent Profile, Privacy), they can invite you to apply.
        </p>
      ) : (
        <ul className="space-y-3" aria-label="Invitations to apply">
          {list.map((i) => (
            <li key={i.id} className="space-y-2 rounded-xl border bg-card p-5">
              <div className="flex flex-wrap items-start justify-between gap-2">
                <div className="min-w-0">
                  <p className="font-medium break-words text-brand-navy">{i.posting?.title ?? "An opportunity that has been removed"}</p>
                  <p className="text-sm text-muted-foreground">
                    {i.organisation.name} · invited {formatDay(i.created_at)}
                  </p>
                </div>
                <Badge variant="outline">{INVITATION_STATUS[i.status]}</Badge>
              </div>
              {i.message && <p className="text-sm break-words whitespace-pre-line">{i.message}</p>}
              <div className="flex flex-wrap items-center gap-2">
                {i.posting?.accepting_applications ? (
                  <Link href={`/opportunities/${i.posting.id}`} className={buttonVariants({ variant: "outline", className: "min-h-11" })}>
                    View the opportunity
                  </Link>
                ) : (
                  <span className="text-sm text-muted-foreground">No longer accepting applications</span>
                )}
                {i.status === "sent" && (
                  <Button type="button" variant="ghost" className="min-h-11" disabled={busy === i.id} onClick={() => decline(i.id)}>
                    Decline
                  </Button>
                )}
              </div>
              <ReportForm invitationId={i.id} what="this invitation" />
            </li>
          ))}
        </ul>
      )}
    </section>
  );
}
