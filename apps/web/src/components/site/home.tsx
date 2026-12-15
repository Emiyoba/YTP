import type { ReactNode } from "react";
import Link from "next/link";
import {
  ArrowRightIcon,
  BadgeCheckIcon,
  BriefcaseIcon,
  Building2Icon,
  GraduationCapIcon,
  HandCoinsIcon,
  SearchIcon,
  ShieldCheckIcon,
  UsersIcon,
  type LucideIcon,
} from "lucide-react";

import { OpportunityCard } from "@/components/opportunities/opportunity-card";
import { buttonVariants } from "@/components/ui/button";
import type { OpportunitySummary } from "@/lib/auth/types";
import { site } from "@/lib/site";
import { cn } from "@/lib/utils";

/** What the home page knows about the latest opportunities: the real list, or that it could not load. */
export type LatestOpportunities = { status: "ok"; items: OpportunitySummary[]; total: number } | { status: "error" };

const pathways: { title: string; text: string; href: string; action: string; icon: LucideIcon }[] = [
  {
    title: "Find work",
    text: "Browse jobs, internships and attachments from verified organisations, and apply with your YTP profile and CV.",
    href: "/opportunities",
    action: "Browse opportunities",
    icon: BriefcaseIcon,
  },
  {
    title: "Find a mentor",
    text: "Ask an approved mentor for guidance, agree goals together and meet in planned sessions.",
    href: "/mentorship",
    action: "How mentorship works",
    icon: UsersIcon,
  },
  {
    title: "For employers",
    text: "Register your organisation, have it verified by the YTP team, then post jobs and internships and review applications.",
    href: "/register",
    action: "Register your organisation",
    icon: Building2Icon,
  },
];

const promises: { title: string; text: string; icon: LucideIcon }[] = [
  { title: "Verified organisations", text: "Organisations are verified by the YTP team before they can publish.", icon: BadgeCheckIcon },
  { title: "Free for young people", text: "Registration for young people is free.", icon: GraduationCapIcon },
  { title: "No fees to apply", text: "YTP never asks applicants for money, and nor may employers.", icon: HandCoinsIcon },
];

/**
 * The public home page (U8, D-220 V4): the tagline with a job search, the three latest real
 * opportunities, three pathways and the platform's promises. No photos of people and no invented
 * figures (Y6): the only number shown is the real count of open opportunities. `latest` is the
 * latest-opportunities section, streamed in under Suspense by the page (Cache Components).
 */
