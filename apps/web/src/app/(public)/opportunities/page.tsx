import type { Metadata } from "next";
import { BellIcon, BriefcaseIcon, FileTextIcon, GraduationCapIcon, SearchIcon, ShieldCheckIcon } from "lucide-react";

import { ComingSoonNotice, FeatureGrid } from "@/components/site/feature-grid";
import { PageHero } from "@/components/site/page-hero";

export const metadata: Metadata = { title: "Opportunities" };

export default function OpportunitiesPage() {
  return (
    <>
      <PageHero
        eyebrow="Jobs and Internships"
        status="Coming soon"
        title="Find your next opportunity"
        description="Jobs, internships and attachments from organisations looking for young talent."
      />
      <FeatureGrid
        heading="What you will be able to do"
        features={[
          { icon: SearchIcon, title: "Search and filter", description: "Find opportunities by field, location and type." },
          { icon: BriefcaseIcon, title: "Jobs", description: "Entry-level and graduate positions." },
          { icon: GraduationCapIcon, title: "Internships and attachments", description: "Placements to build real experience." },
          { icon: FileTextIcon, title: "Apply with your profile", description: "Use your Talent Registry profile to apply." },
          { icon: BellIcon, title: "Track applications", description: "See the status of every application in one place." },
          { icon: ShieldCheckIcon, title: "Reviewed employers", description: "Opportunities are checked before they are published." },
        ]}
      />
      <ComingSoonNotice module="Jobs and Internships" />
    </>
  );
}
