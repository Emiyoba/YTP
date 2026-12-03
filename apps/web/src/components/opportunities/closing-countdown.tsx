"use client";

import { useEffect, useState } from "react";

import { closingState } from "@/lib/opportunity-time";
import { cn } from "@/lib/utils";

/**
 * Time left before an opportunity closes (D-109), updated every minute while the page is open. The
 * first render uses the server's time, so the page reads correctly without JavaScript too.
 */
export function ClosingCountdown({ closesAt, className }: { closesAt: string; className?: string }) {
  const [now, setNow] = useState(() => new Date());
  useEffect(() => {
    const timer = window.setInterval(() => setNow(new Date()), 60_000);
    return () => window.clearInterval(timer);
  }, []);
  const state = closingState(closesAt, now);

  return (
    <span className={cn(state.urgent && "font-semibold text-amber-800 dark:text-amber-300", !state.open && "text-muted-foreground", className)}>
      <time dateTime={closesAt}>{state.text}</time>
    </span>
  );
}
