"use client";

import { useRouter } from "next/navigation";
import { useState, type FormEvent, type ReactNode } from "react";

import { Field, FormMessage } from "@/components/forms/form-parts";
import { Button } from "@/components/ui/button";
import { ApiError, api, describeError } from "@/lib/api-client";

type Result = { tone: "success" | "error"; text: string } | null;

/** Small helper: submit JSON, keep field errors, show a result message. */
function useSubmit(action: (form: FormData) => Promise<string>) {
  const [errors, setErrors] = useState<ApiError | null>(null);
  const [result, setResult] = useState<Result>(null);
  const [pending, setPending] = useState(false);

  async function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const formElement = event.currentTarget;
    setPending(true);
    setErrors(null);
    setResult(null);
    try {
      const text = await action(new FormData(formElement));
      setResult({ tone: "success", text });
      formElement.querySelectorAll<HTMLInputElement>('input[type="password"]').forEach((i) => (i.value = ""));
    } catch (e) {
      if (e instanceof ApiError && e.status === 422) setErrors(e);
      else setResult({ tone: "error", text: describeError(e) });
    } finally {
      setPending(false);
    }
  }

  return { errors, result, pending, onSubmit };
}

function Section({ title, description, children }: { title: string; description: string; children: ReactNode }) {
  return (
    <section className="rounded-xl border bg-card p-5 sm:p-6">
      <h2 className="text-lg font-semibold text-brand-navy">{title}</h2>
      <p className="mt-1 text-sm text-muted-foreground">{description}</p>
      <div className="mt-5">{children}</div>
    </section>
  );
}

export function ProfileForm({ firstName, lastName }: { firstName: string; lastName: string }) {
  const router = useRouter();
  const { errors, result, pending, onSubmit } = useSubmit(async (form) => {
    await api.patch("/me/profile", { first_name: form.get("first_name"), last_name: form.get("last_name") });
    router.refresh();
    return "Your name has been updated.";
  });

  return (
    <Section title="Your name" description="Shown to the YTP team and, later, on your profile.">
      <form aria-label="Your name" onSubmit={onSubmit} className="space-y-4" noValidate>
        {result && <FormMessage tone={result.tone}>{result.text}</FormMessage>}
        <div className="grid gap-4 sm:grid-cols-2">
          <Field id="first_name" label="First name" defaultValue={firstName} autoComplete="given-name" error={errors?.field("first_name")} />
          <Field id="last_name" label="Last name" defaultValue={lastName} autoComplete="family-name" error={errors?.field("last_name")} />
        </div>
        <Button type="submit" disabled={pending}>
          {pending ? "Saving…" : "Save name"}
        </Button>
      </form>
    </Section>
  );
}

export function EmailForm({ email, verified }: { email: string; verified: boolean }) {
  const router = useRouter();
  const { errors, result, pending, onSubmit } = useSubmit(async (form) => {
    await api.put("/me/email", { email: form.get("email"), current_password: form.get("current_password") });
    router.refresh();
    return "Email updated. We have sent a confirmation link to the new address.";
  });

  return (
    <Section
      title="Email address"
      description={verified ? "Your email address is confirmed." : "Your email address is not confirmed yet."}
    >
      <form aria-label="Email address" onSubmit={onSubmit} className="space-y-4" noValidate>
        {result && <FormMessage tone={result.tone}>{result.text}</FormMessage>}
        <Field id="email" label="Email address" type="email" defaultValue={email} autoComplete="email" error={errors?.field("email")} />
        <Field
          id="email_current_password"
          name="current_password"
          label="Current password"
          type="password"
          autoComplete="current-password"
          hint="Needed to change your email address. You will need to confirm the new address."
          error={errors?.field("current_password")}
        />
        <Button type="submit" disabled={pending}>
          {pending ? "Saving…" : "Change email"}
        </Button>
      </form>
    </Section>
  );
}

export function PasswordForm() {
  const { errors, result, pending, onSubmit } = useSubmit(async (form) => {
    const res = await api.put<{ message: string }>("/me/password", {
      current_password: form.get("current_password"),
      password: form.get("password"),
      password_confirmation: form.get("password_confirmation"),
    });
    return res.message;
  });

  return (
    <Section title="Password" description="Changing your password signs you out on every other device.">
      <form aria-label="Password" onSubmit={onSubmit} className="space-y-4" noValidate>
        {result && <FormMessage tone={result.tone}>{result.text}</FormMessage>}
        <Field
          id="current_password"
          label="Current password"
          type="password"
          autoComplete="current-password"
          error={errors?.field("current_password")}
        />
        <Field
          id="password"
          label="New password"
          type="password"
          autoComplete="new-password"
          hint="At least 10 characters."
          error={errors?.field("password")}
        />
        <Field id="password_confirmation" label="Confirm new password" type="password" autoComplete="new-password" />
        <Button type="submit" disabled={pending}>
          {pending ? "Saving…" : "Change password"}
        </Button>
      </form>
    </Section>
  );
}

/** The account's time zone (M7.2, H20): mentorship times are shown in it. */
export function TimeZoneForm({ timeZone, zones }: { timeZone: string; zones: string[] }) {
  const { errors, result, pending, onSubmit } = useSubmit(async (form) => {
    await api.put("/me/time-zone", { time_zone: form.get("time_zone") });
    return "Your time zone has been saved.";
  });

  return (
    <Section title="Time zone" description="Mentorship times are shown in this time zone. Most people in Zambia use Africa/Lusaka.">
      <form aria-label="Time zone setting" onSubmit={onSubmit} className="space-y-4" noValidate>
        {result && <FormMessage tone={result.tone}>{result.text}</FormMessage>}
        <div className="space-y-1.5">
          <label htmlFor="time_zone" className="text-sm font-medium">
            Your time zone
          </label>
          <select id="time_zone" name="time_zone" defaultValue={timeZone} className="h-11 w-full rounded-md border bg-background px-2 text-sm" aria-invalid={errors?.field("time_zone") ? true : undefined}>
            {zones.map((z) => (
              <option key={z} value={z}>
                {z}
              </option>
            ))}
          </select>
          {errors?.field("time_zone") && <p className="text-sm text-destructive">{errors.field("time_zone")}</p>}
        </div>
        <Button type="submit" className="min-h-11" disabled={pending}>
          {pending ? "Saving…" : "Save time zone"}
        </Button>
      </form>
    </Section>
  );
}
