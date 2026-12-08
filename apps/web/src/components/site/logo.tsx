import Link from "next/link";

import { site } from "@/lib/site";
import { cn } from "@/lib/utils";

/**
 * Text-based wordmark. A placeholder until an approved logo asset is supplied.
 */
export function Logo({
  className,
  tone = "light",
  href = "/",
  compact = false,
}: {
  className?: string;
  tone?: "light" | "dark";
  href?: string;
  /** Below 640 px only the badge shows; the name stays for screen readers (the signed-in header, M3.10). */
  compact?: boolean;
}) {
  return (
    <Link
      href={href}
      className={cn("flex items-center gap-2.5 rounded-md", className)}
    >
      <span
        aria-hidden="true"
        className="grid size-9 place-items-center rounded-lg bg-brand-blue text-sm font-bold tracking-tight text-white"
      >
        {site.shortName}
      </span>
      <span className={cn("flex flex-col leading-tight", compact && "max-sm:sr-only")}>
        <span
          className={cn(
            "text-sm font-semibold sm:text-base",
            tone === "light" ? "text-white" : "text-brand-navy",
          )}
        >
          {site.name}
        </span>
        <span
          className={cn(
            "text-[0.7rem] font-medium uppercase tracking-wider",
            tone === "light" ? "text-white/70" : "text-muted-foreground",
          )}
        >
          {site.poweredBy}
        </span>
      </span>
    </Link>
  );
}
