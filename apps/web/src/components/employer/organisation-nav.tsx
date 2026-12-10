import Link from "next/link";

import { cn } from "@/lib/utils";

/** The sections of one organisation (M3.1 to M3.7; allowances, M5a; mentorship, M7.3). */
export function OrganisationNav({ id, current }: { id: string; current: "profile" | "members" | "verification" | "postings" | "talent" | "notices" | "allowances" | "mentorship" }) {
  const items = [
    { key: "profile", href: `/app/employer/organisations/${id}`, label: "Profile" },
    { key: "members", href: `/app/employer/organisations/${id}/members`, label: "Members" },
    { key: "verification", href: `/app/employer/organisations/${id}/verification`, label: "Verification" },
    { key: "postings", href: `/app/employer/organisations/${id}/postings`, label: "Postings" },
    { key: "talent", href: `/app/employer/organisations/${id}/talent`, label: "Find talent" },
    { key: "notices", href: `/app/employer/organisations/${id}/notices`, label: "YTP notices" },
    { key: "allowances", href: `/app/employer/organisations/${id}/allowances`, label: "Allowances" },
    { key: "mentorship", href: `/app/employer/organisations/${id}/mentorship`, label: "Mentorship" },
  ] as const;

  return (
    <nav aria-label="Organisation sections" className="mb-6 flex flex-wrap gap-2">
      {items.map((item) => (
        <Link
          key={item.key}
          href={item.href}
          aria-current={current === item.key ? "page" : undefined}
          className={cn(
            "inline-flex min-h-11 items-center rounded-full border px-4 text-sm",
            current === item.key ? "border-primary bg-primary/10 font-medium text-brand-navy" : "hover:border-primary",
          )}
        >
          {item.label}
        </Link>
      ))}
    </nav>
  );
}
