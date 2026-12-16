"use client";

import Link from "next/link";
import { usePathname } from "next/navigation";
import { MenuIcon } from "lucide-react";

import { buttonVariants } from "@/components/ui/button";
import { Sheet, SheetClose, SheetContent, SheetHeader, SheetTitle, SheetTrigger } from "@/components/ui/sheet";
import { isActivePath, publicNav } from "@/lib/site";
import { cn } from "@/lib/utils";

function Soon({ dark = false }: { dark?: boolean }) {
  return (
    <span
      className={cn(
        "rounded-full px-1.5 py-0.5 text-[0.65rem] font-semibold uppercase tracking-wide",
        dark ? "bg-secondary text-muted-foreground" : "bg-white/10 text-white/80",
      )}
    >
      Coming soon
    </span>
  );
}

/**
 * The public site navigation (U8, D-220 V4): Opportunities, Mentorship, Learning (open since M8.5) and About.
 * An item marked `soon` shows "Coming soon". Inline from the `lg` breakpoint; below it a Menu button opens a drawer.
 * The account area (Log in and Register, or the signed-in person) stays in the header at every width.
 */
export function PublicNav() {
  return <PublicNavView pathname={usePathname() ?? ""} />;
}

/** The navigation for a given path; with an empty path (the Suspense fallback) no link is marked current. */
export function PublicNavView({ pathname }: { pathname: string }) {

  return (
    <>
      <nav aria-label="Site" className="hidden lg:block">
        <ul className="flex items-center gap-1">
          {publicNav.map((item) => {
            const current = isActivePath(pathname, item.href);
            return (
              <li key={item.href}>
                <Link
                  href={item.href}
                  aria-current={current ? "page" : undefined}
                  className={cn(
                    "inline-flex min-h-11 items-center gap-2 rounded-md px-3 text-sm font-medium text-white/85 hover:bg-white/10 hover:text-white",
                    current && "bg-white/10 text-white shadow-[inset_0_-2px_0_var(--brand-gold)]",
                  )}
                >
                  {item.label}
                  {item.soon && <Soon />}
                </Link>
              </li>
            );
          })}
        </ul>
      </nav>

      <Sheet>
        <SheetTrigger
          aria-label="Menu"
          className={cn(buttonVariants({ variant: "ghost", size: "icon" }), "size-11 text-white hover:bg-white/10 hover:text-white lg:hidden")}
        >
          <MenuIcon aria-hidden="true" className="size-5" />
        </SheetTrigger>
        <SheetContent side="right" className="w-72 overflow-y-auto">
          <SheetHeader>
            <SheetTitle>Youth Talent Portal</SheetTitle>
          </SheetHeader>
          <nav aria-label="Site" className="px-4">
            <ul className="space-y-1">
              <li>
                <SheetClose render={<Link href="/" aria-current={pathname === "/" ? "page" : undefined} className={drawerLink(pathname === "/")} />}>
                  Home
                </SheetClose>
              </li>
              {publicNav.map((item) => {
                const current = isActivePath(pathname, item.href);
                return (
                  <li key={item.href}>
                    <SheetClose render={<Link href={item.href} aria-current={current ? "page" : undefined} className={drawerLink(current)} />}>
                      {item.label}
                      {item.soon && <Soon dark />}
                    </SheetClose>
                  </li>
                );
              })}
            </ul>
          </nav>
        </SheetContent>
      </Sheet>
    </>
  );
}

function drawerLink(current: boolean) {
  return cn(
    "flex min-h-11 items-center justify-between gap-2 rounded-md px-3 text-sm font-medium text-foreground hover:bg-secondary",
    current && "bg-secondary text-brand-navy",
  );
}
