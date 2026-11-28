"use client";

import { useRouter } from "next/navigation";
import { useState, type FormEvent, type KeyboardEvent } from "react";

import { Field, FormMessage } from "@/components/forms/form-parts";
import { Button } from "@/components/ui/button";
import { Label } from "@/components/ui/label";
import { ApiError, api, describeError } from "@/lib/api-client";
import type { ReferenceOption, TalentProfile } from "@/lib/auth/types";

export const categories = [
  { value: "student", label: "Student" },
  { value: "intern", label: "Intern" },
  { value: "graduate", label: "Graduate" },
  { value: "professional", label: "Professional" },
] as const;

export const availabilityOptions = [
  { value: "immediately", label: "Immediately" },
  { value: "within_1_month", label: "Within 1 month" },
  { value: "within_3_months", label: "Within 3 months" },
  { value: "not_available", label: "Not available at the moment" },
] as const;

export const openToOptions = [
  { value: "jobs", label: "Jobs" },
  { value: "internships", label: "Internships" },
  { value: "attachments", label: "Attachments" },
  { value: "volunteering", label: "Volunteering" },
] as const;

const BIO_MAX = 2000;
const MAX_INDUSTRIES = 5;
const MAX_INTERESTS = 10;

/**
 * Personal profile (M2 Stage 2). Incomplete profiles can be saved and finished
 * later. Visibility is not part of this form: it changes only in Privacy.
 */
