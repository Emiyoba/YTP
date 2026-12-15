import { Suspense } from "react";

import { HomeContent, LatestSection, LatestSectionLoading, type LatestOpportunities } from "@/components/site/home";
import { searchOpportunities } from "@/lib/opportunities";

/** The three newest open opportunities, from the same public list as /opportunities. */
async function Latest() {
  const result = await searchOpportunities("?sort=newest");
  const latest: LatestOpportunities =
    result.status === "ok" ? { status: "ok", items: result.data.data.slice(0, 3), total: result.data.meta.total } : { status: "error" };
  return <LatestSection latest={latest} />;
}

/**
 * Public home page (U8, D-220 V4). The hero, pathways and promises are static; the latest
 * opportunities stream in under Suspense (Cache Components), so nothing here is invented.
 */
export default function HomePage() {
  return (
    <HomeContent
      latest={
        <Suspense fallback={<LatestSectionLoading />}>
          <Latest />
        </Suspense>
      }
    />
  );
}
