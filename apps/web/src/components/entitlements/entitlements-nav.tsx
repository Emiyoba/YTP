import Link from "next/link";

import { cn } from "@/lib/utils";

/** The allowance pages for staff (M5a §1.4): overview and waiting items, grants, agreements, report. */
export function EntitlementsNav({ current }: { current: "overview" | "grants" | "agreements" | "report" }) {
  const links = [
    { key: "overview", href: "/app/admin/finance/entitlements", label: "Waiting and catalogue" },
    { key: "grants", href: "/app/admin/finance/entitlements/grants", label: "Grants" },
    { key: "agreements", href: "/app/admin/finance/entitlements/agreements", label: "Partner agreements" },
    { key: "report", href: "/app/admin/finance/entitlements/report", label: "Usage report" },
  ] as const;
  return (
    <nav aria-label="Allowances" className="flex flex-wrap gap-2">
      {links.map((l) => (
        <Link
          key={l.key}
          href={l.href}
          aria-current={l.key === current ? "page" : undefined}
          className={cn("inline-flex min-h-11 items-center rounded-md border px-3 text-sm", l.key === current ? "border-primary bg-primary/10 font-medium" : "hover:bg-secondary/60")}
        >
          {l.label}
        </Link>
      ))}
    </nav>
  );
}
