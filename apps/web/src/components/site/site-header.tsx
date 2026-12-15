import Link from "next/link";
import { Suspense, type ReactNode } from "react";

import { Logo } from "@/components/site/logo";
import { PublicNav, PublicNavView } from "@/components/site/public-nav";
import { buttonVariants } from "@/components/ui/button";
import { authNav } from "@/lib/site";
import { cn } from "@/lib/utils";

/** Log in and Register, for visitors who are not signed in. */
export function GuestNav() {
  return (
    <nav aria-label="Account" className="flex items-center gap-2">
      <Link href={authNav.login.href} className={cn(buttonVariants({ variant: "ghost", size: "lg" }), "px-3 text-white hover:bg-white/10 hover:text-white")}>
        {authNav.login.label}
      </Link>
      <Link href={authNav.register.href} className={cn(buttonVariants({ size: "lg" }), "bg-brand-blue px-4 text-white hover:bg-brand-blue/90")}>
        {authNav.register.label}
      </Link>
    </nav>
  );
}

/**
 * Public header (U8): the brand, the site navigation (a Menu drawer on phones) and the account area.
 * `account` is the session-aware part (the public layout passes it); without it the header shows
 * Log in and Register. Below 640 px only the logo mark shows, so all three fit at 390 px.
 */
export function SiteHeader({ account }: { account?: ReactNode }) {
  return (
    <header className="sticky top-0 z-40 border-b border-white/10 bg-brand-navy text-white">
      <a
        href="#main"
        className="sr-only focus:not-sr-only focus:absolute focus:left-4 focus:top-3 focus:rounded-md focus:bg-white focus:px-3 focus:py-2 focus:text-brand-navy"
      >
        Skip to content
      </a>
      <div className="mx-auto flex h-16 w-full max-w-6xl items-center gap-2 px-4 sm:gap-4 sm:px-6">
        <Logo compact className="mr-auto lg:mr-4" />
        <div className="order-last lg:order-none lg:mr-auto">
          {/* Cache Components: the current path is request data, so it is read under Suspense. */}
          <Suspense fallback={<PublicNavView pathname="" />}>
            <PublicNav />
          </Suspense>
        </div>
        <div className="flex items-center">{account ?? <GuestNav />}</div>
      </div>
    </header>
  );
}
