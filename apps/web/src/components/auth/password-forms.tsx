"use client";

import Link from "next/link";
import { useRouter, useSearchParams } from "next/navigation";
import { useState, type FormEvent } from "react";

import { Field, FormMessage } from "@/components/forms/form-parts";
import { Button } from "@/components/ui/button";
import { ApiError, api, describeError } from "@/lib/api-client";

export function ForgotPasswordForm() {
  const [sent, setSent] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [pending, setPending] = useState(false);

  async function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setPending(true);
    setError(null);
    try {
      const res = await api.post<{ message: string }>("/auth/forgot-password", {
        email: new FormData(event.currentTarget).get("email"),
      });
      setSent(res.message);
    } catch (e) {
      setError(e instanceof ApiError && e.field("email") ? e.field("email")! : describeError(e));
    } finally {
      setPending(false);
    }
  }

  if (sent) return <FormMessage tone="success">{sent}</FormMessage>;

  return (
    <form aria-label="Reset password request" onSubmit={onSubmit} className="space-y-4" noValidate>
      {error && <FormMessage tone="error">{error}</FormMessage>}
      <Field id="email" label="Email address" type="email" autoComplete="email" required />
      <Button type="submit" size="lg" className="h-10 w-full" disabled={pending}>
        {pending ? "Sending…" : "Send reset link"}
      </Button>
    </form>
  );
}

export function ResetPasswordForm() {
  const router = useRouter();
  const params = useSearchParams();
  const token = params.get("token") ?? "";
  const email = params.get("email") ?? "";
  const [error, setError] = useState<ApiError | null>(null);
  const [message, setMessage] = useState<string | null>(null);
  const [pending, setPending] = useState(false);

  if (!token || !email) {
    return (
      <FormMessage tone="error">
        This reset link is incomplete. <Link href="/forgot-password" className="underline">Request a new one</Link>.
      </FormMessage>
    );
  }

  async function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    setPending(true);
    setError(null);
    setMessage(null);
    try {
      await api.post("/auth/reset-password", {
        token,
        email,
        password: form.get("password"),
        password_confirmation: form.get("password_confirmation"),
      });
      router.replace("/login?reset=1");
    } catch (e) {
      if (e instanceof ApiError && e.status === 422) setError(e);
      else setMessage(describeError(e));
      setPending(false);
    }
  }

  return (
    <form aria-label="Choose a new password" onSubmit={onSubmit} className="space-y-4" noValidate>
      {message && <FormMessage tone="error">{message}</FormMessage>}
      {error?.field("email") && (
        <FormMessage tone="error">
          {error.field("email")} <Link href="/forgot-password" className="underline">Request a new link</Link>.
        </FormMessage>
      )}
      <p className="text-sm text-muted-foreground">
        Account: <span className="font-medium text-foreground">{email}</span>
      </p>
      <Field
        id="password"
        label="New password"
        type="password"
        autoComplete="new-password"
        required
        hint="At least 10 characters."
        error={error?.field("password")}
      />
      <Field id="password_confirmation" label="Confirm new password" type="password" autoComplete="new-password" required />
      <Button type="submit" size="lg" className="h-10 w-full" disabled={pending}>
        {pending ? "Saving…" : "Save new password"}
      </Button>
    </form>
  );
}
