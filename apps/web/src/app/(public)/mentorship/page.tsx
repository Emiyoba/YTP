import type { Metadata } from "next";
import Link from "next/link";
import { CalendarIcon, CompassIcon, MessageCircleIcon, TargetIcon, UserCheckIcon, UsersIcon } from "lucide-react";

import { FeatureGrid } from "@/components/site/feature-grid";
import { PageHero } from "@/components/site/page-hero";
import { buttonVariants } from "@/components/ui/button";
import { cn } from "@/lib/utils";

export const metadata: Metadata = { title: "Mentorship" };

/** Mentorship is open (M7, D-208); U8 links this page from the public header, so it no longer says "Coming soon". */
export default function MentorshipPage() {
  return (
    <>
      <PageHero
        eyebrow="Mentorship"
        title="Learn from people who have done it"
        description="Connect with experienced professionals for career guidance, feedback and support."
      >
        <Link href="/register" className={cn(buttonVariants({ size: "lg" }), "h-11 bg-brand-blue px-6 text-white hover:bg-brand-blue/90")}>
          Create an account
        </Link>
        <Link
          href="/login?next=%2Fapp%2Ftalent%2Fmentorship"
          className={cn(buttonVariants({ variant: "outline", size: "lg" }), "h-11 border-white/30 bg-transparent px-6 text-white hover:bg-white/10 hover:text-white")}
        >
          Log in to find a mentor
        </Link>
      </PageHero>
      <FeatureGrid
        heading="What you can do"
        intro="YTP mentorship is free, online only and for adults. Sign in to search for mentors and send a request."
        features={[
          { icon: UsersIcon, title: "Find a mentor", description: "Search for mentors by industry and expertise." },
          { icon: UserCheckIcon, title: "Approved mentors", description: "Mentors are reviewed before they can take requests." },
          { icon: CalendarIcon, title: "Book sessions", description: "Request and schedule mentorship sessions." },
          { icon: TargetIcon, title: "Set goals", description: "Agree on goals and track your progress." },
          { icon: MessageCircleIcon, title: "Get feedback", description: "Ask for advice on your CV, applications and plans." },
          { icon: CompassIcon, title: "Become a mentor", description: "Professionals can apply to mentor when they register." },
        ]}
      />
    </>
  );
}
