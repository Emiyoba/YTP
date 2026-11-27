import type { ReactNode } from "react";

import { Badge } from "@/components/ui/badge";

export function PageHero({
  eyebrow,
  title,
  description,
  status,
  children,
}: {
  eyebrow?: string;
  title: string;
  description: string;
  /** Short honest status label, e.g. "Coming soon". */
  status?: string;
  children?: ReactNode;
}) {
  return (
    <section className="bg-gradient-to-b from-brand-navy to-brand-navy-700 text-white">
      <div className="mx-auto w-full max-w-6xl px-4 py-14 sm:px-6 sm:py-20">
        <div className="flex flex-wrap items-center gap-3">
          {eyebrow && (
            <p className="text-sm font-semibold uppercase tracking-wider text-brand-sky">{eyebrow}</p>
          )}
          {status && (
            <Badge variant="outline" className="border-white/30 text-white">
              {status}
            </Badge>
          )}
        </div>
        <h1 className="mt-3 max-w-3xl text-3xl font-bold tracking-tight text-balance sm:text-5xl">
          {title}
        </h1>
        <p className="mt-4 max-w-2xl text-base text-white/80 text-pretty sm:text-lg">{description}</p>
        {children && <div className="mt-8 flex flex-wrap gap-3">{children}</div>}
      </div>
    </section>
  );
}
