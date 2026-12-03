import Link from "next/link";

import { OrganisationMark } from "@/components/opportunities/organisation-mark";
import { Badge } from "@/components/ui/badge";
import type { OpportunitySummary } from "@/lib/auth/types";
import { employmentText, payText, placeText } from "@/lib/opportunities";
import { formatDay } from "@/lib/organisations";

/** One opportunity in a list (M3.4): organisation, verification, place, pay, closing date and status. */
export function OpportunityCard({
  opportunity: o,
}: {
  opportunity: OpportunitySummary;
}) {
  const pay = payText(o);
  return (
    <Link
      href={`/opportunities/${o.id}`}
      className="block rounded-xl border bg-card p-5 transition-colors hover:border-primary"
    >
      <div className="flex flex-wrap items-start justify-between gap-2">
        <div className="flex min-w-0 items-start gap-3">
          <OrganisationMark organisation={o.organisation} />
          <div className="min-w-0">
            <h3 className="font-semibold break-words text-brand-navy">
              {o.title}
            </h3>
            <p className="text-sm">
              {o.organisation.name}
              {o.organisation.verified_at && (
                <span className="text-emerald-800 dark:text-emerald-300">
                  {" "}
                  · Verified organisation
                </span>
              )}
            </p>
          </div>
        </div>
        <div className="flex flex-wrap gap-1">
          <Badge variant="outline">
            {o.type === "internship" ? "Internship" : "Job"}
          </Badge>
          {o.status === "closed" && <Badge variant="destructive">Closed</Badge>}
        </div>
      </div>
      <p className="mt-2 text-sm text-muted-foreground">
        {[placeText(o), employmentText(o.employment_type)]
          .filter(Boolean)
          .join(" · ")}
      </p>
      <p className="mt-1 text-sm">
        {pay && (
          <span className={o.is_paid === false ? "font-semibold" : undefined}>
            {pay}
          </span>
        )}
        {pay && o.closing_date && " · "}
        {o.closing_date &&
          (o.status === "open"
            ? `Closes ${formatDay(o.closing_date)}`
            : `Closed ${formatDay(o.closing_date)}`)}
      </p>
    </Link>
  );
}
