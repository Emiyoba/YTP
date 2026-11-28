import type { Metadata } from "next";
import { CalendarIcon, CompassIcon, MessageCircleIcon, TargetIcon, UserCheckIcon, UsersIcon } from "lucide-react";

import { ComingSoonNotice, FeatureGrid } from "@/components/site/feature-grid";
import { PageHero } from "@/components/site/page-hero";

export const metadata: Metadata = { title: "Mentorship" };

export default function MentorshipPage() {
  return (
    <>
      <PageHero
        eyebrow="Mentorship"
        status="Coming soon"
        title="Learn from people who have done it"
        description="Connect with experienced professionals for career guidance, feedback and support."
      />
      <FeatureGrid
        heading="What you will be able to do"
        features={[
          { icon: UsersIcon, title: "Find a mentor", description: "Browse mentors by industry and expertise." },
          { icon: UserCheckIcon, title: "Approved mentors", description: "Mentors are reviewed before they can take requests." },
          { icon: CalendarIcon, title: "Book sessions", description: "Request and schedule mentorship sessions." },
          { icon: TargetIcon, title: "Set goals", description: "Agree on goals and track your progress." },
          { icon: MessageCircleIcon, title: "Get feedback", description: "Receive advice on your CV, applications and plans." },
          { icon: CompassIcon, title: "Become a mentor", description: "Professionals will be able to apply to mentor." },
        ]}
      />
      <ComingSoonNotice module="Mentorship" />
    </>
  );
}
