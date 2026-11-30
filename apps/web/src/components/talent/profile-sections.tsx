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
  { href: "/app/talent/profile/experience", label: "Experience", available: false, exact: false },
  { href: "/app/talent/profile/projects", label: "Projects", available: false, exact: false },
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
                  // An explicit name: name computation can drop the spaces around the visual count.
                  aria-label={count > 0 ? `${s.label}, ${count} new ${count === 1 ? "update" : "updates"}` : undefined}
                  className={cn("block rounded-md px-3 py-1.5 text-sm hover:bg-secondary", current && "bg-secondary font-medium text-primary")}
                >
                  {s.label}
                  {count > 0 && (
                    <span aria-hidden="true" className="ml-1.5 text-xs font-medium text-primary">
                      {count} new
                    </span>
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
