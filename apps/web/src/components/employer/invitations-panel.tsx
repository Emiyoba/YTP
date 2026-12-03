"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { useState } from "react";

import { FormMessage } from "@/components/forms/form-parts";
import { Button } from "@/components/ui/button";
import { describeError, api } from "@/lib/api-client";
import type { MyOrganisationInvitation } from "@/lib/auth/types";
import { ROLE_NAMES } from "@/lib/organisations";

const when = new Intl.DateTimeFormat("en-GB", { dateStyle: "medium", timeZone: "Africa/Lusaka" });

/**
 * Invitations to join organisations, addressed to the signed-in person's email (M3.1). Accepting needs
 * the Employer role; without it, the panel explains how to apply for it.
 */
export function InvitationsPanel({
  initial,
  canAccept,
  settingsHref = "/app/account",
}: {
  initial: MyOrganisationInvitation[];
  canAccept: boolean;
  settingsHref?: string;
}) {
  const router = useRouter();
  const [invitations, setInvitations] = useState(initial);
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState<{ tone: "error" | "success"; text: string } | null>(null);

  if (invitations.length === 0 && !message) return null;

  async function respond(invitation: MyOrganisationInvitation, action: "accept" | "decline") {
    setBusy(true);
    setMessage(null);
    try {
      await api.post(`/me/organisation-invitations/${invitation.id}/${action}`);
      setInvitations((list) => list.filter((i) => i.id !== invitation.id));
      setMessage({ tone: "success", text: action === "accept" ? `You joined ${invitation.organisation.name}.` : "Invitation declined." });
      router.refresh();
    } catch (e) {
      setMessage({ tone: "error", text: describeError(e) });
    } finally {
      setBusy(false);
    }
  }

  return (
    <section aria-labelledby="org-invitations-heading" className="space-y-3 rounded-xl border bg-card p-5">
      <h2 id="org-invitations-heading" className="font-semibold text-brand-navy">
        Organisation invitations
      </h2>
      {!canAccept && invitations.length > 0 && (
        <p className="text-sm">
          You need the Employer role to join an organisation.{" "}
          <Link href={settingsHref} className="text-primary underline underline-offset-2">
            Apply for it in your account settings
          </Link>
          .
        </p>
      )}
      <ul className="space-y-2" aria-label="Invitations to organisations">
        {invitations.map((i) => (
          <li key={i.id} className="flex flex-wrap items-center justify-between gap-3 rounded-lg border p-4">
            <div className="min-w-0 text-sm">
              <p className="font-medium break-words">{i.organisation.name}</p>
              <p className="text-muted-foreground">
                As {ROLE_NAMES[i.role].toLowerCase()}
                {i.invited_by && <>, invited by {i.invited_by}</>} · expires {when.format(new Date(i.expires_at))}
              </p>
            </div>
            <div className="flex flex-wrap gap-2">
              <Button type="button" className="min-h-11" disabled={busy || !canAccept} onClick={() => respond(i, "accept")} aria-label={`Accept invitation to ${i.organisation.name}`}>
                Accept
              </Button>
              <Button type="button" variant="outline" className="min-h-11" disabled={busy} onClick={() => respond(i, "decline")} aria-label={`Decline invitation to ${i.organisation.name}`}>
                Decline
              </Button>
            </div>
          </li>
        ))}
      </ul>
      <div role="status" aria-live="polite" aria-label="Invitation status">
        {message && <FormMessage tone={message.tone}>{message.text}</FormMessage>}
      </div>
    </section>
  );
}
