"use client";

import { useRouter } from "next/navigation";
import { useEffect } from "react";

/**
 * Where an old one-page link (`/app/mentorship#…`) now lives (U6a, D-220). Notices sent before U6 still
 * carry them, for example `#my-programmes-heading` (M7.7a).
 */
export function menteePathForHash(hash: string, base: string): string | null {
  const h = hash.replace(/^#/, "").toLowerCase();
  if (h === "") return null;
  const rules: [RegExp, string][] = [
    [/programme|organisation/, "organisations"],
    [/^find|mentor-search/, "find"],
    [/request/, "requests"],
    [/mentorships|group-session|sessions/, "mentorships"],
    [/views|blocks|blocked/, "privacy"],
  ];
  const part = rules.find(([re]) => re.test(h))?.[1];
  return part ? `${base}/${part}` : null;
}

/** On the Mentorship home page: sends an old section link to its page. It never fetches data. */
export function MenteeHashForward({ base }: { base: string }) {
  const router = useRouter();
  useEffect(() => {
    const target = menteePathForHash(window.location.hash, base);
    if (target) router.replace(target);
  }, [router, base]);
  return null;
}
