import type { ReactNode } from "react";
import Link from "next/link";

import { ClosingCountdown } from "@/components/opportunities/closing-countdown";
import { OrganisationMark } from "@/components/opportunities/organisation-mark";
import { Badge } from "@/components/ui/badge";
import type { OpportunitySummary } from "@/lib/auth/types";
import { employmentText, payText, placeText } from "@/lib/opportunities";
import { isClosingSoon, isNew, postedText } from "@/lib/opportunity-time";

/**
 * One opportunity in a list (M3.4, D-109): organisation and logo, labels (new, closing soon,
 * remote, unpaid, closed), place, pay, openings, when it was posted and the time left.
 */
/** `note`: a line shown inside the card, at the bottom, such as why it was recommended (U6c). */
export function OpportunityCard({ opportunity: o, note }: { opportunity: OpportunitySummary; note?: ReactNode }) {
  const pay = payText(o);
  const open = o.status === "open";
  return (
    <Link href={`/opportunities/${o.id}`} className="flex h-full flex-col gap-3 rounded-xl border bg-card p-5 transition-colors hover:border-primary">
      <div className="flex items-start gap-3">
        <OrganisationMark organisation={o.organisation} />
        <div className="min-w-0">
          <h3 className="font-semibold break-words text-brand-navy">{o.title}</h3>
          <p className="text-sm break-words">
            {o.organisation.name}
            {o.organisation.verified_at && <span className="text-emerald-800 dark:text-emerald-300"> · Verified</span>}
          </p>
        </div>
      </div>
      <div className="flex flex-wrap gap-1">
        <Badge variant="outline">{o.type === "internship" ? "Internship" : "Job"}</Badge>
        {open && isNew(o.published_at) && <Badge>New</Badge>}
        {open && isClosingSoon(o.closes_at) && <Badge variant="outline" className="border-amber-600 text-amber-800 dark:text-amber-300">Closing soon</Badge>}
        {o.work_arrangement === "remote" && <Badge variant="outline">Remote</Badge>}
        {o.type === "internship" && o.is_paid === false && <Badge variant="outline">Unpaid</Badge>}
        {!open && <Badge variant="destructive">Closed</Badge>}
      </div>
      <p className="text-sm text-muted-foreground">{[placeText(o), employmentText(o.employment_type)].filter(Boolean).join(" · ")}</p>
      <p className="text-sm">
        {[pay, o.openings ? `${o.openings} ${o.openings === 1 ? "opening" : "openings"}` : null].filter(Boolean).join(" · ")}
      </p>
      <div className="mt-auto space-y-0.5 border-t pt-3 text-sm">
        {o.closes_at && <ClosingCountdown closesAt={o.closes_at} className="block" />}
        {o.published_at && <p className="text-xs text-muted-foreground">{postedText(o.published_at)}</p>}
      </div>
      {note && <p className="rounded-md bg-secondary px-3 py-2 text-sm text-secondary-foreground">{note}</p>}
    </Link>
  );
}
