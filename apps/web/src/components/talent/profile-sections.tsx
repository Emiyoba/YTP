"use client";

import Link from "next/link";
import { usePathname } from "next/navigation";
import { useEffect, useRef } from "react";

import { Badge } from "@/components/ui/badge";
import { cn } from "@/lib/utils";

/** Sections of My Talent Profile. Later sections open in M2 stages 3–5 (Skills and Languages: Stage 4.1). */
export const profileSections = [
  { href: "/app/talent/profile", label: "Summary", available: true, exact: true },
  { href: "/app/talent/profile/personal", label: "Personal", available: true, exact: false },
  { href: "/app/talent/profile/privacy", label: "Privacy", available: true, exact: false },
  { href: "/app/talent/profile/education", label: "Education", available: true, exact: false },
  { href: "/app/talent/profile/certifications", label: "Certifications", available: true, exact: false },
  { href: "/app/talent/profile/skills", label: "Skills", available: true, exact: false },
  { href: "/app/talent/profile/languages", label: "Languages", available: true, exact: false },
  { href: "/app/talent/profile/reviews", label: "Reviews", available: true, exact: false },
  { href: "/app/talent/profile/experience", label: "Experience", available: true, exact: false },
  { href: "/app/talent/profile/projects", label: "Projects", available: true, exact: false },
  { href: "/app/talent/profile/referees", label: "Referees", available: true, exact: false },
  { href: "/app/talent/profile/documents", label: "Documents", available: true, exact: false },
] as const;

/** `unseen` is the number of unread review updates, shown as a small text count on the Reviews tab (D-082 item 6). */
export function ProfileSections({ unseen = 0 }: { unseen?: number }) {
  const pathname = usePathname() ?? "";
  const list = useRef<HTMLUListElement>(null);
  // U6c: one row that scrolls sideways; the current section is kept in view (layout only, no data).
  useEffect(() => {
    list.current?.querySelector<HTMLElement>('[aria-current="page"]')?.scrollIntoView?.({ block: "nearest", inline: "nearest" });
  }, [pathname]);

  return (
    <nav aria-label="Profile sections" className="border-b bg-background">
      <ul ref={list} className="mx-auto flex w-full max-w-5xl gap-1 overflow-x-auto px-4 sm:px-6">
        {profileSections.map((s) => {
          const current = s.exact ? pathname === s.href : pathname.startsWith(s.href);
          const count = s.href === "/app/talent/profile/reviews" && unseen > 0 ? unseen : 0;
          return (
            <li key={s.href}>
              {s.available ? (
                <Link
                  href={s.href}
                  aria-current={current ? "page" : undefined}
                  className={cn(
                    "-mb-px flex min-h-11 items-center border-b-2 px-3 text-sm whitespace-nowrap transition-colors",
                    current ? "border-brand-gold font-medium text-brand-navy" : "border-transparent text-muted-foreground hover:border-border hover:text-foreground",
                  )}
                >
                  {s.label}
                  {count > 0 && (
                    // The name is the visible text plus a hidden word (WCAG 2.5.3):
                    // "Reviews 2 new updates". The spaces are real text nodes, so
                    // name computation cannot drop them.
                    <>
                      {" "}
                      <span className="ml-1 text-xs font-medium text-primary">{count} new</span>{" "}
                      <span className="sr-only">{count === 1 ? "update" : "updates"}</span>
                    </>
                  )}
                </Link>
              ) : (
                <span className="flex min-h-11 items-center gap-1.5 px-3 text-sm whitespace-nowrap text-muted-foreground">
                  {s.label}
                  <Badge variant="outline" className="text-[0.65rem] font-normal">
                    Later update
                  </Badge>
                </span>
              )}
            </li>
          );
        })}
      </ul>
    </nav>
  );
}
