"use client";

import Link from "next/link";
import { usePathname } from "next/navigation";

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

  return (
    <nav aria-label="Profile sections" className="border-b bg-background">
      <ul className="mx-auto flex w-full max-w-5xl flex-wrap gap-1 px-4 py-2 sm:px-6">
        {profileSections.map((s) => {
          const current = s.exact ? pathname === s.href : pathname.startsWith(s.href);
          const count = s.href === "/app/talent/profile/reviews" && unseen > 0 ? unseen : 0;
          return (
            <li key={s.href}>
              {s.available ? (
                <Link
                  href={s.href}
                  aria-current={current ? "page" : undefined}
                  className={cn("block rounded-md px-3 py-1.5 text-sm hover:bg-secondary", current && "bg-secondary font-medium text-primary")}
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
                <span className="flex items-center gap-1.5 px-3 py-1.5 text-sm text-muted-foreground">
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
