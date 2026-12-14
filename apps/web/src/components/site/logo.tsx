import Image from "next/image";
import Link from "next/link";

import { site } from "@/lib/site";
import { cn } from "@/lib/utils";

/**
 * The YTP mark with the name written as text (D-211, Y1). On the navy headers the mark sits on a
 * white tile, because its blue figure has too little contrast against navy (Y2). The mark is
 * decorative: the link's accessible name comes from the text.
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
  /** Below 640 px only the mark shows; the name stays for screen readers (the signed-in header, M3.10). */
  compact?: boolean;
}) {
  return (
    <Link
      href={href}
      className={cn("flex items-center gap-2.5 rounded-md", className)}
    >
      <span
        aria-hidden="true"
        className={cn(
          "grid size-10 shrink-0 place-items-center rounded-xl",
          tone === "light" ? "bg-white shadow-sm ring-1 ring-brand-gold/40" : "bg-transparent",
        )}
      >
        <Image src="/brand/ytp-mark-128.png" alt="" width={128} height={128} loading="eager" className="size-8" />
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
            tone === "light" ? "text-brand-gold" : "text-muted-foreground",
          )}
        >
          {site.poweredBy}
        </span>
      </span>
    </Link>
  );
}
