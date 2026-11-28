import type { Metadata } from "next";

import { ComingSoonModule } from "@/components/app/coming-soon";
import { WorkspaceHeading } from "@/components/app/workspace-shell";
import { comingSoon } from "@/lib/talent-nav";

const content = comingSoon.marketplace;

export const metadata: Metadata = { title: content.title };

/** Talent workspace module, not available yet (D-031). Access is checked by the talent layout. */
export default function TalentMarketplacePage() {
  return (
    <>
      <WorkspaceHeading title={content.title} intro="Coming soon" />
      <ComingSoonModule intro={content.intro} features={content.features} />
    </>
  );
}
