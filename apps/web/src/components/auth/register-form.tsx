"use client";

import { useRouter } from "next/navigation";
import { useState, type FormEvent } from "react";

import { Field, FormMessage } from "@/components/forms/form-parts";
import { Button } from "@/components/ui/button";
import { ApiError, api, describeError } from "@/lib/api-client";

/** Granted immediately at registration (D-030). */
export const accountTypes = [
  { slug: "youth", label: "Youth / talent", hint: "Build your profile and find opportunities" },
  { slug: "client", label: "Client", hint: "Hire young professionals for services" },
] as const;

/** Requested at registration; the YTP team reviews each request before access is given (D-030). */
export const approvalRoles = [
  { slug: "employer", label: "Employer", hint: "Post jobs and internships for your organisation" },
  { slug: "mentor", label: "Mentor", hint: "Guide young people in your field" },
  { slug: "training_partner", label: "Training Partner", hint: "Offer training and learning resources" },
] as const;

export function RegisterForm() {
  const router = useRouter();
  const [error, setError] = useState<ApiError | null>(null);
  const [message, setMessage] = useState<string | null>(null);
  const [pending, setPending] = useState(false);

  async function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    setPending(true);
    setError(null);
    setMessage(null);
    try {
      await api.post("/auth/register", {
        first_name: form.get("first_name"),
        last_name: form.get("last_name"),
        email: form.get("email"),
        password: form.get("password"),
        password_confirmation: form.get("password_confirmation"),
        account_types: form.getAll("account_types"),
        requested_roles: form.getAll("requested_roles"),
      });
      router.replace("/verify-email");
      router.refresh();
    } catch (e) {
      if (e instanceof ApiError && e.status === 422) setError(e);
      else setMessage(describeError(e));
      setPending(false);
    }
  }

  const fieldError = (prefix: string) =>
    error?.field(prefix) ?? Object.entries(error?.errors ?? {}).find(([k]) => k.startsWith(`${prefix}.`))?.[1][0];
  const typesError = fieldError("account_types") ?? fieldError("requested_roles");

  return (
    <form aria-label="Register" onSubmit={onSubmit} className="space-y-4" noValidate>
      {message && <FormMessage tone="error">{message}</FormMessage>}
      {error && <FormMessage tone="error">Please correct the highlighted fields.</FormMessage>}
      <div className="grid gap-4 sm:grid-cols-2">
        <Field id="first_name" label="First name" autoComplete="given-name" required error={error?.field("first_name")} />
        <Field id="last_name" label="Last name" autoComplete="family-name" required error={error?.field("last_name")} />
      </div>
      <Field id="email" label="Email address" type="email" autoComplete="email" required error={error?.field("email")} />
      <Field
        id="password"
        label="Password"
        type="password"
        autoComplete="new-password"
        required
        hint="At least 10 characters. A short phrase is easier to remember."
        error={error?.field("password")}
      />
      <Field id="password_confirmation" label="Confirm password" type="password" autoComplete="new-password" required />

      <fieldset className="space-y-2" aria-describedby={typesError ? "account_types-error" : undefined}>
        <legend className="text-sm font-medium">I want to use YTP as</legend>
        <p className="text-xs text-muted-foreground">Available straight away. Choose one or both.</p>
        {accountTypes.map((type) => (
          <RoleOption key={type.slug} name="account_types" {...type} defaultChecked={type.slug === "youth"} />
        ))}
      </fieldset>

      <fieldset className="space-y-2">
        <legend className="text-sm font-medium">Apply for an organisation or mentor account (optional)</legend>
        <p className="text-xs text-muted-foreground">
          The YTP team reviews these applications. You will get access once your application is approved.
        </p>
        {approvalRoles.map((type) => (
          <RoleOption key={type.slug} name="requested_roles" {...type} />
        ))}
      </fieldset>
      {typesError && (
        <p id="account_types-error" className="text-sm text-destructive">
          {typesError}
        </p>
      )}

      <Button type="submit" size="lg" className="h-10 w-full" disabled={pending}>
        {pending ? "Creating account…" : "Create account"}
      </Button>
    </form>
  );
}

function RoleOption({
  name,
  slug,
  label,
  hint,
  defaultChecked,
}: {
  name: string;
  slug: string;
  label: string;
  hint: string;
  defaultChecked?: boolean;
}) {
  return (
    <label className="flex items-start gap-3 rounded-lg border p-3 text-sm has-checked:border-primary">
      <input type="checkbox" name={name} value={slug} defaultChecked={defaultChecked} className="mt-0.5 size-4 accent-primary" />
      <span>
        <span className="font-medium">{label}</span>
        <span className="block text-muted-foreground">{hint}</span>
      </span>
    </label>
  );
}
