"use client";

import { useRouter } from "next/navigation";
import { useEffect } from "react";

/**
 * Refreshes the page's server data every few seconds while `waiting` is true (for example while an
 * uploaded file is being checked for security), and stops after `maxMs` so a stalled check never
 * keeps a page busy. The check itself usually takes a couple of seconds.
 */
export function useRefreshWhile(waiting: boolean, intervalMs = 3000, maxMs = 180_000): void {
  const router = useRouter();
  useEffect(() => {
    if (!waiting) return;
    const started = Date.now();
    const timer = window.setInterval(() => {
      if (Date.now() - started > maxMs) {
        window.clearInterval(timer);
        return;
      }
      router.refresh();
    }, intervalMs);
    return () => window.clearInterval(timer);
  }, [waiting, intervalMs, maxMs, router]);
}
