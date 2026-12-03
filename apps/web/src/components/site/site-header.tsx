import Link from "next/link";
import type { ReactNode } from "react";

import { Logo } from "@/components/site/logo";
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
 * Public header: the brand plus the account area. YTP is an application, not an information
 * website, so there is no content navigation. `account` is the session-aware part (the public
 * layout passes it); without it the header shows Log in and Register.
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
      <div className="mx-auto flex h-16 w-full max-w-6xl items-center justify-between gap-4 px-4 sm:px-6">
        <Logo />
        {account ?? <GuestNav />}
      </div>
    </header>
  );
}
