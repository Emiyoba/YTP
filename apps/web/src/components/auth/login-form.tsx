"use client";

import Link from "next/link";
import { useSearchParams } from "next/navigation";
import { useState, type FormEvent } from "react";

import { Field, FormMessage } from "@/components/forms/form-parts";
import { Button } from "@/components/ui/button";
import { ApiError, api, describeError } from "@/lib/api-client";
import { homeFor, safeNext } from "@/lib/auth/routing";
import type { SessionUser } from "@/lib/auth/types";
import { goTo } from "@/lib/navigation";

export function LoginForm() {
  const params = useSearchParams();
  const [error, setError] = useState<string | null>(null);
  const [pending, setPending] = useState(false);

  const notice =
    params.get("reason") === "suspended"
      ? "This account is suspended. Contact the YTP team for help."
      : params.get("reset") === "1"
        ? "Your password has been reset. You can now log in."
        : null;

  async function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    setPending(true);
    setError(null);
    try {
      const { user } = await api.post<{ user: SessionUser }>("/auth/login", {
        email: form.get("email"),
        password: form.get("password"),
        remember: form.get("remember") === "on",
      });
      // A full load, so no page kept from before signing in comes back stale.
      goTo(user.email_verified ? (safeNext(params.get("next")) ?? homeFor(user)) : "/verify-email");
    } catch (e) {
      setError(e instanceof ApiError && e.field("email") ? e.field("email")! : describeError(e));
      setPending(false);
    }
  }

  return (
    <form aria-label="Log in" onSubmit={onSubmit} className="space-y-4" noValidate>
      {notice && <FormMessage tone="info">{notice}</FormMessage>}
      {error && <FormMessage tone="error">{error}</FormMessage>}
      <Field id="email" label="Email address" type="email" autoComplete="email" required />
      <Field id="password" label="Password" type="password" autoComplete="current-password" required />
      <div className="flex items-center justify-between gap-3 text-sm">
        <label className="flex items-center gap-2">
          <input type="checkbox" name="remember" className="size-4 accent-primary" />
          Keep me signed in
        </label>
        <Link href="/forgot-password" className="font-medium text-primary hover:underline">
          Forgot password?
        </Link>
      </div>
      <Button type="submit" size="lg" className="h-10 w-full" disabled={pending}>
        {pending ? "Logging in…" : "Log in"}
      </Button>
    </form>
  );
}
