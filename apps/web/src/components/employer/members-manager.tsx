"use client";

import { useRouter } from "next/navigation";
import { useState } from "react";

import { FormMessage } from "@/components/forms/form-parts";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { ApiError, api, describeError } from "@/lib/api-client";
import type { MembersResponse, OrganisationInvitationEntry, OrganisationMemberEntry, OrganisationRole } from "@/lib/auth/types";
import { ROLE_HELP, ROLE_NAMES } from "@/lib/organisations";

const when = new Intl.DateTimeFormat("en-GB", { dateStyle: "medium", timeZone: "Africa/Lusaka" });
const select = "h-11 rounded-md border bg-background px-2 text-sm";

/**
 * Members of an organisation (M3.1, D-102). Owners invite people by email address, change roles,
 * remove members and revoke invitations; everyone can leave. An organisation always keeps an owner.
 */
export function MembersManager({ organisationId, isOwner, initial }: { organisationId: string; isOwner: boolean; initial: MembersResponse }) {
  const router = useRouter();
  const [members, setMembers] = useState<OrganisationMemberEntry[]>(initial.data);
  const [invitations, setInvitations] = useState<OrganisationInvitationEntry[]>(initial.invitations);
  const [email, setEmail] = useState("");
  const [role, setRole] = useState<OrganisationRole>("recruiter");
  const [errors, setErrors] = useState<Record<string, string | undefined>>({});
  const [message, setMessage] = useState<{ tone: "error" | "success" | "info"; text: string } | null>(null);
  const [busy, setBusy] = useState(false);
  const base = `/employer/organisations/${organisationId}`;
  const full = members.length + invitations.length >= initial.limit;

  async function run(action: () => Promise<void>, success: string) {
    setBusy(true);
    setErrors({});
    setMessage(null);
    try {
      await action();
      setMessage({ tone: "success", text: success });
    } catch (e) {
      if (e instanceof ApiError && e.status === 422) {
        const text = e.field("member") ?? e.field("limit");
        setErrors({ email: e.field("email"), role: e.field("role") });
        if (text) setMessage({ tone: "error", text });
      } else {
        setMessage({ tone: "error", text: describeError(e) });
      }
    } finally {
      setBusy(false);
    }
  }

  const invite = () =>
    run(async () => {
      const res = await api.post<{ data: OrganisationInvitationEntry }>(`${base}/invitations`, { email, role });
      setInvitations((list) => [...list, res.data]);
      setEmail("");
    }, `Invitation sent to ${email.trim().toLowerCase()}.`);

  const changeRole = (member: OrganisationMemberEntry, next: OrganisationRole) =>
    run(async () => {
      await api.patch(`${base}/members/${member.id}`, { role: next });
      setMembers((list) => list.map((m) => (m.id === member.id ? { ...m, role: next } : m)));
    }, `${member.name} is now ${next === "owner" ? "an owner" : "a recruiter"}.`);

  const remove = (member: OrganisationMemberEntry) =>
    run(async () => {
      await api.delete(`${base}/members/${member.id}`);
      if (member.is_me) {
        router.push("/app/employer");
        router.refresh();
        return;
      }
      setMembers((list) => list.filter((m) => m.id !== member.id));
    }, member.is_me ? "You left the organisation." : `${member.name} was removed.`);

  const revoke = (invitation: OrganisationInvitationEntry) =>
    run(async () => {
      await api.delete(`${base}/invitations/${invitation.id}`);
      setInvitations((list) => list.filter((i) => i.id !== invitation.id));
    }, `Invitation to ${invitation.email} cancelled.`);

  return (
    <div className="space-y-6">
      <div role="status" aria-live="polite" aria-label="Members status">
        {message && <FormMessage tone={message.tone}>{message.text}</FormMessage>}
      </div>

      <section aria-labelledby="members-heading" className="space-y-3">
        <h2 id="members-heading" className="font-semibold text-brand-navy">
          Members ({members.length})
        </h2>
        <ul className="space-y-2" aria-label="Organisation members">
          {members.map((m) => (
            <li key={m.id} className="flex flex-wrap items-center justify-between gap-3 rounded-xl border bg-card p-4">
              <div className="min-w-0">
                <p className="font-medium break-words">
                  {m.name}
                  {m.is_me && <span className="text-muted-foreground"> (you)</span>}
                </p>
                <p className="text-sm break-all text-muted-foreground">{m.email}</p>
                <p className="text-xs text-muted-foreground">Joined {when.format(new Date(m.joined_at))}</p>
              </div>
              <div className="flex flex-wrap items-center gap-2">
                {isOwner ? (
                  <>
                    <Label htmlFor={`role-${m.id}`} className="sr-only">
                      Role of {m.name}
                    </Label>
                    <select id={`role-${m.id}`} value={m.role} disabled={busy} onChange={(e) => changeRole(m, e.target.value as OrganisationRole)} className={select}>
                      <option value="owner">{ROLE_NAMES.owner}</option>
                      <option value="recruiter">{ROLE_NAMES.recruiter}</option>
                    </select>
                  </>
                ) : (
                  <span className="rounded-full border px-3 py-1 text-sm">{ROLE_NAMES[m.role]}</span>
                )}
                {(isOwner || m.is_me) && (
                  <Button type="button" variant="outline" className="min-h-11" disabled={busy} onClick={() => remove(m)} aria-label={m.is_me ? "Leave the organisation" : `Remove ${m.name}`}>
                    {m.is_me ? "Leave" : "Remove"}
                  </Button>
                )}
              </div>
            </li>
          ))}
        </ul>
      </section>

      {isOwner && (
        <>
          <section aria-labelledby="invitations-heading" className="space-y-3">
            <h2 id="invitations-heading" className="font-semibold text-brand-navy">
              Open invitations ({invitations.length})
            </h2>
            {invitations.length === 0 ? (
              <p className="text-sm text-muted-foreground">No open invitations.</p>
            ) : (
              <ul className="space-y-2" aria-label="Open invitations">
                {invitations.map((i) => (
                  <li key={i.id} className="flex flex-wrap items-center justify-between gap-3 rounded-xl border bg-card p-4">
                    <div className="min-w-0 text-sm">
                      <p className="font-medium break-all">{i.email}</p>
                      <p className="text-muted-foreground">
                        {ROLE_NAMES[i.role]} · expires {when.format(new Date(i.expires_at))}
                      </p>
                    </div>
                    <Button type="button" variant="outline" className="min-h-11" disabled={busy} onClick={() => revoke(i)} aria-label={`Cancel invitation to ${i.email}`}>
                      Cancel invitation
                    </Button>
                  </li>
                ))}
              </ul>
            )}
          </section>

          <form
            aria-label="Invite a member"
            className="space-y-4 rounded-xl border bg-card p-5"
            noValidate
            onSubmit={(e) => {
              e.preventDefault();
              void invite();
            }}
          >
            <h2 className="font-semibold text-brand-navy">Invite a member</h2>
            <p className="text-sm text-muted-foreground">
              They receive an email and accept after signing in with that address. They need the Employer role, which they can apply for in their
              account settings.
            </p>
            <div className="space-y-1.5">
              <Label htmlFor="invite-email">Email address</Label>
              <Input id="invite-email" type="email" value={email} maxLength={254} onChange={(e) => setEmail(e.target.value)} aria-invalid={errors.email ? true : undefined} aria-describedby={errors.email ? "invite-email-error" : undefined} className="h-11" />
              {errors.email && (
                <p id="invite-email-error" className="text-sm text-destructive">
                  {errors.email}
                </p>
              )}
            </div>
            <fieldset className="space-y-2">
              <legend className="text-sm font-medium">Role</legend>
              {(["recruiter", "owner"] as const).map((r) => (
                <label key={r} className="flex items-start gap-2 text-sm">
                  <input type="radio" name="invite-role" value={r} checked={role === r} onChange={() => setRole(r)} className="mt-0.5 size-4" />
                  <span>
                    <span className="font-medium">{ROLE_NAMES[r]}</span> — {ROLE_HELP[r]}
                  </span>
                </label>
              ))}
            </fieldset>
            <Button type="submit" className="min-h-11" disabled={busy || full || email.trim() === ""}>
              {busy ? "Sending…" : "Send invitation"}
            </Button>
            {full && <p className="text-sm">This organisation has reached {initial.limit} members, including open invitations.</p>}
          </form>
        </>
      )}
    </div>
  );
}
