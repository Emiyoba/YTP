import type { Metadata } from "next";

import { MenteeHome } from "@/components/mentorship/mentee-pages";

export const metadata: Metadata = { title: "Mentorship" };

/** Mentorship home (U6a, D-220): counts of what waits for the person, then the M7.10 dashboard. Each feature has its own page. */
export default function MentorshipHomePage() {
  return <MenteeHome base="/app/talent/mentorship" />;
}
