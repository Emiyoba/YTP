import type { OpportunityOrganisation } from "@/lib/auth/types";
import { cn } from "@/lib/utils";

/** An organisation's checked logo, or its first letter when it has none (M3.4). Decorative next to its name. */
export function OrganisationMark({ organisation, size = "sm" }: { organisation: Pick<OpportunityOrganisation, "name" | "logo_url">; size?: "sm" | "lg" }) {
  const box = size === "lg" ? "size-16 text-2xl" : "size-11 text-lg";
  return organisation.logo_url ? (
    // eslint-disable-next-line @next/next/no-img-element -- a checked image served by the API
    <img src={organisation.logo_url} alt="" className={cn(box, "shrink-0 rounded-lg border bg-white object-contain")} />
  ) : (
    <div aria-hidden="true" className={cn(box, "flex shrink-0 items-center justify-center rounded-lg border bg-secondary font-bold text-brand-navy")}>
      {organisation.name.charAt(0).toUpperCase()}
    </div>
  );
}
