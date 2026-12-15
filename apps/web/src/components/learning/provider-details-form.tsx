"use client";

import { useState, type FormEvent } from "react";

import { Field, FormMessage } from "@/components/forms/form-parts";
import { Button } from "@/components/ui/button";
import { Label } from "@/components/ui/label";
import { ApiError, describeError } from "@/lib/api-client";

type Result = { tone: "success" | "error"; text: string } | null;

/**
 * The public name and description of a learning provider (M8.2). Used by trainers and organisations.
 * `formName` must differ from the field labels (distinct form names).
 */
export function ProviderDetailsForm({
  formName,
  idPrefix,
  initial,
  submitLabel,
  pendingLabel,
  onSave,
}: {
  formName: string;
  idPrefix: string;
  initial: { public_name: string; about: string | null };
  submitLabel: string;
  pendingLabel: string;
  onSave: (data: { public_name: string; about: string | null }) => Promise<string>;
}) {
  const [errors, setErrors] = useState<ApiError | null>(null);
  const [result, setResult] = useState<Result>(null);
  const [pending, setPending] = useState(false);

  async function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    const about = String(form.get(`${idPrefix}-about`) ?? "").trim();
    setPending(true);
    setErrors(null);
    setResult(null);
    try {
      setResult({ tone: "success", text: await onSave({ public_name: String(form.get(`${idPrefix}-name`) ?? "").trim(), about: about === "" ? null : about }) });
    } catch (e) {
      if (e instanceof ApiError && e.status === 422) {
        setErrors(e);
        setResult({ tone: "error", text: e.field("public_name") ?? e.field("about") ?? describeError(e) });
      } else setResult({ tone: "error", text: describeError(e) });
    } finally {
      setPending(false);
    }
  }

  return (
    <form aria-label={formName} onSubmit={onSubmit} className="space-y-4" noValidate>
      {result && <FormMessage tone={result.tone}>{result.text}</FormMessage>}
      <Field
        id={`${idPrefix}-name`}
        label="Name shown to learners"
        defaultValue={initial.public_name}
        maxLength={120}
        required
        error={errors?.field("public_name")}
        hint="2 to 120 characters. It appears on your course pages."
        inputClassName="min-h-11"
      />
      <div className="space-y-1.5">
        <Label htmlFor={`${idPrefix}-about`}>About (optional)</Label>
        <textarea
          id={`${idPrefix}-about`}
          name={`${idPrefix}-about`}
          defaultValue={initial.about ?? ""}
          maxLength={1000}
          rows={4}
          aria-describedby={`${idPrefix}-about-hint`}
          className="w-full rounded-md border bg-background px-3 py-2 text-sm"
        />
        <p id={`${idPrefix}-about-hint`} className="text-xs text-muted-foreground">
          Up to 1,000 characters: who you are and what you teach.
        </p>
      </div>
      <Button type="submit" className="min-h-11" disabled={pending}>
        {pending ? pendingLabel : submitLabel}
      </Button>
    </form>
  );
}
