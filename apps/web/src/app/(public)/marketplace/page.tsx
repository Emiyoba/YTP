import type { Metadata } from "next";
import { BadgeCheckIcon, LayersIcon, MessageSquareIcon, StarIcon, StoreIcon, WalletIcon } from "lucide-react";

import { ComingSoonNotice, FeatureGrid } from "@/components/site/feature-grid";
import { PageHero } from "@/components/site/page-hero";

export const metadata: Metadata = { title: "Marketplace" };

export default function MarketplacePage() {
  return (
    <>
      <PageHero
        eyebrow="Skills Marketplace"
        status="Coming soon"
        title="Earn from your skills"
        description="Offer services such as design, writing, tutoring and technical work to clients who need them."
      />
      <FeatureGrid
        heading="What you will be able to do"
        features={[
          { icon: StoreIcon, title: "List your services", description: "Describe what you offer, your price and delivery time." },
          { icon: LayersIcon, title: "Browse services", description: "Clients can find young professionals by skill." },
          { icon: MessageSquareIcon, title: "Agree on the work", description: "Discuss requirements before an order starts." },
          { icon: WalletIcon, title: "Get paid securely", description: "Payments are verified before work is marked as paid." },
          { icon: StarIcon, title: "Build a reputation", description: "Reviews from completed work help you get more." },
          { icon: BadgeCheckIcon, title: "Clear fees", description: "A platform commission applies only to completed transactions." },
        ]}
      />
      <ComingSoonNotice module="The Skills Marketplace" />
    </>
  );
}
