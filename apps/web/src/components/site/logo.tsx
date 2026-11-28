import Link from "next/link";

import { site } from "@/lib/site";
import { cn } from "@/lib/utils";

/**
 * Text-based wordmark. A placeholder until IAZ supplies an approved logo asset.
 */
export function Logo({
  className,
  tone = "light",
  href = "/",
}: {
  className?: string;
  tone?: "light" | "dark";
  href?: string;
}) {
  return (
    <Link
      href={href}
      className={cn("flex items-center gap-2.5 rounded-md", className)}
      aria-label={`${site.name}, ${site.poweredBy}, home`}
    >
      <span
        aria-hidden="true"
        className="grid size-9 place-items-center rounded-lg bg-brand-blue text-sm font-bold tracking-tight text-white"
      >
        {site.shortName}
      </span>
      <span className="flex flex-col leading-tight">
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
