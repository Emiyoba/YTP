"use client";

import { useState, type ReactNode } from "react";
import { SlidersHorizontalIcon } from "lucide-react";

import { buttonVariants } from "@/components/ui/button";
import { cn } from "@/lib/utils";

/**
 * U8 (D-220 V4): on phones the search filters sit behind a "Filters" button, so the results come
 * first. From the `lg` breakpoint the filters always show as the sidebar, as before. Nothing is
 * fetched here; the panel only shows or hides the form the server already rendered.
 */
export function FiltersPanel({ active, children }: { active: number; children: ReactNode }) {
  const [open, setOpen] = useState(false);

  return (
    <>
      <button
        type="button"
        aria-expanded={open}
        aria-controls="opportunity-filters"
        onClick={() => setOpen((v) => !v)}
        className={cn(buttonVariants({ variant: "outline" }), "min-h-11 w-full justify-between gap-2 lg:hidden")}
      >
        <span className="inline-flex items-center gap-2">
          <SlidersHorizontalIcon aria-hidden="true" className="size-4" />
          Filters
          {active > 0 && <span className="rounded-full bg-primary px-2 py-0.5 text-xs text-primary-foreground">{active} on</span>}
        </span>
        <span className="text-xs text-muted-foreground">{open ? "Hide" : "Show"}</span>
      </button>
      <div id="opportunity-filters" className={cn("mt-3 lg:mt-0 lg:block", open ? "block" : "hidden")}>
        {children}
      </div>
    </>
  );
}
