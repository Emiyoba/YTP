"use client";

import { useRouter } from "next/navigation";
import { useState, type FormEvent } from "react";

import { FormMessage } from "@/components/forms/form-parts";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Label } from "@/components/ui/label";
import { ApiError, api, describeError } from "@/lib/api-client";
import type { RequestableRole, RoleRequest } from "@/lib/auth/types";
import { ROLE_NAMES, VERIFICATION_LABELS } from "@/lib/organisations";

type Message = { tone: "success" | "error"; text: string } | null;

const statusLabel: Record<RoleRequest["status"], string> = {
  pending: "Waiting for YTP review",
  approved: "Approved",
  rejected: "Not approved",
};

function errorText(e: unknown): string {
  if (e instanceof ApiError) {
    if (e.status === 403) return "You are not allowed to do that.";
    const first = Object.values(e.errors)[0]?.[0];
    if (first) return first;
  }
  return describeError(e);
}

/** The signed-in user's applications, and a form to apply for another role. */
export function MyRoleRequests({ requests, requestable }: { requests: RoleRequest[]; requestable: RequestableRole[] }) {
  const router = useRouter();
  const [message, setMessage] = useState<Message>(null);
  const [pending, setPending] = useState(false);

  async function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    setPending(true);
    setMessage(null);
    try {
      await api.post("/me/role-requests", { role: form.get("role"), message: form.get("message") || null });
      setMessage({ tone: "success", text: "Application sent. The YTP team will review it." });
      router.refresh();
    } catch (e) {
      setMessage({ tone: "error", text: errorText(e) });
    } finally {
      setPending(false);
    }
  }

  return (
    <section aria-labelledby="applications-heading" className="rounded-xl border bg-card p-5 sm:p-6">
      <h2 id="applications-heading" className="text-lg font-semibold text-brand-navy">
        Applications for Employer, Mentor and Training Partner
      </h2>
      <p className="mt-1 text-sm text-muted-foreground">
        These roles open once the YTP team approves your application. Until then you have no access to them.
      </p>

      {requests.length > 0 && (
        <ul className="mt-4 divide-y rounded-lg border">
          {requests.map((r) => (
            <li key={r.id} className="flex flex-wrap items-start justify-between gap-2 px-4 py-3 text-sm">
              <div>
                <p className="font-medium">{r.role.name}</p>
                {r.review_note && <p className="text-muted-foreground">YTP note: {r.review_note}</p>}
              </div>
              <Badge variant={r.status === "rejected" ? "destructive" : "outline"}>{statusLabel[r.status]}</Badge>
            </li>
          ))}
        </ul>
      )}

      <div className="mt-5 space-y-3">
        {message && <FormMessage tone={message.tone}>{message.text}</FormMessage>}
        {requestable.length === 0 ? (
          <p className="text-sm text-muted-foreground">There are no other roles you can apply for.</p>
        ) : (
          <form aria-label="Apply for a role" onSubmit={onSubmit} className="space-y-3">
            <div className="space-y-1.5">
              <Label htmlFor="role">Role</Label>
              <select id="role" name="role" className="h-10 w-full rounded-md border bg-background px-2 text-sm">
                {requestable.map((r) => (
                  <option key={r.slug} value={r.slug}>
                    {r.name}: {r.description}
                  </option>
                ))}
              </select>
            </div>
            <div className="space-y-1.5">
              <Label htmlFor="message">Tell the YTP team about your organisation or experience (optional)</Label>
              <textarea id="message" name="message" maxLength={1000} rows={3} className="w-full rounded-md border bg-background p-2 text-sm" />
            </div>
            <Button type="submit" disabled={pending}>
              {pending ? "Sending…" : "Send application"}
            </Button>
          </form>
        )}
      </div>
    </section>
  );
}

/** One request in the YTP review queue. The API re-checks every decision. */
export function RoleRequestReview({ request }: { request: RoleRequest }) {
  const router = useRouter();
  const [message, setMessage] = useState<Message>(null);
  const [pending, setPending] = useState(false);
  const noteId = `note-${request.id}`;

  async function decide(decision: "approve" | "reject", note: string) {
    setPending(true);
    setMessage(null);
    try {
      await api.post(`/admin/role-requests/${request.id}/${decision}`, { note: note || null });
      setMessage({ tone: "success", text: decision === "approve" ? "Approved. The role is now active." : "Rejected." });
      router.refresh();
    } catch (e) {
      setMessage({ tone: "error", text: errorText(e) });
    } finally {
      setPending(false);
    }
  }

  function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const submitter = (event.nativeEvent as SubmitEvent).submitter as HTMLButtonElement | null;
    const note = String(new FormData(event.currentTarget).get("note") ?? "");
    void decide(submitter?.value === "reject" ? "reject" : "approve", note);
  }

  return (
    <li className="rounded-xl border bg-card p-5">
      <div className="flex flex-wrap items-start justify-between gap-2">
        <div>
          <h2 className="font-semibold text-brand-navy">
            {request.user?.full_name}: {request.role.name}
          </h2>
          <p className="text-sm text-muted-foreground">
            {request.user?.email}
            {request.user && !request.user.email_verified && " (email not confirmed)"}
          </p>
        </div>
        <Badge variant="outline">{statusLabel[request.status]}</Badge>
      </div>
      {request.message && <p className="mt-3 whitespace-pre-line text-sm">{request.message}</p>}
      {request.organisations && (
        <div className="mt-3 text-sm">
          <p className="font-medium">Organisations</p>
          {request.organisations.length === 0 ? (
            <p className="text-muted-foreground">This person does not belong to any organisation yet.</p>
          ) : (
            <ul className="text-muted-foreground">
              {request.organisations.map((o) => (
                <li key={o.id}>
                  {o.name} ({ROLE_NAMES[o.role]}): {VERIFICATION_LABELS[o.verification_status]}
                </li>
              ))}
            </ul>
          )}
          <p className="text-xs text-muted-foreground">Approving the role admits the person to the Employer workspace. It does not verify an organisation.</p>
        </div>
      )}

      {request.status === "pending" && (
        <form aria-label={`Review ${request.role.name} request from ${request.user?.full_name}`} onSubmit={onSubmit} className="mt-4 space-y-3">
          {message && <FormMessage tone={message.tone}>{message.text}</FormMessage>}
          <div className="space-y-1.5">
            <Label htmlFor={noteId}>Note to the applicant (required when rejecting)</Label>
            <textarea id={noteId} name="note" maxLength={1000} rows={2} className="w-full rounded-md border bg-background p-2 text-sm" />
          </div>
          <div className="flex gap-2">
            <Button type="submit" name="decision" value="approve" disabled={pending}>
              Approve
            </Button>
            <Button type="submit" name="decision" value="reject" variant="destructive" disabled={pending}>
              Reject
            </Button>
          </div>
        </form>
      )}
      {request.status !== "pending" && message && <div className="mt-3"><FormMessage tone={message.tone}>{message.text}</FormMessage></div>}
    </li>
  );
}
