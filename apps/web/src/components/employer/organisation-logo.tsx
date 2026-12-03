"use client";

import { useRouter } from "next/navigation";
import { useRef, useState } from "react";

import { FormMessage } from "@/components/forms/form-parts";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { ApiError, api, describeError } from "@/lib/api-client";
import type { Organisation } from "@/lib/auth/types";
import { useRefreshWhile } from "@/lib/hooks/use-refresh-while";
import { uploadFile } from "@/lib/upload";

const LOGO_STATUS: Record<string, string> = {
  checking: "Your logo is being checked for security. It appears here automatically in a few seconds.",
  failed: "Your logo could not be checked. Please upload it again.",
  rejected: "Your logo failed the security check and was not used.",
};

/** The organisation logo (M3.1): PNG or JPG up to 2 MB, scanned before it is shown. Owners change it. */
export function OrganisationLogo({ organisation, canEdit }: { organisation: Organisation; canEdit: boolean }) {
  const router = useRouter();
  const input = useRef<HTMLInputElement>(null);
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState<{ tone: "error" | "success" | "info"; text: string } | null>(null);
  const logo = organisation.logo;
  // The security check takes a few seconds: show the logo as soon as it is ready.
  useRefreshWhile(logo?.status === "checking");

  async function upload(file: File) {
    if (!/\.(png|jpe?g)$/i.test(file.name) || file.size > 2 * 1024 * 1024) {
      setMessage({ tone: "error", text: "Choose a PNG or JPG image of 2 MB or less." });
      return;
    }
    setBusy(true);
    setMessage(null);
    try {
      await uploadFile(`/employer/organisations/${organisation.id}/logo`, file);
      setMessage({ tone: "info", text: "Logo uploaded. It is being checked for security." });
      router.refresh();
    } catch (e) {
      setMessage({ tone: "error", text: e instanceof ApiError ? (e.field("file") ?? e.message) : describeError(e) });
    } finally {
      setBusy(false);
      if (input.current) input.current.value = "";
    }
  }

  async function remove() {
    setBusy(true);
    try {
      await api.delete(`/employer/organisations/${organisation.id}/logo`);
      setMessage({ tone: "success", text: "Logo removed." });
      router.refresh();
    } catch (e) {
      setMessage({ tone: "error", text: describeError(e) });
    } finally {
      setBusy(false);
    }
  }

  return (
    <section aria-labelledby="logo-heading" className="space-y-3 rounded-xl border bg-card p-5">
      <h2 id="logo-heading" className="font-semibold text-brand-navy">
        Logo
      </h2>
      <div className="flex flex-wrap items-center gap-4">
        {logo?.status === "ready" && logo.url ? (
          // eslint-disable-next-line @next/next/no-img-element -- a checked image served by the API
          <img src={logo.url} alt={`${organisation.name} logo`} className="size-20 rounded-lg border object-contain" />
        ) : (
          <div aria-hidden="true" className="flex size-20 items-center justify-center rounded-lg border bg-secondary text-2xl font-bold text-brand-navy">
            {organisation.name.charAt(0).toUpperCase()}
          </div>
        )}
        <div className="space-y-2 text-sm">
          {logo && logo.status !== "ready" && <p>{LOGO_STATUS[logo.status]}</p>}
          {!logo && <p className="text-muted-foreground">No logo yet.</p>}
          {canEdit && (
            <div className="flex flex-wrap items-center gap-2">
              <Label htmlFor="logo-file" className="sr-only">
                Choose a logo image
              </Label>
              <Input
                ref={input}
                id="logo-file"
                type="file"
                accept=".png,.jpg,.jpeg,image/png,image/jpeg"
                disabled={busy}
                onChange={(e) => {
                  const file = e.target.files?.[0];
                  if (file) void upload(file);
                }}
                className="max-w-xs"
              />
              {logo && (
                <Button type="button" variant="outline" className="min-h-11" disabled={busy} onClick={remove}>
                  Remove logo
                </Button>
              )}
            </div>
          )}
          {canEdit && <p className="text-xs text-muted-foreground">PNG or JPG, up to 2 MB.</p>}
        </div>
      </div>
      <div role="status" aria-live="polite" aria-label="Logo status">
        {message && <FormMessage tone={message.tone}>{message.text}</FormMessage>}
      </div>
    </section>
  );
}

/** Deleting an organisation (owners): confirmed by typing its exact name. */
export function DeleteOrganisation({ organisation }: { organisation: Organisation }) {
  const router = useRouter();
  const [open, setOpen] = useState(false);
  const [name, setName] = useState("");
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  async function confirm() {
    setBusy(true);
    setError(null);
    try {
      await api.delete(`/employer/organisations/${organisation.id}`, { confirm_name: name });
      router.push("/app/employer");
      router.refresh();
    } catch (e) {
      setError(e instanceof ApiError ? (e.field("confirm_name") ?? e.message) : describeError(e));
    } finally {
      setBusy(false);
    }
  }

  return (
    <section aria-labelledby="delete-org-heading" className="space-y-3 rounded-xl border border-destructive/40 bg-card p-5">
      <h2 id="delete-org-heading" className="font-semibold text-destructive">
        Delete organisation
      </h2>
      <p className="text-sm text-muted-foreground">This removes the organisation, its members and open invitations. It cannot be undone.</p>
      {!open ? (
        <Button type="button" variant="outline" className="min-h-11" onClick={() => setOpen(true)}>
          Delete organisation…
        </Button>
      ) : (
        <div className="space-y-2">
          <Label htmlFor="confirm-name">Type “{organisation.name}” to confirm</Label>
          <Input id="confirm-name" value={name} onChange={(e) => setName(e.target.value)} aria-invalid={error ? true : undefined} aria-describedby={error ? "confirm-name-error" : undefined} className="h-11" />
          {error && (
            <p id="confirm-name-error" className="text-sm text-destructive">
              {error}
            </p>
          )}
          <div className="flex flex-wrap gap-2">
            <Button type="button" variant="destructive" className="min-h-11" disabled={busy || name.trim() === ""} onClick={confirm}>
              {busy ? "Deleting…" : "Delete permanently"}
            </Button>
            <Button type="button" variant="outline" className="min-h-11" onClick={() => setOpen(false)}>
              Cancel
            </Button>
          </div>
        </div>
      )}
    </section>
  );
}
