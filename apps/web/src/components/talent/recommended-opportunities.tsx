import Link from "next/link";

import { OpportunityCard } from "@/components/opportunities/opportunity-card";
import type { RecommendationsResponse } from "@/lib/auth/types";

/** Why the list is empty, and what to do about it (M3.10.3, D-134 T5, T6). */
export const RECOMMENDATION_EMPTY: Record<Exclude<RecommendationsResponse["state"], "ready">, { title: string; text: string; href: string; link: string }> = {
  off: {
    title: "Recommendations are off",
    text: "You turned off recommendations from your Talent Profile.",
    href: "/app/talent/jobs/alerts",
    link: "Turn them on in Job alerts",
  },
  no_profile: {
    title: "Create your Talent Profile to get recommendations",
    text: "YTP suggests opportunities that match the work you are open to, your province, and your skills or career interests.",
    href: "/app/talent/profile",
    link: "Create your Talent Profile",
  },
  incomplete: {
    title: "Add a little more to your profile",
    text: "Choose the kind of work you are open to, and add your skills or career interests, so YTP can suggest opportunities for you.",
    href: "/app/talent/profile",
    link: "Update your Talent Profile",
  },
};

/**
 * "Recommended for you" in Jobs & Internships (M3.10.3): open opportunities that match the young
 * person's Talent Profile, best first, each with the reason it was suggested. Only they see it.
 */
export function RecommendedOpportunities({
  result,
  limit,
  moreHref,
}: {
  result: RecommendationsResponse;
  /** Show only the best few (the Talent overview, U4). */
  limit?: number;
  /** Where the full list is, shown when some were left out. */
  moreHref?: string;
}) {
  const shown = limit === undefined ? result.data : result.data.slice(0, limit);
  const empty = result.state === "ready" ? null : RECOMMENDATION_EMPTY[result.state];
  return (
    <section aria-labelledby="recommended-heading" className="space-y-3">
      <div className="flex flex-wrap items-baseline justify-between gap-2">
        <h2 id="recommended-heading" className="text-lg font-semibold text-brand-navy">
          Recommended for you
        </h2>
        <p className="text-sm text-muted-foreground">From your Talent Profile. Only you see this.</p>
      </div>
      {empty ? (
        <div className="rounded-xl border border-dashed p-6 text-center">
          <p className="font-medium">{empty.title}</p>
          <p className="mt-1 text-sm text-muted-foreground">{empty.text}</p>
          <Link href={empty.href} className="mt-3 inline-flex min-h-11 items-center text-sm font-medium text-primary underline underline-offset-2">
            {empty.link}
          </Link>
        </div>
      ) : result.data.length === 0 ? (
        <div className="rounded-xl border border-dashed p-6 text-center">
          <p className="font-medium">No matches right now</p>
          <p className="mt-1 text-sm text-muted-foreground">
            When an opportunity matching your profile is published, you will see it here and in your notifications straight away.
          </p>
        </div>
      ) : (
        <ul className="grid gap-4 md:grid-cols-2" aria-label="Recommended opportunities">
          {shown.map((o) => (
            <li key={o.id} className="space-y-1">
              <OpportunityCard opportunity={o} />
              <p className="px-1 text-sm text-muted-foreground">{o.reason}</p>
            </li>
          ))}
        </ul>
      )}
      {moreHref && shown.length < result.data.length && (
        <Link href={moreHref} className="inline-flex min-h-11 items-center text-sm font-medium text-primary underline underline-offset-2">
          See all {result.data.length} recommendations
        </Link>
      )}
    </section>
  );
}
