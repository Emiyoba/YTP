"use client";

import { useRouter } from "next/navigation";
import { useEffect } from "react";

/** Where an old one-page link (`/app/mentor#…`) now lives (U5). Notices sent before U5 still carry them. */
export function mentorPathForHash(hash: string): string | null {
  const h = hash.replace(/^#/, "").toLowerCase();
  if (h === "") return null;
  const rules: [RegExp, string][] = [
    [/programme/, "/app/mentor/programmes"],
    [/group-session|sessions/, "/app/mentor/sessions"],
    [/request|mentee/, "/app/mentor/requests"],
    [/library/, "/app/mentor/library"],
    [/module/, "/app/mentor/modules"],
    [/feedback|monitor/, "/app/mentor/feedback"],
    [/booking/, "/app/mentor/booking"],
    [/organisation|orgs|affiliation/, "/app/mentor/organisations"],
    [/profile|availability|expertise/, "/app/mentor/profile"],
  ];
  return rules.find(([re]) => re.test(h))?.[1] ?? null;
}

/** On the Mentor overview: sends an old section link to its page. It never fetches data. */
export function MentorHashForward() {
  const router = useRouter();
  useEffect(() => {
    const target = mentorPathForHash(window.location.hash);
    if (target) router.replace(target);
  }, [router]);
  return null;
}
