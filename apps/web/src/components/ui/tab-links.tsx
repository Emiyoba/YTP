import Link from "next/link";
import type { ReactNode } from "react";

import { cn } from "@/lib/utils";

export type TabLink = { href: string; label: string; current: boolean; badge?: ReactNode };

/**
 * A row of tabs that are links (U3 kit, U6b): each tab has its own address, so the page is drawn on the server
 * and loads only that tab's data (no fetch on mount). One row that scrolls sideways on a phone; 44 px targets.
 */
export function TabLinks({ label, tabs, className }: { label: string; tabs: TabLink[]; className?: string }) {
  return (
    <nav aria-label={label} className={cn("-mx-4 overflow-x-auto px-4 sm:mx-0 sm:px-0", className)}>
      <ul className="flex min-w-max gap-1 border-b">
        {tabs.map((t) => (
          <li key={t.href}>
            <Link
              href={t.href}
              aria-current={t.current ? "page" : undefined}
              scroll={false}
              className={cn(
                "-mb-px inline-flex min-h-11 items-center gap-2 border-b-2 px-3 text-sm font-medium whitespace-nowrap transition-colors",
                t.current ? "border-brand-gold text-brand-navy" : "border-transparent text-muted-foreground hover:border-border hover:text-foreground",
              )}
            >
              {t.label}
              {t.badge}
            </Link>
          </li>
        ))}
      </ul>
    </nav>
  );
}
