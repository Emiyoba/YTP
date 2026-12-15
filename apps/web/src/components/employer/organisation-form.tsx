"use client";

import { useRouter } from "next/navigation";
import { useState } from "react";

import { Field, FormMessage } from "@/components/forms/form-parts";
import { Button } from "@/components/ui/button";
import { Label } from "@/components/ui/label";
import { ApiError, api, describeError } from "@/lib/api-client";
import type { Organisation, ReferenceOption } from "@/lib/auth/types";
import { ORGANISATION_TYPES } from "@/lib/organisations";

type Values = {
  name: string;
  type: string;
  description: string;
  industry_id: string;
  province_id: string;
  town: string;
  website: string;
  contact_email: string;
  contact_phone: string;
};

const FIELDS: (keyof Values)[] = ["name", "type", "description", "industry_id", "province_id", "town", "website", "contact_email", "contact_phone"];
const select = "h-11 w-full rounded-md border bg-background px-2 text-sm";

/**
 * Creates an organisation (the creator becomes its owner) or lets an owner edit it (M3.1, D-102).
 * Verification comes later (M3.2); the profile can be completed and changed at any time.
 */
export function OrganisationForm({
  organisation,
  industries,
  provinces,
  defaultEmail,
}: {
  organisation?: Organisation;
  industries: ReferenceOption[];
  provinces: ReferenceOption[];
  defaultEmail?: string;
}) {
  const router = useRouter();
  const [values, setValues] = useState<Values>({
    name: organisation?.name ?? "",
    type: organisation?.type ?? "",
    description: organisation?.description ?? "",
    industry_id: organisation?.industry?.id ?? "",
    province_id: organisation?.province?.id ?? "",
    town: organisation?.town ?? "",
    website: organisation?.website ?? "",
    contact_email: organisation?.contact_email ?? defaultEmail ?? "",
    contact_phone: organisation?.contact_phone ?? "",
  });
  const [errors, setErrors] = useState<Record<string, string | undefined>>({});
  const [message, setMessage] = useState<{ tone: "error" | "success"; text: string } | null>(null);
  const [busy, setBusy] = useState(false);
  const set = (key: keyof Values) => (e: React.ChangeEvent<HTMLInputElement | HTMLSelectElement | HTMLTextAreaElement>) =>
    setValues((v) => ({ ...v, [key]: e.target.value }));

  // M3.2: fixed while under review, verified or suspended (the API refuses changes too).
  const locked = ["pending", "verified", "suspended"].includes(organisation?.verification?.status ?? "");

  async function submit() {
    setBusy(true);
    setErrors({});
    setMessage(null);
    const body = Object.fromEntries(FIELDS.map((k) => [k, values[k].trim() === "" && k !== "name" && k !== "type" && k !== "contact_email" ? null : values[k]]));
    try {
      if (organisation) {
        await api.patch(`/employer/organisations/${organisation.id}`, body);
        setMessage({ tone: "success", text: "Organisation details saved." });
        router.refresh();
      } else {
        const res = await api.post<{ data: Organisation }>("/employer/organisations", body);
        router.push(`/app/employer/organisations/${res.data.id}/profile`); // U7a: straight on to the details
      }
    } catch (e) {
      if (e instanceof ApiError && e.status === 422) {
        setErrors(Object.fromEntries([...FIELDS, "limit"].map((k) => [k, e.field(k)])));
        if (e.field("limit")) setMessage({ tone: "error", text: e.field("limit") as string });
      } else {
        setMessage({ tone: "error", text: describeError(e) });
      }
    } finally {
      setBusy(false);
    }
  }

  const err = (k: string) => (errors[k] ? { "aria-invalid": true as const, "aria-describedby": `${k}-error` } : {});
  const errorText = (k: string) =>
    errors[k] && (
      <p id={`${k}-error`} className="text-sm text-destructive">
        {errors[k]}
      </p>
    );

  return (
    <form
      aria-label={organisation ? "Organisation details" : "Create an organisation"}
      className="space-y-4 rounded-xl border bg-card p-5"
      noValidate
      onSubmit={(e) => {
        e.preventDefault();
        void submit();
      }}
    >
      <div role="status" aria-live="polite" aria-label="Organisation form status">
        {message && <FormMessage tone={message.tone}>{message.text}</FormMessage>}
      </div>
      <Field id="name" label="Organisation name" value={values.name} maxLength={150} error={errors.name} onChange={set("name")} />
      <div className="space-y-1.5">
        <Label htmlFor="type">Type of organisation</Label>
        <select id="type" value={values.type} onChange={set("type")} className={select} disabled={locked} {...err("type")}>
          <option value="">Choose a type</option>
          {ORGANISATION_TYPES.map((t) => (
            <option key={t.value} value={t.value}>
              {t.label}
            </option>
          ))}
        </select>
        {errorText("type")}
        {locked && (
          <p className="text-sm text-muted-foreground">
            The name and type stay as they were checked while the organisation is waiting for review or verified.
          </p>
        )}
      </div>
      <div className="space-y-1.5">
        <Label htmlFor="description">About the organisation (optional)</Label>
        <textarea id="description" value={values.description} maxLength={3000} rows={4} onChange={set("description")} className="w-full rounded-md border bg-background px-3 py-2 text-sm" {...err("description")} />
        {errorText("description")}
      </div>
      <div className="grid gap-4 sm:grid-cols-2">
        <div className="space-y-1.5">
          <Label htmlFor="industry_id">Industry (optional)</Label>
          <select id="industry_id" value={values.industry_id} onChange={set("industry_id")} className={select} {...err("industry_id")}>
            <option value="">Not specified</option>
            {industries.map((i) => (
              <option key={i.id} value={i.id}>
                {i.name}
              </option>
            ))}
          </select>
          {errorText("industry_id")}
        </div>
        <div className="space-y-1.5">
          <Label htmlFor="province_id">Province (optional)</Label>
          <select id="province_id" value={values.province_id} onChange={set("province_id")} className={select} {...err("province_id")}>
            <option value="">Not specified</option>
            {provinces.map((p) => (
              <option key={p.id} value={p.id}>
                {p.name}
              </option>
            ))}
          </select>
          {errorText("province_id")}
        </div>
      </div>
      <div className="grid gap-4 sm:grid-cols-2">
        <Field id="town" label="Town or city (optional)" value={values.town} maxLength={100} error={errors.town} onChange={set("town")} />
        <Field id="website" label="Website (optional)" value={values.website} maxLength={255} placeholder="https://" error={errors.website} onChange={set("website")} />
      </div>
      <div className="grid gap-4 sm:grid-cols-2">
        <Field id="contact_email" label="Contact email" type="email" value={values.contact_email} maxLength={254} error={errors.contact_email} onChange={set("contact_email")} />
        <Field id="contact_phone" label="Contact phone (optional)" inputMode="tel" value={values.contact_phone} maxLength={20} error={errors.contact_phone} onChange={set("contact_phone")} />
      </div>
      <Button type="submit" className="min-h-11" disabled={busy}>
        {busy ? "Saving…" : organisation ? "Save details" : "Create organisation"}
      </Button>
    </form>
  );
}
