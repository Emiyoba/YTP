"use client";

import { useRouter } from "next/navigation";
import { useState, type FormEvent } from "react";

import { Field, FormMessage } from "@/components/forms/form-parts";
import { Button } from "@/components/ui/button";
import { ApiError, api, describeError } from "@/lib/api-client";
import type { AdminRole, AdminUser } from "@/lib/auth/types";

type Message = { tone: "success" | "error"; text: string } | null;

function errorText(e: unknown): string {
  if (e instanceof ApiError) {
    const first = Object.values(e.errors)[0]?.[0];
    if (e.status === 403) return "You are not allowed to do that for this account.";
    if (first) return first;
  }
  return describeError(e);
}

/**
 * Admin actions for one account. Buttons follow the `can` flags the API sends,
 * but the API re-checks every action: hiding a control is not the security.
 */
export function AdminUserActions({ user, roles }: { user: AdminUser; roles: AdminRole[] }) {
  const router = useRouter();
  const [message, setMessage] = useState<Message>(null);
  const [pending, setPending] = useState(false);

  async function run(action: () => Promise<unknown>, success: string) {
    setPending(true);
    setMessage(null);
    try {
      await action();
      setMessage({ tone: "success", text: success });
      router.refresh();
    } catch (e) {
      setMessage({ tone: "error", text: errorText(e) });
    } finally {
      setPending(false);
    }
  }

  function onSuspend(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const reason = String(new FormData(event.currentTarget).get("reason") ?? "");
    void run(() => api.post(`/admin/users/${user.id}/suspend`, { reason }), "The account is suspended and has been signed out.");
  }

  function onRoles(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const selected = new FormData(event.currentTarget).getAll("roles");
    void run(() => api.put(`/admin/users/${user.id}/roles`, { roles: selected }), "Roles updated.");
  }

  const held = new Set(user.roles.map((r) => r.slug));
  const nothingAllowed = !user.can.suspend && !user.can.reactivate && !user.can.assign_roles;

  return (
    <div className="space-y-6">
      {message && <FormMessage tone={message.tone}>{message.text}</FormMessage>}
      {nothingAllowed && (
        <FormMessage tone="info">Your role can view this account but not change it.</FormMessage>
      )}

      {user.can.assign_roles && (
        <section className="rounded-xl border bg-card p-5">
          <h2 className="text-lg font-semibold text-brand-navy">Roles</h2>
          <form aria-label="Roles" onSubmit={onRoles} className="mt-4 space-y-3">
            <fieldset className="grid gap-2 sm:grid-cols-2">
              <legend className="sr-only">Roles for {user.full_name}</legend>
              {roles.map((role) => (
                <label key={role.slug} className="flex items-start gap-3 rounded-lg border p-3 text-sm">
                  <input
                    type="checkbox"
                    name="roles"
                    value={role.slug}
                    defaultChecked={held.has(role.slug)}
                    disabled={!role.assignable}
                    className="mt-0.5 size-4 accent-primary"
                  />
                  <span>
                    <span className="font-medium">{role.name}</span>
                    <span className="block text-muted-foreground">{role.description}</span>
                    {!role.assignable && <span className="block text-xs text-muted-foreground">Only a super administrator can change this role.</span>}
                  </span>
                </label>
              ))}
            </fieldset>
            {/* Disabled checkboxes are not submitted: keep roles the admin cannot change. */}
            {roles.filter((r) => !r.assignable && held.has(r.slug)).map((r) => (
              <input key={r.slug} type="hidden" name="roles" value={r.slug} />
            ))}
            <Button type="submit" disabled={pending}>Save roles</Button>
          </form>
        </section>
      )}

      {user.can.suspend && (
        <section className="rounded-xl border border-destructive/30 bg-card p-5">
          <h2 className="text-lg font-semibold text-brand-navy">Suspend account</h2>
          <p className="mt-1 text-sm text-muted-foreground">The user is signed out and cannot sign in until reactivated.</p>
          <form aria-label="Suspend account" onSubmit={onSuspend} className="mt-4 space-y-3">
            <Field id="reason" label="Reason (recorded in the audit log)" required minLength={3} maxLength={500} />
            <Button type="submit" variant="destructive" disabled={pending}>Suspend account</Button>
          </form>
        </section>
      )}

      {user.can.reactivate && (
        <section className="rounded-xl border bg-card p-5">
          <h2 className="text-lg font-semibold text-brand-navy">Reactivate account</h2>
          <p className="mt-1 text-sm text-muted-foreground">The user will be able to sign in again.</p>
          <Button
            type="button"
            className="mt-4"
            disabled={pending}
            onClick={() => run(() => api.post(`/admin/users/${user.id}/reactivate`), "The account is active again.")}
          >
            Reactivate account
          </Button>
        </section>
      )}
    </div>
  );
}