export function PersonalProfileForm({
  profile,
  provinces,
  industries,
}: {
  profile: TalentProfile | null;
  provinces: ReferenceOption[];
  industries: ReferenceOption[];
}) {
  const router = useRouter();
  const [errors, setErrors] = useState<ApiError | null>(null);
  const [message, setMessage] = useState<{ tone: "success" | "error"; text: string } | null>(null);
  const [pending, setPending] = useState(false);
  const [bioLength, setBioLength] = useState(profile?.bio?.length ?? 0);
  const [interests, setInterests] = useState<string[]>(profile?.career_interests ?? []);
  const [interestDraft, setInterestDraft] = useState("");
  const [chosenIndustries, setChosenIndustries] = useState<string[]>(profile?.industries.map((i) => i.id) ?? []);

  // Keep an already-saved (now inactive) province or industry selectable for this user.
  const provinceOptions =
    profile?.province && !provinces.some((p) => p.id === profile.province!.id)
      ? [...provinces, { id: profile.province.id, slug: "", name: `${profile.province.name} (no longer listed)` }]
      : provinces;
  const industryOptions = [
    ...industries,
    ...(profile?.industries ?? [])
      .filter((i) => !industries.some((x) => x.id === i.id))
      .map((i) => ({ id: i.id, slug: "", name: `${i.name} (no longer listed)` })),
  ];

  const err = (field: string) =>
    errors?.field(field) ?? Object.entries(errors?.errors ?? {}).find(([k]) => k.startsWith(`${field}.`))?.[1][0];

  function addInterest() {
    const value = interestDraft.trim();
    if (!value) return;
    if (interests.some((i) => i.toLowerCase() === value.toLowerCase())) {
      setInterestDraft("");
      return;
    }
    if (interests.length >= MAX_INTERESTS) return;
    setInterests([...interests, value]);
    setInterestDraft("");
  }

  function onInterestKey(event: KeyboardEvent<HTMLInputElement>) {
    if (event.key === "Enter") {
      event.preventDefault();
      addInterest();
    }
  }

  function toggleIndustry(id: string) {
    setChosenIndustries((current) =>
      current.includes(id) ? current.filter((x) => x !== id) : current.length >= MAX_INDUSTRIES ? current : [...current, id],
    );
  }

  async function onSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const form = new FormData(event.currentTarget);
    setPending(true);
    setErrors(null);
    setMessage(null);
    try {
      await api.put("/me/talent-profile", {
        category: form.get("category"),
        headline: form.get("headline"),
        bio: form.get("bio"),
        province_id: form.get("province_id") || null,
        town: form.get("town"),
        availability: form.get("availability"),
        availability_note: form.get("availability_note"),
        open_to: form.getAll("open_to"),
        industries: chosenIndustries,
        career_interests: interests,
      });
      setMessage({ tone: "success", text: "Your profile has been saved. You can come back and add more at any time." });
      router.refresh();
    } catch (e) {
      if (e instanceof ApiError && e.status === 422) {
        setErrors(e);
        setMessage({ tone: "error", text: "Please correct the highlighted fields." });
      } else {
        setMessage({ tone: "error", text: describeError(e) });
      }
    } finally {
      setPending(false);
    }
  }

  return (
    <form aria-label="Personal profile" onSubmit={onSubmit} className="space-y-6" noValidate>
      {message && <FormMessage tone={message.tone}>{message.text}</FormMessage>}
      <p className="text-sm text-muted-foreground">
        Only your career stage and availability are required. Your profile stays private unless you change it in{" "}
        <a href="/app/talent/profile/privacy" className="text-primary underline underline-offset-2">
          Privacy
        </a>
        .
      </p>

      <fieldset className="space-y-2" aria-describedby={err("category") ? "category-error" : undefined}>
        <legend className="text-sm font-medium">Career stage (required)</legend>
        <div className="grid gap-2 sm:grid-cols-4">
          {categories.map((c) => (
            <label key={c.value} className="flex items-center gap-2 rounded-lg border p-3 text-sm has-checked:border-primary">
              <input type="radio" name="category" value={c.value} defaultChecked={profile?.category === c.value} className="size-4 accent-primary" />
              {c.label}
            </label>
          ))}
        </div>
        {err("category") && <p id="category-error" className="text-sm text-destructive">{err("category")}</p>}
      </fieldset>

      <Field id="headline" label="Headline" maxLength={120} defaultValue={profile?.headline ?? ""} hint="For example: Statistics graduate interested in health data." error={err("headline")} />

      <div className="space-y-1.5">
        <Label htmlFor="bio">Biography</Label>
        <textarea
          id="bio"
          name="bio"
          rows={6}
          maxLength={BIO_MAX}
          defaultValue={profile?.bio ?? ""}
          onChange={(e) => setBioLength(e.target.value.length)}
          aria-describedby={`bio-count${err("bio") ? " bio-error" : ""}`}
          aria-invalid={err("bio") ? true : undefined}
          className="w-full rounded-md border bg-background p-2 text-sm"
        />
        <p id="bio-count" className="text-xs text-muted-foreground">
          {bioLength} of {BIO_MAX} characters
        </p>
        {err("bio") && <p id="bio-error" className="text-sm text-destructive">{err("bio")}</p>}
      </div>

      <div className="grid gap-4 sm:grid-cols-2">
        <div className="space-y-1.5">
          <Label htmlFor="province_id">Province</Label>
          <select id="province_id" name="province_id" defaultValue={profile?.province?.id ?? ""} className="h-10 w-full rounded-md border bg-background px-2 text-sm" aria-invalid={err("province_id") ? true : undefined}>
            <option value="">Not specified</option>
            {provinceOptions.map((p) => (
              <option key={p.id} value={p.id}>{p.name}</option>
            ))}
          </select>
          {err("province_id") && <p className="text-sm text-destructive">{err("province_id")}</p>}
        </div>
        <Field id="town" label="Town or city" maxLength={100} defaultValue={profile?.town ?? ""} error={err("town")} />
      </div>

      <fieldset className="space-y-2" aria-describedby={err("availability") ? "availability-error" : undefined}>
        <legend className="text-sm font-medium">Availability (required)</legend>
        <div className="grid gap-2 sm:grid-cols-2">
          {availabilityOptions.map((a) => (
            <label key={a.value} className="flex items-center gap-2 rounded-lg border p-3 text-sm has-checked:border-primary">
              <input type="radio" name="availability" value={a.value} defaultChecked={profile?.availability === a.value} className="size-4 accent-primary" />
              {a.label}
            </label>
          ))}
        </div>
        {err("availability") && <p id="availability-error" className="text-sm text-destructive">{err("availability")}</p>}
      </fieldset>
      <Field id="availability_note" label="Availability note (optional)" maxLength={200} defaultValue={profile?.availability_note ?? ""} error={err("availability_note")} />

      <fieldset className="space-y-2">
        <legend className="text-sm font-medium">I am open to</legend>
        <div className="flex flex-wrap gap-2">
          {openToOptions.map((o) => (
            <label key={o.value} className="flex items-center gap-2 rounded-lg border px-3 py-2 text-sm has-checked:border-primary">
              <input type="checkbox" name="open_to" value={o.value} defaultChecked={profile?.open_to.includes(o.value)} className="size-4 accent-primary" />
              {o.label}
            </label>
          ))}
        </div>
      </fieldset>

      <fieldset className="space-y-2" aria-describedby="industries-hint">
        <legend className="text-sm font-medium">Preferred industries</legend>
        <p id="industries-hint" className="text-xs text-muted-foreground">
          Choose up to {MAX_INDUSTRIES} ({chosenIndustries.length} chosen).
        </p>
        <div className="grid gap-2 sm:grid-cols-2">
          {industryOptions.map((i) => {
            const checked = chosenIndustries.includes(i.id);
            return (
              <label key={i.id} className="flex items-center gap-2 rounded-lg border px-3 py-2 text-sm has-checked:border-primary">
                <input
                  type="checkbox"
                  checked={checked}
                  disabled={!checked && chosenIndustries.length >= MAX_INDUSTRIES}
                  onChange={() => toggleIndustry(i.id)}
                  className="size-4 accent-primary"
                />
                {i.name}
              </label>
            );
          })}
        </div>
        {err("industries") && <p className="text-sm text-destructive">{err("industries")}</p>}
      </fieldset>

      <fieldset className="space-y-2" aria-describedby="interests-hint">
        <legend className="text-sm font-medium">Career interests</legend>
        <p id="interests-hint" className="text-xs text-muted-foreground">
          Roles you would like to work in. Up to {MAX_INTERESTS}.
        </p>
        {interests.length > 0 && (
          <ul className="flex flex-wrap gap-2" aria-label="Your career interests">
            {interests.map((interest) => (
              <li key={interest} className="flex items-center gap-1 rounded-full border bg-secondary px-3 py-1 text-sm">
                {interest}
                <button
                  type="button"
                  onClick={() => setInterests(interests.filter((x) => x !== interest))}
                  className="ml-1 rounded-full px-1 text-muted-foreground hover:text-foreground"
                  aria-label={`Remove ${interest}`}
                >
                  ×
                </button>
              </li>
            ))}
          </ul>
        )}
        <div className="flex gap-2">
          <label htmlFor="interest-draft" className="sr-only">Add a career interest</label>
          <input
            id="interest-draft"
            value={interestDraft}
            maxLength={80}
            onChange={(e) => setInterestDraft(e.target.value)}
            onKeyDown={onInterestKey}
            disabled={interests.length >= MAX_INTERESTS}
            placeholder="For example: Data analyst"
            className="h-10 flex-1 rounded-md border bg-background px-3 text-sm"
          />
          <Button type="button" variant="outline" onClick={addInterest} disabled={interests.length >= MAX_INTERESTS}>
            Add
          </Button>
        </div>
        {err("career_interests") && <p className="text-sm text-destructive">{err("career_interests")}</p>}
      </fieldset>

      <Button type="submit" size="lg" className="h-10" disabled={pending}>
        {pending ? "Saving…" : "Save profile"}
      </Button>
    </form>
  );
}
