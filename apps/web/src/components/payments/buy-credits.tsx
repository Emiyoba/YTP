"use client";

import { useRouter } from "next/navigation";
import { useState } from "react";

import { FormMessage } from "@/components/forms/form-parts";
import { Button } from "@/components/ui/button";
import { Label } from "@/components/ui/label";
import { ApiError, api, describeError } from "@/lib/api-client";
import type { CountryOption } from "@/lib/auth/types";
import { newIdempotencyKey, type PackageList, type PaymentSummary } from "@/lib/payments";
import { cn } from "@/lib/utils";

/**
 * Buying a credit package (M4.6, D-122; F2, F3). The person confirms the country they pay from:
 * kwacha in Zambia, US dollars elsewhere. YTP may suggest it, never decides it. The price shown comes
 * from the API, and the API charges the price it holds, never one sent from here.
 */
export function BuyCredits({ base, countries, initial }: { base: string; countries: CountryOption[]; initial: PackageList }) {
  const router = useRouter();
  const [list, setList] = useState(initial);
  const [country, setCountry] = useState(initial.country ?? "");
  const [chosen, setChosen] = useState<string | null>(null);
  const [accepted, setAccepted] = useState(false);
  const [key] = useState(newIdempotencyKey);
  const [loading, setLoading] = useState(false);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [fieldErrors, setFieldErrors] = useState<Record<string, string | undefined>>({});

  async function chooseCountry(code: string) {
    setCountry(code);
    setChosen(null);
    setError(null);
    if (!code) return;
    setLoading(true);
    try {
      setList(await api.get<PackageList>(`/credits/packages?country=${encodeURIComponent(code)}`));
    } catch (e) {
      setError(describeError(e));
    } finally {
      setLoading(false);
    }
  }

  async function submit(event: React.FormEvent) {
    event.preventDefault();
    setError(null);
    setFieldErrors({});
    const missing: Record<string, string> = {};
    if (!country) missing.country = "Choose the country you are paying from.";
    if (!chosen) missing.package = "Choose a package.";
    if (!accepted) missing.accept_terms = "Confirm that you understand credits are non-refundable.";
    if (Object.keys(missing).length > 0) {
      setFieldErrors(missing);
      return;
    }
    setBusy(true);
    try {
      const res = await api.post<{ data: PaymentSummary }>("/me/credits/purchases", { package: chosen, country, accept_terms: true, idempotency_key: key });
      router.push(`${base}/payments/${res.data.id}`);
    } catch (e) {
      if (e instanceof ApiError && Object.keys(e.errors).length > 0) {
        setFieldErrors({ country: e.field("country"), package: e.field("package"), accept_terms: e.field("accept_terms") });
      } else {
        setError(describeError(e));
      }
      setBusy(false);
    }
  }

  const priced = country !== "" && list.currency !== null;

  return (
    <form onSubmit={submit} aria-label="Buy a credit package" className="space-y-6" noValidate>
      <div className="space-y-1.5">
        <Label htmlFor="country">Country you are paying from</Label>
        <select
          id="country"
          value={country}
          onChange={(e) => void chooseCountry(e.target.value)}
          aria-invalid={fieldErrors.country ? true : undefined}
          aria-describedby={["country-hint", fieldErrors.country ? "country-error" : ""].filter(Boolean).join(" ")}
          className="h-11 w-full rounded-md border bg-background px-2 text-sm sm:max-w-sm"
        >
          <option value="">Choose a country</option>
          {countries.map((c) => (
            <option key={c.iso_alpha2} value={c.iso_alpha2}>
              {c.name}
            </option>
          ))}
        </select>
        <p id="country-hint" className="text-xs text-muted-foreground">
          {list.currency_rule}
          {initial.suggested_country && " We suggested a country from your profile; change it if it is wrong."}
        </p>
        {fieldErrors.country && (
          <p id="country-error" className="text-sm text-destructive">
            {fieldErrors.country}
          </p>
        )}
      </div>

      <fieldset className="space-y-3" aria-describedby={fieldErrors.package ? "package-error" : undefined} aria-busy={loading}>
        <legend className="text-sm font-medium">Package</legend>
        {!priced ? (
          <p className="text-sm text-muted-foreground">Choose your country to see prices.</p>
        ) : list.packages.length === 0 ? (
          <p className="text-sm text-muted-foreground">No packages are available right now.</p>
        ) : (
          <ul className="grid gap-3 sm:grid-cols-2">
            {list.packages.map((p) => (
              <li key={p.code}>
                <label
                  className={cn(
                    "flex min-h-11 cursor-pointer items-start gap-3 rounded-xl border bg-card p-4",
                    chosen === p.code && "border-primary ring-2 ring-primary/30",
                  )}
                >
                  <input
                    type="radio"
                    name="package"
                    value={p.code}
                    checked={chosen === p.code}
                    onChange={() => setChosen(p.code)}
                    className="mt-1 size-4"
                  />
                  <span>
                    <span className="block font-medium">{p.name}</span>
                    <span className="block text-sm text-muted-foreground">{p.credits} credits</span>
                    <span className="mt-1 block text-lg font-semibold tabular-nums">{p.price?.display}</span>
                  </span>
                </label>
              </li>
            ))}
          </ul>
        )}
        {fieldErrors.package && (
          <p id="package-error" className="text-sm text-destructive">
            {fieldErrors.package}
          </p>
        )}
      </fieldset>

      <div className="space-y-1.5">
        <label className="flex min-h-11 items-start gap-3 text-sm">
          <input
            type="checkbox"
            checked={accepted}
            onChange={(e) => setAccepted(e.target.checked)}
            aria-invalid={fieldErrors.accept_terms ? true : undefined}
            aria-describedby={fieldErrors.accept_terms ? "accept-error" : undefined}
            className="mt-0.5 size-4"
          />
          <span>I understand that {list.about.charAt(0).toLowerCase() + list.about.slice(1)}</span>
        </label>
        {fieldErrors.accept_terms && (
          <p id="accept-error" className="text-sm text-destructive">
            {fieldErrors.accept_terms}
          </p>
        )}
      </div>

      {error && <FormMessage tone="error">{error}</FormMessage>}
      <Button type="submit" disabled={busy} className="min-h-11 px-6">
        {busy ? "Starting payment…" : "Continue to payment"}
      </Button>
    </form>
  );
}