export function HomeContent({ latest }: { latest: ReactNode }) {
  return (
    <>
      <section className="relative overflow-hidden bg-gradient-to-br from-brand-navy via-brand-navy to-brand-navy-700 text-white">
        <div aria-hidden="true" className="pointer-events-none absolute -top-32 -right-24 size-96 rounded-full bg-brand-blue/25 blur-3xl" />
        <div aria-hidden="true" className="pointer-events-none absolute -bottom-40 -left-24 size-80 rounded-full bg-brand-sky/10 blur-3xl" />
        <div className="relative mx-auto w-full max-w-6xl px-4 py-16 sm:px-6 sm:py-24">
          <p className="text-sm font-semibold uppercase tracking-wider text-brand-sky">{site.poweredBy}</p>
          <h1 className="mt-3 max-w-3xl text-4xl font-bold tracking-tight text-balance sm:text-6xl">{site.tagline}</h1>
          <p className="mt-5 max-w-2xl text-base text-white/80 text-pretty sm:text-lg">
            Jobs, internships and mentorship for young people in Zambia, in one place. Registration for young people is free.
          </p>

          <form role="search" aria-label="Find opportunities" action="/opportunities" method="get" className="mt-8 flex max-w-2xl flex-col gap-2 rounded-2xl bg-white p-2 shadow-xl sm:flex-row">
            <label htmlFor="home-q" className="sr-only">
              Job title, skill or keyword
            </label>
            <div className="relative flex-1">
              <SearchIcon aria-hidden="true" className="pointer-events-none absolute top-1/2 left-3 size-5 -translate-y-1/2 text-muted-foreground" />
              <input
                id="home-q"
                name="q"
                type="search"
                maxLength={100}
                placeholder="Job title, skill or keyword"
                className="h-12 w-full rounded-xl bg-transparent pr-3 pl-10 text-base text-foreground outline-none placeholder:text-muted-foreground focus-visible:ring-2 focus-visible:ring-ring"
              />
            </div>
            <button type="submit" className={cn(buttonVariants({ size: "lg" }), "h-12 rounded-xl bg-brand-blue px-6 text-white hover:bg-brand-blue/90")}>
              Search
            </button>
          </form>
          <p className="mt-3 flex flex-wrap items-center gap-x-1 text-sm text-white/75">
            Or browse
            <Link href="/opportunities?type=job" className="inline-flex min-h-11 items-center px-1 font-medium text-white underline underline-offset-4">
              jobs
            </Link>
            or
            <Link href="/opportunities?type=internship" className="inline-flex min-h-11 items-center px-1 font-medium text-white underline underline-offset-4">
              internships
            </Link>
          </p>

          <div className="mt-6 flex flex-wrap gap-3">
            <Link href="/register" className={cn(buttonVariants({ size: "lg" }), "h-11 bg-brand-gold px-6 font-semibold text-brand-navy hover:bg-brand-gold/90")}>
              Create an account
            </Link>
            <Link
              href="/login"
              className={cn(
                buttonVariants({ variant: "outline", size: "lg" }),
                "h-11 border-white/30 bg-transparent px-6 text-white hover:bg-white/10 hover:text-white",
              )}
            >
              Log in
            </Link>
          </div>
        </div>
      </section>

      {latest}

      <section aria-labelledby="pathways-heading" className="border-y bg-secondary/50">
        <div className="mx-auto w-full max-w-6xl px-4 py-14 sm:px-6">
          <h2 id="pathways-heading" className="text-2xl font-bold tracking-tight text-brand-navy sm:text-3xl">
            Where do you want to start?
          </h2>
          <ul className="mt-6 grid gap-4 md:grid-cols-3">
            {pathways.map(({ title, text, href, action, icon: Icon }) => (
              <li key={title} className="flex flex-col rounded-2xl border bg-card p-6 shadow-sm">
                <span className="grid size-12 place-items-center rounded-xl bg-brand-navy text-white">
                  <Icon aria-hidden="true" className="size-6" />
                </span>
                <h3 className="mt-4 text-lg font-semibold text-brand-navy">{title}</h3>
                <p className="mt-2 flex-1 text-sm text-muted-foreground">{text}</p>
                <Link href={href} className="mt-4 inline-flex min-h-11 items-center gap-1.5 font-medium text-primary hover:underline">
                  {action}
                  <ArrowRightIcon aria-hidden="true" className="size-4" />
                </Link>
              </li>
            ))}
          </ul>
        </div>
      </section>

      <section aria-labelledby="promises-heading" className="mx-auto w-full max-w-6xl px-4 py-14 sm:px-6">
        <h2 id="promises-heading" className="text-2xl font-bold tracking-tight text-brand-navy sm:text-3xl">
          Safe and fair by design
        </h2>
        <ul className="mt-6 grid gap-6 sm:grid-cols-3">
          {promises.map(({ title, text, icon: Icon }) => (
            <li key={title} className="flex gap-4">
              <span className="grid size-11 shrink-0 place-items-center rounded-full bg-brand-gold-soft text-brand-navy ring-1 ring-brand-gold/40">
                <Icon aria-hidden="true" className="size-5" />
              </span>
              <div>
                <h3 className="font-semibold text-brand-navy">{title}</h3>
                <p className="mt-1 text-sm text-muted-foreground">{text}</p>
              </div>
            </li>
          ))}
        </ul>
        <p className="mt-8 flex items-center gap-2 text-sm text-muted-foreground">
          <ShieldCheckIcon aria-hidden="true" className="size-4 shrink-0 text-brand-navy" />
          Personal information and documents are kept private and protected.
        </p>
      </section>
    </>
  );
}

function LatestHeader({ children }: { children?: ReactNode }) {
  return (
    <div className="flex flex-wrap items-end justify-between gap-3">
      <div>
        <h2 id="latest-heading" className="text-2xl font-bold tracking-tight text-brand-navy sm:text-3xl">
          Latest opportunities
        </h2>
        {children}
      </div>
      <Link href="/opportunities" className="inline-flex min-h-11 items-center gap-1.5 font-medium text-primary hover:underline">
        See all opportunities
        <ArrowRightIcon aria-hidden="true" className="size-4" />
      </Link>
    </div>
  );
}

/** Shown while the latest opportunities load. */
export function LatestSectionLoading() {
  return (
    <section aria-labelledby="latest-heading" className="mx-auto w-full max-w-6xl px-4 py-14 sm:px-6">
      <LatestHeader />
      <p className="mt-6 text-sm text-muted-foreground">Loading…</p>
    </section>
  );
}

/** The three newest open opportunities, with the real total, or an honest message. */
export function LatestSection({ latest }: { latest: LatestOpportunities }) {
  return (
    <section aria-labelledby="latest-heading" className="mx-auto w-full max-w-6xl px-4 py-14 sm:px-6">
      <LatestHeader>
        {latest.status === "ok" && latest.total > 0 && (
          <p className="mt-1 text-muted-foreground">
            {latest.total} open {latest.total === 1 ? "opportunity" : "opportunities"} right now
          </p>
        )}
      </LatestHeader>
      {latest.status !== "ok" ? (
        <p className="mt-6 rounded-xl border border-dashed p-6 text-center text-sm text-muted-foreground">
          The latest opportunities could not be loaded. Try the full list instead.
        </p>
      ) : latest.items.length === 0 ? (
        <p className="mt-6 rounded-xl border border-dashed p-6 text-center text-sm text-muted-foreground">
          There are no open opportunities right now. Check again soon.
        </p>
      ) : (
        <ul aria-label="Latest opportunities" className="mt-6 grid gap-4 md:grid-cols-2 lg:grid-cols-3">
          {latest.items.map((o) => (
            <li key={o.id}>
              <OpportunityCard opportunity={o} />
            </li>
          ))}
        </ul>
      )}
    </section>
  );
}
