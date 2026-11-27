import type { Metadata } from "next";
import { AwardIcon, BookOpenIcon, ClipboardCheckIcon, LaptopIcon, LibraryIcon, TrendingUpIcon } from "lucide-react";

import { ComingSoonNotice, FeatureGrid } from "@/components/site/feature-grid";
import { PageHero } from "@/components/site/page-hero";

export const metadata: Metadata = { title: "Learning Centre" };

export default function LearningPage() {
  return (
    <>
      <PageHero
        eyebrow="Learning Centre"
        status="Coming soon"
        title="Build job-ready skills"
        description="Courses and resources to help you prepare for work and grow your career."
      />
      <FeatureGrid
        heading="What you will be able to do"
        features={[
          { icon: BookOpenIcon, title: "Courses", description: "Structured lessons on workplace and technical skills." },
          { icon: LibraryIcon, title: "Resources", description: "Guides, templates and reading material." },
          { icon: LaptopIcon, title: "Learn on any device", description: "Designed to work well on phones." },
          { icon: ClipboardCheckIcon, title: "Check your progress", description: "Quizzes and progress tracking." },
          { icon: AwardIcon, title: "Certificates", description: "Record completed learning on your profile." },
          { icon: TrendingUpIcon, title: "Skill paths", description: "Suggested learning based on your goals." },
        ]}
      />
      <ComingSoonNotice module="The Learning Centre" />
    </>
  );
}
