"use client";

import Link from "next/link";
import { usePathname } from "next/navigation";
import { MenuIcon } from "lucide-react";

import { buttonVariants } from "@/components/ui/button";
import {
  Sheet,
  SheetContent,
  SheetHeader,
  SheetTitle,
  SheetTrigger,
  SheetClose,
} from "@/components/ui/sheet";
import { Logo } from "@/components/site/logo";
import { authNav, isActivePath, mainNav } from "@/lib/site";
import { cn } from "@/lib/utils";

export function SiteHeader() {
  const pathname = usePathname() ?? "/";

  return (
    <header className="sticky top-0 z-40 border-b border-white/10 bg-brand-navy text-white">
      <a
        href="#main"
        className="sr-only focus:not-sr-only focus:absolute focus:left-4 focus:top-3 focus:rounded-md focus:bg-white focus:px-3 focus:py-2 focus:text-brand-navy"
      >
        Skip to content
      </a>
      <div className="mx-auto w-full flex h-16 max-w-6xl items-center justify-between gap-4 px-4 sm:px-6">
        <Logo />

        <nav aria-label="Main" className="hidden lg:block">
          <ul className="flex items-center gap-1">
            {mainNav.map((item) => {
              const active = isActivePath(pathname, item.href);
              return (
                <li key={item.href}>
                  <Link
                    href={item.href}
                    aria-current={active ? "page" : undefined}
                    className={cn(
                      "rounded-md px-3 py-2 text-sm font-medium text-white/80 transition-colors hover:bg-white/10 hover:text-white",
                      active && "bg-white/10 text-white",
                    )}
                  >
                    {item.label}
                  </Link>
                </li>
              );
            })}
          </ul>
        </nav>

        <div className="hidden items-center gap-2 lg:flex">
          <Link
            href={authNav.login.href}
            className={cn(
              buttonVariants({ variant: "ghost", size: "lg" }),
              "px-3 text-white hover:bg-white/10 hover:text-white",
            )}
          >
            {authNav.login.label}
          </Link>
          <Link
            href={authNav.register.href}
            className={cn(
              buttonVariants({ size: "lg" }),
              "bg-brand-blue px-4 text-white hover:bg-brand-blue/90",
            )}
          >
            {authNav.register.label}
          </Link>
        </div>

        <Sheet>
          <SheetTrigger
            className={cn(
              buttonVariants({ variant: "ghost", size: "icon-lg" }),
              "text-white hover:bg-white/10 hover:text-white lg:hidden",
            )}
            aria-label="Open menu"
          >
            <MenuIcon />
          </SheetTrigger>
          <SheetContent side="right" className="w-72">
            <SheetHeader>
              <SheetTitle>Menu</SheetTitle>
            </SheetHeader>
            <nav aria-label="Mobile" className="px-2">
              <ul className="flex flex-col gap-1">
                {mainNav.map((item) => {
                  const active = isActivePath(pathname, item.href);
                  return (
                    <li key={item.href}>
                      <SheetClose
                        render={
                          <Link
                            href={item.href}
                            aria-current={active ? "page" : undefined}
                            className={cn(
                              "block rounded-md px-3 py-2.5 text-base font-medium hover:bg-muted",
                              active && "bg-secondary text-primary",
                            )}
                          />
                        }
                      >
                        {item.label}
                      </SheetClose>
                    </li>
                  );
                })}
              </ul>
            </nav>
            <div className="mt-2 flex flex-col gap-2 border-t px-4 pt-4">
              <SheetClose
                render={
                  <Link
                    href={authNav.login.href}
                    className={cn(buttonVariants({ variant: "outline", size: "lg" }), "w-full")}
                  />
                }
              >
                {authNav.login.label}
              </SheetClose>
              <SheetClose
                render={
                  <Link
                    href={authNav.register.href}
                    className={cn(buttonVariants({ size: "lg" }), "w-full")}
                  />
                }
              >
                {authNav.register.label}
              </SheetClose>
            </div>
          </SheetContent>
        </Sheet>
      </div>
    </header>
  );
}
