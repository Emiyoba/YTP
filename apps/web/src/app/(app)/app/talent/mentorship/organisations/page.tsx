import type { Metadata } from "next";

import { MENTEE_PAGES, MenteePage } from "@/components/mentorship/mentee-pages";

export const metadata: Metadata = { title: MENTEE_PAGES.organisations.title };

/** One mentee mentorship page (U6a, D-220). */
export default function Page() {
  return <MenteePage base="/app/talent/mentorship" part="organisations" />;
}
