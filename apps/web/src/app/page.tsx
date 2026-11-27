import Link from "next/link";
import {
  BookOpenIcon,
  BriefcaseIcon,
  HandshakeIcon,
  IdCardIcon,
  SparklesIcon,
  UsersIcon,
} from "lucide-react";

import { FeatureGrid, type Feature } from "@/components/site/feature-grid";
import { PageHero } from "@/components/site/page-hero";
import { buttonVariants } from "@/components/ui/button";
import { site } from "@/lib/site";
import { cn } from "@/lib/utils";

const modules: readonly Feature[] = [
  {
    icon: IdCardIcon,
    title: "Talent Registry",
    description: "Build a profile that shows your skills, education and experience to verified employers.",
  },
  {
    icon: BriefcaseIcon,
    title: "Jobs and Internships",
    description: "Find and apply for jobs, internships and attachments from organisations across Zambia.",
  },
  {
    icon: HandshakeIcon,
    title: "Skills Marketplace",
    description: "Offer your skills as services and get paid for completed work.",
  },
  {
    icon: UsersIcon,
    title: "Mentorship",
    description: "Connect with experienced professionals who can guide your career.",
  },
  {
    icon: BookOpenIcon,
    title: "Learning Centre",
    description: "Build job-ready skills with courses and learning resources.",
  },
  {
    icon: SparklesIcon,
    title: "Career Assistant",
    description: "Get help with your CV, applications and career planning.",
  },
];

export default function HomePage() {
  return (
    <>
      <PageHero eyebrow={site.poweredBy} title={site.tagline} description={site.description}>
        <Link
          href="/register"
          className={cn(buttonVariants({ size: "lg" }), "h-11 bg-brand-blue px-5 text-white hover:bg-brand-blue/90")}
        >
          Create your profile
        </Link>
        <Link
          href="/opportunities"
          className={cn(
            buttonVariants({ variant: "outline", size: "lg" }),
            "h-11 border-white/30 bg-transparent px-5 text-white hover:bg-white/10 hover:text-white",
          )}
        >
          Explore opportunities
        </Link>
      </PageHero>

      <FeatureGrid
        heading="Everything you need to start your career"
        intro="The Youth Talent Portal brings these services together in one place. They are being built in stages and will open as each one is ready."
        features={modules}
      />

      <section className="bg-secondary/60">
        <div className="mx-auto w-full grid max-w-6xl gap-6 px-4 py-14 sm:px-6 md:grid-cols-2 md:items-center">
          <div>
            <h2 className="text-2xl font-bold tracking-tight text-brand-navy sm:text-3xl">
              Essential services stay free for young people
            </h2>
            <p className="mt-3 text-muted-foreground">
              Creating a profile, applying for opportunities and accessing core learning and
              mentorship are free. Optional premium features will be available through
              subscriptions and YTP Credits.
            </p>
          </div>
          <div className="flex flex-wrap gap-3 md:justify-end">
            <Link href="/about" className={cn(buttonVariants({ variant: "outline", size: "lg" }), "h-11 px-5")}>
              About the portal
            </Link>
            <Link href="/register" className={cn(buttonVariants({ size: "lg" }), "h-11 px-5")}>
              Register
            </Link>
          </div>
        </div>
      </section>
    </>
  );
}
